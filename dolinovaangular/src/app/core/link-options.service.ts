import { Injectable, inject } from '@angular/core';
import { AppDb } from './db';
import { ConnectivityService } from './connectivity.service';
import { GatewayService, GatewayTransportError } from './gateway.service';
import { ListResult, SchemaOption } from './models';
import { APP_DB } from './tokens';

/**
 * Options for `autocomplete` widgets (e.g. country, `linkElement = c_country`).
 * The contract of lot 0 has no dedicated action: the dictionary is read through `object.list`
 * on the link element (assumption documented in the README); labels are cached in Dexie so the
 * form still works offline.
 */
@Injectable({ providedIn: 'root' })
export class LinkOptionsService {
  private readonly db: AppDb = inject(APP_DB);
  private readonly gateway = inject(GatewayService);
  private readonly connectivity = inject(ConnectivityService);

  private readonly mem = new Map<string, Map<string, string>>();

  async search(linkElement: string, term: string): Promise<SchemaOption[]> {
    const cache = await this.cache(linkElement);
    if (this.connectivity.online()) {
      try {
        const env = await this.gateway.call<ListResult>({
          action: 'object.list',
          element: linkElement,
          params: { page: 0, limit: 20, search: term || undefined },
        });
        if (env.ok && env.data) {
          const out: SchemaOption[] = [];
          for (const it of env.data.items) {
            const value = (it['rowid'] ?? it['id']) as number | string;
            const person = [it['firstname'], it['lastname']].filter(Boolean).join(' ');
            const label = String(it['label'] ?? it['nom'] ?? (person !== '' ? person : null) ?? it['code'] ?? value);
            cache.set(String(value), label);
            out.push({ value, label });
          }
          void this.persist(linkElement, cache);
          return out;
        }
      } catch (e) {
        if (!(e instanceof GatewayTransportError)) {
          throw e;
        }
      }
    }
    const needle = term.trim().toLowerCase();
    return [...cache.entries()]
      .filter(([, label]) => !needle || label.toLowerCase().includes(needle))
      .slice(0, 20)
      .map(([value, label]) => ({ value: /^\d+$/.test(value) ? Number(value) : value, label }));
  }

  /** Display label for a stored value (falls back to the raw value). */
  async label(linkElement: string, value: unknown): Promise<string> {
    if (value === null || value === undefined || value === '') {
      return '';
    }
    const cache = await this.cache(linkElement);
    return cache.get(String(value)) ?? String(value);
  }

  private async cache(linkElement: string): Promise<Map<string, string>> {
    let m = this.mem.get(linkElement);
    if (!m) {
      const stored = await this.db.getMeta<[string, string][]>(`link:${linkElement}`);
      m = new Map(stored ?? []);
      this.mem.set(linkElement, m);
    }
    return m;
  }

  private persist(linkElement: string, m: Map<string, string>): Promise<void> {
    return this.db.setMeta(`link:${linkElement}`, [...m.entries()]);
  }
}
