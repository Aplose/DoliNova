import { Injectable, inject } from '@angular/core';
import { ConnectivityService } from './connectivity.service';
import { CryptoVaultService } from './crypto-vault.service';
import { DeviceService } from './device.service';
import { FileCacheService } from './file-cache.service';
import { GatewayService } from './gateway.service';
import { ExtensionSdkService } from './extension-sdk.service';
import { MetaService } from './meta.service';
import { OutboxService } from './outbox.service';
import { PwaService } from './pwa.service';
import { StorageQuotaService } from './storage-quota.service';
import { SyncService } from './sync.service';
import { APP_VERSION } from '../version';

const KEEPALIVE_MS = 4 * 60 * 1000;

/** Start-up sequence: local state first (blocking), then network work in the background. */
@Injectable({ providedIn: 'root' })
export class BootService {
  private readonly device = inject(DeviceService);
  private readonly gateway = inject(GatewayService);
  private readonly meta = inject(MetaService);
  private readonly extensions = inject(ExtensionSdkService);
  private readonly outbox = inject(OutboxService);
  private readonly sync = inject(SyncService);
  private readonly connectivity = inject(ConnectivityService);
  private readonly pwa = inject(PwaService);
  private readonly storage = inject(StorageQuotaService);
  private readonly files = inject(FileCacheService);
  private readonly vault = inject(CryptoVaultService);

  private lastPullAttempt = 0;
  private started = false;
  private keepaliveTimer: ReturnType<typeof setInterval> | null = null;

  /** Blocks the first render only for local IndexedDB reads. */
  async initLocal(): Promise<void> {
    await this.device.init();
    await this.vault.init();
    await this.sync.init();
  }

  /** Network bootstrap; never throws. Safe to call again after pairing. */
  async start(): Promise<void> {
    try {
      if (this.vault.enabled() && !this.vault.unlocked()) {
        return; // wait for PIN unlock UI
      }
      if (this.device.token() || this.gateway.mode() === 'session') {
        await this.gateway.whoami(); // csrf token, rights, user language (cached offline)
      }
      if (this.gateway.mode() === 'device' && this.device.token()) {
        await this.checkRemoteWipe();
      }
      if (!this.started) {
        this.started = true;
        await this.outbox.init();
        this.connectivity.onBackOnline(() => void this.refresh());
        document.addEventListener('visibilitychange', () => {
          if (document.visibilityState === 'visible') {
            void this.onForeground();
          }
        });
        this.startKeepalive();
        void this.pwa.register();
        void this.storage.requestPersist();
        void this.storage.refresh().then((est) => {
          if (est && est.ratio > 0.85) {
            void this.storage.purgeOldest(0.75);
            void this.files.purgeOlderThan(90 * 86400_000);
          }
        });
      }
      const catalog = await this.meta.loadCatalog();
      this.extensions.installFromCatalog(catalog);
      await this.outbox.flush();
      await this.refresh();
    } catch (e) {
      console.error('[DoliNova] bootstrap error', e);
    }
  }

  /** device.ping → wipe_pending forces local erase (Lot 3 remote wipe). */
  private async checkRemoteWipe(): Promise<void> {
    try {
      const env = await this.gateway.call<{ ok?: boolean; wipe?: boolean }>({
        action: 'device.ping',
        params: { appVersion: APP_VERSION },
      });
      if (env.ok && env.data?.wipe) {
        this.gateway.remoteWipe.set(true);
      }
    } catch {
      /* ignore */
    }
  }

  /** Push then differential pull (throttled). */
  async refresh(minIntervalMs = 0): Promise<boolean> {
    if (Date.now() - this.lastPullAttempt < minIntervalMs || this.gateway.blocked()) {
      return false;
    }
    if (this.gateway.mode() === 'device' && !this.device.token()) {
      return false;
    }
    this.lastPullAttempt = Date.now();
    await this.outbox.flush();
    return this.sync.pull();
  }

  private startKeepalive(): void {
    if (this.keepaliveTimer || this.gateway.mode() !== 'session') {
      return;
    }
    this.keepaliveTimer = setInterval(() => void this.keepalive(), KEEPALIVE_MS);
  }

  private async onForeground(): Promise<void> {
    if (this.gateway.mode() === 'session') {
      await this.gateway.whoami();
    }
    await this.refresh(60_000);
  }

  private async keepalive(): Promise<void> {
    if (this.gateway.mode() !== 'session' || !this.connectivity.online() || this.gateway.blocked()) {
      return;
    }
    try {
      await this.gateway.call({ action: 'session.keepalive' });
    } catch {
      /* network errors are handled by gateway / banner */
    }
  }
}
