import { Injectable, inject } from '@angular/core';
import { AppDb, CachedFile } from './db';
import { APP_DB } from './tokens';

/** OFF-05: on-demand PDF/photo cache in IndexedDB. */
@Injectable({ providedIn: 'root' })
export class FileCacheService {
  private readonly db: AppDb = inject(APP_DB);

  key(element: string, id: number | string, name: string): string {
    return `${element}:${id}:${name}`;
  }

  async get(element: string, id: number | string, name: string): Promise<CachedFile | undefined> {
    return this.db.files.get(this.key(element, id, name));
  }

  async put(entry: Omit<CachedFile, 'key' | 'updatedAt'> & { key?: string }): Promise<void> {
    const key = entry.key ?? this.key(entry.element, entry.id, entry.name);
    await this.db.files.put({
      ...entry,
      key,
      updatedAt: Date.now(),
    });
  }

  async getBlobUrl(element: string, id: number | string, name: string): Promise<string | null> {
    const hit = await this.get(element, id, name);
    if (!hit) {
      return null;
    }
    return URL.createObjectURL(new Blob([hit.blob], { type: hit.mime }));
  }

  async putBlob(
    element: string,
    id: number | string,
    name: string,
    blob: Blob,
    mime: string,
  ): Promise<void> {
    const buf = await blob.arrayBuffer();
    await this.put({ element, id, name, mime, blob: buf });
  }

  async purgeOlderThan(maxAgeMs: number): Promise<number> {
    const cutoff = Date.now() - maxAgeMs;
    const all = await this.db.files.toArray();
    const stale = all.filter((f) => f.updatedAt < cutoff);
    await this.db.files.bulkDelete(stale.map((f) => f.key));
    return stale.length;
  }
}
