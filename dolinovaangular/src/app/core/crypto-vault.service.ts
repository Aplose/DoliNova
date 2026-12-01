import { Injectable, inject, signal } from '@angular/core';
import { AppDb } from './db';
import { APP_DB } from './tokens';

/**
 * SEC-21 optional local encryption: AES-GCM key derived from a user PIN (PBKDF2).
 * When enabled, the device token is stored encrypted; plaintext never leaves IndexedDB meta
 * except in memory after unlock.
 */
@Injectable({ providedIn: 'root' })
export class CryptoVaultService {
  private readonly db: AppDb = inject(APP_DB);

  readonly enabled = signal(false);
  readonly unlocked = signal(false);

  private key: CryptoKey | null = null;

  async init(): Promise<void> {
    const on = !!(await this.db.getMeta<boolean>('vaultEnabled'));
    this.enabled.set(on);
    this.unlocked.set(!on);
  }

  async enable(pin: string): Promise<void> {
    const salt = crypto.getRandomValues(new Uint8Array(16));
    const key = await this.deriveKey(pin, salt);
    this.key = key;
    await this.db.setMeta('vaultSalt', Array.from(salt));
    await this.db.setMeta('vaultEnabled', true);
    this.enabled.set(true);
    this.unlocked.set(true);
    const token = await this.db.getMeta<string>('deviceToken');
    if (token) {
      await this.sealToken(token);
    }
  }

  async unlock(pin: string): Promise<boolean> {
    const saltArr = await this.db.getMeta<number[]>('vaultSalt');
    if (!saltArr) {
      return false;
    }
    const key = await this.deriveKey(pin, new Uint8Array(saltArr));
    const sealed = await this.db.getMeta<{ iv: number[]; data: number[] }>('deviceTokenSealed');
    if (!sealed) {
      this.key = key;
      this.unlocked.set(true);
      return true;
    }
    try {
      const plain = await crypto.subtle.decrypt(
        { name: 'AES-GCM', iv: new Uint8Array(sealed.iv) },
        key,
        new Uint8Array(sealed.data),
      );
      this.key = key;
      this.unlocked.set(true);
      const token = new TextDecoder().decode(plain);
      await this.db.setMeta('deviceToken', token);
      return true;
    } catch {
      return false;
    }
  }

  async lock(): Promise<void> {
    if (!this.enabled()) {
      return;
    }
    await this.db.delMeta('deviceToken');
    this.key = null;
    this.unlocked.set(false);
  }

  async sealToken(token: string): Promise<void> {
    if (!this.key) {
      return;
    }
    const iv = crypto.getRandomValues(new Uint8Array(12));
    const data = await crypto.subtle.encrypt(
      { name: 'AES-GCM', iv },
      this.key,
      new TextEncoder().encode(token),
    );
    await this.db.setMeta('deviceTokenSealed', { iv: Array.from(iv), data: Array.from(new Uint8Array(data)) });
    await this.db.setMeta('deviceToken', token); // keep usable while unlocked
  }

  async disable(pin: string): Promise<boolean> {
    if (!(await this.unlock(pin))) {
      return false;
    }
    await this.db.delMeta('deviceTokenSealed');
    await this.db.delMeta('vaultSalt');
    await this.db.setMeta('vaultEnabled', false);
    this.enabled.set(false);
    this.unlocked.set(true);
    this.key = null;
    return true;
  }

  private async deriveKey(pin: string, salt: Uint8Array): Promise<CryptoKey> {
    const base = await crypto.subtle.importKey('raw', new TextEncoder().encode(pin), 'PBKDF2', false, [
      'deriveKey',
    ]);
    const saltBuf = salt.buffer.slice(salt.byteOffset, salt.byteOffset + salt.byteLength) as ArrayBuffer;
    return crypto.subtle.deriveKey(
      { name: 'PBKDF2', salt: saltBuf, iterations: 150_000, hash: 'SHA-256' },
      base,
      { name: 'AES-GCM', length: 256 },
      false,
      ['encrypt', 'decrypt'],
    );
  }
}
