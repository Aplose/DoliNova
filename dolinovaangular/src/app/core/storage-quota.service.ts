import { Injectable, inject, signal } from '@angular/core';
import { AppDb } from './db';
import { APP_DB } from './tokens';

export interface StorageEstimate {
  usage: number;
  quota: number;
  ratio: number;
  persisted: boolean | null;
}

/**
 * OFF-04: monitor `navigator.storage.estimate()`, request persistent storage, purge oldest
 * non-dirty replicas when the quota is nearly full.
 */
@Injectable({ providedIn: 'root' })
export class StorageQuotaService {
  private readonly db: AppDb = inject(APP_DB);

  readonly estimate = signal<StorageEstimate | null>(null);

  async refresh(): Promise<StorageEstimate | null> {
    if (!navigator.storage?.estimate) {
      this.estimate.set(null);
      return null;
    }
    const est = await navigator.storage.estimate();
    const usage = est.usage ?? 0;
    const quota = est.quota ?? 0;
    let persisted: boolean | null = null;
    if (navigator.storage.persisted) {
      try {
        persisted = await navigator.storage.persisted();
      } catch {
        persisted = null;
      }
    }
    const value: StorageEstimate = {
      usage,
      quota,
      ratio: quota > 0 ? usage / quota : 0,
      persisted,
    };
    this.estimate.set(value);
    return value;
  }

  async requestPersist(): Promise<boolean> {
    if (!navigator.storage?.persist) {
      return false;
    }
    try {
      const ok = await navigator.storage.persist();
      await this.refresh();
      return ok;
    } catch {
      return false;
    }
  }

  /** Drop oldest clean (non-dirty) objects until usage ratio is under `targetRatio`. */
  async purgeOldest(targetRatio = 0.8, maxDelete = 200): Promise<number> {
    const est = (await this.refresh()) ?? this.estimate();
    if (!est || est.quota <= 0 || est.ratio < targetRatio) {
      return 0;
    }
    const rows = await this.db.objects.where('dirty').equals(0).sortBy('updatedAt');
    let deleted = 0;
    for (const row of rows) {
      if (deleted >= maxDelete) {
        break;
      }
      await this.db.objects.delete([row.element, row.id]);
      deleted++;
      if (deleted % 25 === 0) {
        const again = await this.refresh();
        if (again && again.ratio < targetRatio) {
          break;
        }
      }
    }
    await this.refresh();
    return deleted;
  }
}
