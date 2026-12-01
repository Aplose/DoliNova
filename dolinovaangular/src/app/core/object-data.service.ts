import { Injectable, inject } from '@angular/core';
import { AppDb, StoredObject } from './db';
import { ConnectivityService } from './connectivity.service';
import { GatewayService, GatewayTransportError } from './gateway.service';
import { DolibarrObject, ListResult } from './models';
import { SyncService } from './sync.service';
import { APP_DB } from './tokens';

export interface ListFilter {
  field: string;
  op: string;
  value?: unknown;
}

export interface ListQuery {
  page: number;
  limit: number;
  search: string;
  sortField: string;
  sortDir: 'asc' | 'desc';
  /** Columns to return; omit to use server listDefaults. */
  fields?: string[];
  filters?: ListFilter[];
}

export interface ListRow {
  id: number | string;
  data: DolibarrObject;
  tmpRef?: string;
  dirty: boolean;
}

export interface ListPage {
  rows: ListRow[];
  total: number;
  source: 'server' | 'local';
}

const SEARCH_KEYS = [
  'nom',
  'lastname',
  'firstname',
  'name_alias',
  'code_client',
  'code_fournisseur',
  'town',
  'zip',
  'email',
  'phone',
  'phone_mobile',
  'url',
  'poste',
];

/** Reads: server when online (server pagination), local Dexie replica otherwise. */
@Injectable({ providedIn: 'root' })
export class ObjectDataService {
  private readonly db: AppDb = inject(APP_DB);
  private readonly gateway = inject(GatewayService);
  private readonly connectivity = inject(ConnectivityService);
  private readonly sync = inject(SyncService);

  async list(element: string, q: ListQuery): Promise<ListPage> {
    if (this.connectivity.online()) {
      try {
        return await this.listServer(element, q);
      } catch (e) {
        if (!(e instanceof GatewayTransportError)) {
          throw e;
        }
      }
    }
    return this.listLocal(element, q);
  }

  private async listServer(element: string, q: ListQuery): Promise<ListPage> {
    const params: Record<string, unknown> = {
      page: q.page,
      limit: q.limit,
      sort: [{ field: q.sortField, dir: q.sortDir }],
      search: q.search || undefined,
    };
    if (q.fields?.length) {
      params['fields'] = q.fields;
    }
    if (q.filters?.length) {
      params['filters'] = q.filters;
    }
    const env = await this.gateway.call<ListResult>({
      action: 'object.list',
      element,
      params,
    });
    if (!env.ok || !env.data) {
      return this.listLocal(element, q);
    }
    const dirty = new Map<string, StoredObject>();
    const created: StoredObject[] = [];
    for (const rec of await this.db.objects.where('element').equals(element).toArray()) {
      if (rec.dirty) {
        dirty.set(String(rec.id), rec);
        if (typeof rec.id === 'string') {
          created.push(rec);
        }
      }
    }
    const rows: ListRow[] = [];
    for (const item of env.data.items) {
      const id = (item.rowid ?? item.id) as number | string;
      const local = dirty.get(String(id));
      if (local?.pendingDelete) {
        continue;
      }
      rows.push({
        id,
        data: local ? { ...item, ...local.data } : item,
        dirty: !!local,
      });
    }
    let total = env.data.total;
    if (q.page === 0) {
      const mine = this.sortRecords(
        created.filter((r) => !r.pendingDelete && this.matches(r, q.search) && this.matchesFilters(r, q.filters)),
        q,
      );
      rows.unshift(...mine.map((r) => this.toRow(r)));
      total += mine.length;
    }
    return { rows, total, source: 'server' };
  }

  async listLocal(element: string, q: ListQuery): Promise<ListPage> {
    let recs = (await this.db.objects.where('element').equals(element).toArray()).filter((r) => !r.pendingDelete);
    if (q.search.trim()) {
      recs = recs.filter((r) => this.matches(r, q.search));
    }
    recs = recs.filter((r) => this.matchesFilters(r, q.filters));
    recs = this.sortRecords(recs, q);
    const start = q.page * q.limit;
    return {
      rows: recs.slice(start, start + q.limit).map((r) => this.toRow(r)),
      total: recs.length,
      source: 'local',
    };
  }

  get(element: string, id: number | string): Promise<StoredObject | undefined> {
    return this.db.objects.get([element, id]);
  }

  async resolveLocalId(localId: string): Promise<number | undefined> {
    return (await this.db.idmap.get(localId))?.id;
  }

  async getOrFetch(element: string, id: number | string): Promise<StoredObject | undefined> {
    const local = await this.get(element, id);
    if (local || typeof id === 'string' || !this.connectivity.online()) {
      return local;
    }
    return this.sync.refreshObject(element, id, true);
  }

  private toRow(r: StoredObject): ListRow {
    return { id: r.id, data: r.data, tmpRef: r.tmpRef, dirty: !!r.dirty };
  }

  private matches(r: StoredObject, search: string): boolean {
    const needle = search.trim().toLowerCase();
    if (!needle) {
      return true;
    }
    const hay = [...SEARCH_KEYS.map((k) => r.data[k]), r.tmpRef].filter((v) => v != null).map((v) => String(v).toLowerCase());
    return hay.some((h) => h.includes(needle));
  }

  private matchesFilters(r: StoredObject, filters?: ListFilter[]): boolean {
    if (!filters?.length) {
      return true;
    }
    for (const f of filters) {
      const v = r.data[f.field];
      switch (f.op) {
        case 'eq':
          if (String(v ?? '') !== String(f.value ?? '')) {
            return false;
          }
          break;
        case 'null':
          if (v !== null && v !== undefined && v !== '' && v !== 0) {
            return false;
          }
          break;
        case 'notnull':
          if (v === null || v === undefined || v === '') {
            return false;
          }
          break;
        default:
          break;
      }
    }
    return true;
  }

  private sortRecords(recs: StoredObject[], q: ListQuery): StoredObject[] {
    const dir = q.sortDir === 'desc' ? -1 : 1;
    const key = q.sortField;
    return [...recs].sort((a, b) => {
      const va = a.data[key];
      const vb = b.data[key];
      if (va == null && vb == null) {
        return 0;
      }
      if (va == null) {
        return 1;
      }
      if (vb == null) {
        return -1;
      }
      if (typeof va === 'number' && typeof vb === 'number') {
        return (va - vb) * dir;
      }
      return String(va).localeCompare(String(vb), undefined, { sensitivity: 'base', numeric: true }) * dir;
    });
  }
}
