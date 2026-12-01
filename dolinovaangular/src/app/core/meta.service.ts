import { Injectable, inject, signal } from '@angular/core';
import { AppDb } from './db';
import { GatewayService, GatewayTransportError } from './gateway.service';
import { APP_DB } from './tokens';
import { Catalog, Schema, SchemaContext } from './models';
import { fallbackCatalog, fallbackSchema } from './fallback-meta';

/** `meta.catalog` / `meta.schema` — network first, Dexie cache as offline fallback. */
@Injectable({ providedIn: 'root' })
export class MetaService {
  private readonly db: AppDb = inject(APP_DB);
  private readonly gateway = inject(GatewayService);

  readonly catalog = signal<Catalog | null>(null);
  private readonly schemaCache = new Map<string, Schema>();

  async loadCatalog(): Promise<Catalog> {
    try {
      const env = await this.gateway.call<Catalog>({ action: 'meta.catalog' });
      if (env.ok && env.data) {
        this.catalog.set(env.data);
        await this.db.setMeta('catalog', env.data);
        return env.data;
      }
    } catch (e) {
      if (!(e instanceof GatewayTransportError)) {
        throw e;
      }
    }
    const cached = await this.db.getMeta<Catalog>('catalog');
    const catalog = cached ?? fallbackCatalog();
    this.catalog.set(catalog);
    return catalog;
  }

  async getSchema(element: string, context: SchemaContext): Promise<Schema> {
    const key = `schema:${element}:${context}`;
    const mem = this.schemaCache.get(key);
    if (mem) {
      return mem;
    }
    try {
      const env = await this.gateway.call<Schema>({ action: 'meta.schema', element, params: { context } });
      if (env.ok && env.data) {
        this.schemaCache.set(key, env.data);
        await this.db.setMeta(key, env.data);
        return env.data;
      }
    } catch (e) {
      if (!(e instanceof GatewayTransportError)) {
        throw e;
      }
    }
    const cached = await this.db.getMeta<Schema>(key);
    if (cached) {
      this.schemaCache.set(key, cached);
      return cached;
    }
    // Never loaded and server unreachable (or action unavailable): minimal built-in schema.
    return fallbackSchema(element, context);
  }

  /** Forces a reload from the server on next access (after catalog hash change, reconnect…). */
  invalidateSchemas(): void {
    this.schemaCache.clear();
  }
}
