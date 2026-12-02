import { Injectable, inject } from '@angular/core';
import { AppDb } from './db';
import { ConnectivityService } from './connectivity.service';
import { GatewayService, GatewayTransportError } from './gateway.service';
import { ListResult, SchemaOption } from './models';
import { APP_DB } from './tokens';

/** linkElements served by meta.dict (dictionaries / special lists). */
const DICT_LINKS = new Set([
  'c_country',
  'c_departements',
  'c_typent',
  'c_effectif',
  'c_forme_juridique',
  'c_stcomm',
  'c_stcommcontact',
  'c_civility',
  'c_prospectlevel',
  'c_prospectcontactlevel',
  'c_paiement',
  'c_payment_term',
  'c_shipment_mode',
  'c_barcode_type',
  'c_incoterms',
  'c_tva',
  'c_input_reason',
  'c_currencies',
  'c_availability',
  'c_type_contact',
  'c_ticket_severity',
  'c_ticket_category',
  'c_holiday_types',
  'adherent_type',
  'categorie',
  'user',
  'bank_account',
  'entrepot',
  'societe',
  'product',
  'project',
  'contact',
]);

/**
 * Options for `autocomplete` / `multiselect` widgets.
 * Dictionaries go through `meta.dict`; business objects prefer `object.list` with dict fallback.
 */
@Injectable({ providedIn: 'root' })
export class LinkOptionsService {
  private readonly db: AppDb = inject(APP_DB);
  private readonly gateway = inject(GatewayService);
  private readonly connectivity = inject(ConnectivityService);

  private readonly mem = new Map<string, Map<string, string>>();

  isDict(linkElement: string): boolean {
    return DICT_LINKS.has(linkElement);
  }

  cacheKey(linkElement: string, linkFilter?: string | null): string {
    return linkFilter ? `${linkElement}:${linkFilter}` : linkElement;
  }

  async search(linkElement: string, term: string, linkFilter?: string | null): Promise<SchemaOption[]> {
    const key = this.cacheKey(linkElement, linkFilter);
    const cache = await this.cache(key);
    if (this.connectivity.online()) {
      try {
        if (this.isDict(linkElement)) {
          const env = await this.gateway.call<{ options: SchemaOption[] }>({
            action: 'meta.dict',
            params: {
              dict: linkElement,
              search: term || undefined,
              limit: 30,
              linkFilter: linkFilter || undefined,
            },
          });
          if (env.ok && env.data?.options) {
            for (const o of env.data.options) {
              cache.set(String(o.value), o.label);
            }
            void this.persist(key, cache);
            return env.data.options;
          }
        } else {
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
            void this.persist(key, cache);
            return out;
          }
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
  async label(linkElement: string, value: unknown, linkFilter?: string | null): Promise<string> {
    if (value === null || value === undefined || value === '') {
      return '';
    }
    const key = this.cacheKey(linkElement, linkFilter);
    const cache = await this.cache(key);
    const hit = cache.get(String(value));
    if (hit) {
      return hit;
    }
    if (this.connectivity.online() && this.isDict(linkElement)) {
      const opts = await this.search(linkElement, String(value), linkFilter);
      const found = opts.find((o) => String(o.value) === String(value));
      if (found) {
        return found.label;
      }
    }
    return String(value);
  }

  async labels(linkElement: string, values: unknown[], linkFilter?: string | null): Promise<string> {
    const parts: string[] = [];
    for (const v of values) {
      const l = await this.label(linkElement, v, linkFilter);
      if (l) {
        parts.push(l);
      }
    }
    return parts.join(', ');
  }

  private async cache(key: string): Promise<Map<string, string>> {
    let m = this.mem.get(key);
    if (!m) {
      const stored = await this.db.getMeta<[string, string][]>(`link:${key}`);
      m = new Map(stored ?? []);
      this.mem.set(key, m);
    }
    return m;
  }

  private persist(key: string, m: Map<string, string>): Promise<void> {
    return this.db.setMeta(`link:${key}`, [...m.entries()]);
  }
}
