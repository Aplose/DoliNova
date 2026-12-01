import { Injectable, inject, signal } from '@angular/core';
import { AppDb } from './db';
import { APP_DB } from './tokens';
import { PairResult } from './models';
import { randomDeviceUid } from './util';

/**
 * Device identity and pairing state, persisted in the Dexie `meta` table.
 * The device token only ever lives in IndexedDB on the phone (hash server-side).
 */
@Injectable({ providedIn: 'root' })
export class DeviceService {
  private readonly db: AppDb = inject(APP_DB);

  /** Local 4-hex uid used in temporary references until paired. */
  readonly uid = signal<string>('0000');
  readonly token = signal<string | null>(null);
  readonly deviceId = signal<string | null>(null);
  readonly label = signal<string | null>(null);
  readonly user = signal<{ id: number; login: string } | null>(null);
  readonly ready = signal(false);

  async init(): Promise<void> {
    let uid = await this.db.getMeta<string>('deviceUid');
    if (!uid) {
      uid = randomDeviceUid();
      await this.db.setMeta('deviceUid', uid);
    }
    this.uid.set(uid);
    this.token.set((await this.db.getMeta<string>('deviceToken')) ?? null);
    this.deviceId.set((await this.db.getMeta<string>('deviceId')) ?? null);
    this.label.set((await this.db.getMeta<string>('deviceLabel')) ?? null);
    this.user.set((await this.db.getMeta('deviceUser')) ?? null);
    this.ready.set(true);
  }

  /** Short uid for display, e.g. `7F3A` (server ids look like `dev_7F3A`). */
  shortUid(): string {
    const id = this.deviceId();
    return id ? id.replace(/^dev_/, '') : this.uid();
  }

  /** Device id used inside localIds: `dev_7F3A`. */
  localDeviceId(): string {
    return this.deviceId() ?? `dev_${this.uid()}`;
  }

  async savePairing(res: PairResult): Promise<void> {
    await this.db.setMeta('deviceToken', res.deviceToken);
    await this.db.setMeta('deviceId', res.deviceId);
    await this.db.setMeta('deviceLabel', res.deviceLabel);
    await this.db.setMeta('deviceUser', res.user);
    this.token.set(res.deviceToken);
    this.deviceId.set(res.deviceId);
    this.label.set(res.deviceLabel);
    this.user.set(res.user);
  }

  /** Forgets the pairing (unknown device token). Pending operations are kept. */
  async forgetPairing(): Promise<void> {
    for (const k of ['deviceToken', 'deviceId', 'deviceLabel', 'deviceUser']) {
      await this.db.delMeta(k);
    }
    this.token.set(null);
    this.deviceId.set(null);
    this.label.set(null);
    this.user.set(null);
  }

  /** Next per-device sequence number for an element (atomic). */
  async nextSeq(element: string): Promise<number> {
    return this.db.transaction('rw', this.db.meta, async () => {
      const key = `seq:${element}`;
      const next = ((await this.db.getMeta<number>(key)) ?? 0) + 1;
      await this.db.setMeta(key, next);
      return next;
    });
  }
}
