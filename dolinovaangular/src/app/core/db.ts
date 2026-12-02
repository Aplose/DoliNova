import Dexie, { DexieOptions, Table } from 'dexie';
import { DolibarrObject, GatewayErrorItem } from './models';
import { runtimeConfig } from './config';

/** Local replica of a business object. `id` is a server id (number) or a `tmp:` localId (string). */
export interface StoredObject {
  element: string;
  id: number | string;
  /** Temporary id while unsynced (same as `id`); kept after sync for traceability only in idmap. */
  localId?: string;
  /** Temporary display reference `~TI-<deviceUid>-<seq>` (until synchronised). */
  tmpRef?: string;
  data: DolibarrObject;
  /** Server `tms` (ISO) of the version `data` is based on; null for never-synced objects. */
  tms: string | null;
  /** 1 when at least one outbox operation targets this object (unsynced badge). */
  dirty: 0 | 1;
  /** A delete operation is queued: hide the object from local lists. */
  pendingDelete?: boolean;
  /** Local modification time (epoch ms). */
  updatedAt: number;
}

export type OutboxStatus = 'pending' | 'sending' | 'error' | 'conflict';

export interface OutboxOp {
  seq?: number;
  opId: string;
  action: 'object.create' | 'object.update' | 'object.delete';
  element: string;
  /** Entity id when the op was created (boot entity) — sent on sync.push (N1/N2). */
  entity?: number;
  /** Temp id for a creation (or the object targeted by an update of a temp object). */
  localId?: string;
  params: Record<string, any>;
  dependsOn: string[];
  status: OutboxStatus;
  attempts: number;
  nextAttemptAt: number;
  lastError?: GatewayErrorItem | null;
  /** Server version returned with a CONFLICT. */
  server?: DolibarrObject | null;
  changedFields?: string[];
  createdAt: number;
}

export interface IdMapEntry {
  localId: string;
  id: number;
  element: string;
  ref?: string;
  at: number;
}

export interface MetaEntry {
  key: string;
  value: any;
}

/** Cached binary (PDF / photo) for offline use (OFF-05). */
export interface CachedFile {
  key: string;
  element: string;
  id: number | string;
  name: string;
  mime: string;
  blob: ArrayBuffer;
  updatedAt: number;
}

export class AppDb extends Dexie {
  objects!: Table<StoredObject, [string, number | string]>;
  outbox!: Table<OutboxOp, number>;
  idmap!: Table<IdMapEntry, string>;
  meta!: Table<MetaEntry, string>;
  files!: Table<CachedFile, string>;

  constructor(name: string, options?: DexieOptions) {
    super(name, options);
    this.version(1).stores({
      objects: '[element+id], element, localId, dirty',
      outbox: '++seq, &opId, status, element, localId',
      idmap: 'localId, [element+id]',
      meta: 'key',
    });
    this.version(2).stores({
      objects: '[element+id], element, localId, dirty, updatedAt',
      outbox: '++seq, &opId, status, element, localId',
      idmap: 'localId, [element+id]',
      meta: 'key',
      files: 'key, element, updatedAt',
    });
    // v3: optional OutboxOp.entity (no new index) — stamp entity at enqueue time.
    this.version(3).stores({
      objects: '[element+id], element, localId, dirty, updatedAt',
      outbox: '++seq, &opId, status, element, localId',
      idmap: 'localId, [element+id]',
      meta: 'key',
      files: 'key, element, updatedAt',
    });
  }

  async getMeta<T = any>(key: string): Promise<T | undefined> {
    return (await this.meta.get(key))?.value as T | undefined;
  }

  async setMeta(key: string, value: unknown): Promise<void> {
    await this.meta.put({ key, value });
  }

  async delMeta(key: string): Promise<void> {
    await this.meta.delete(key);
  }

  /**
   * Erases local replica tables.
   * @param keepPairing when true (remote wipe without revoke), preserve device pairing meta.
   */
  async wipe(keepPairing = false): Promise<void> {
    const pairingKeys = ['deviceUid', 'deviceToken', 'deviceId', 'deviceLabel', 'deviceUser', 'vaultEnabled', 'vaultSalt', 'deviceTokenSealed'];
    let pairing: Record<string, unknown> = {};
    if (keepPairing) {
      for (const k of pairingKeys) {
        const v = await this.getMeta(k);
        if (v !== undefined) {
          pairing[k] = v;
        }
      }
    }
    await this.transaction('rw', [this.objects, this.outbox, this.idmap, this.meta, this.files], async () => {
      await Promise.all([
        this.objects.clear(),
        this.outbox.clear(),
        this.idmap.clear(),
        this.meta.clear(),
        this.files.clear(),
      ]);
    });
    if (keepPairing) {
      for (const [k, v] of Object.entries(pairing)) {
        await this.setMeta(k, v);
      }
    }
  }
}

export function createDb(): AppDb {
  const scope = runtimeConfig().scope;
  return new AppDb(scope ? `dolinova-${scope}` : 'dolinova');
}
