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

export class AppDb extends Dexie {
  objects!: Table<StoredObject, [string, number | string]>;
  outbox!: Table<OutboxOp, number>;
  idmap!: Table<IdMapEntry, string>;
  meta!: Table<MetaEntry, string>;

  constructor(name: string, options?: DexieOptions) {
    super(name, options);
    this.version(1).stores({
      objects: '[element+id], element, localId, dirty',
      outbox: '++seq, &opId, status, element, localId',
      idmap: 'localId, [element+id]',
      meta: 'key',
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

  /** Erases every local table (used after device revocation or user switch). */
  async wipe(): Promise<void> {
    await this.transaction('rw', [this.objects, this.outbox, this.idmap, this.meta], async () => {
      await Promise.all([this.objects.clear(), this.outbox.clear(), this.idmap.clear(), this.meta.clear()]);
    });
  }
}

export function createDb(): AppDb {
  const scope = runtimeConfig().scope;
  return new AppDb(scope ? `dolinova-${scope}` : 'dolinova');
}
