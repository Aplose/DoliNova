import { Injectable, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { bootEntityId } from './config';
import { AppDb, OutboxOp, StoredObject } from './db';
import { GatewayService, GatewayTransportError } from './gateway.service';
import {
  DolibarrObject,
  Envelope,
  GatewayErrorItem,
  SyncPullResult,
  SyncPushResult,
  SyncPushResultItem,
} from './models';
import { APP_DB } from './tokens';
import { backoffMs, replaceDeep } from './util';

export interface PushOutcome {
  /** The server could not be reached / answered with an infrastructure error: retry with back-off. */
  transportFailed: boolean;
  /** A global condition (session expired, outdated client, revoked device) stops the pipeline. */
  halted: boolean;
  /** Number of operations that reached a final state (done) during this push. */
  done: number;
}

export function serverId(obj: DolibarrObject): number | string {
  return (obj.rowid ?? obj.id) as number | string;
}

function sameConflictValue(a: unknown, b: unknown): boolean {
  const na = a === '' || a === false ? null : a;
  const nb = b === '' || b === false ? null : b;
  if (na == null && nb == null) {
    return true;
  }
  if (typeof na === 'number' || typeof nb === 'number' || (typeof na === 'string' && na !== '' && !isNaN(Number(na))) || (typeof nb === 'string' && nb !== '' && !isNaN(Number(nb)))) {
    if (na != null && nb != null && !isNaN(Number(na)) && !isNaN(Number(nb))) {
      return Number(na) === Number(nb);
    }
  }
  return String(na) === String(nb);
}

/**
 * Pull (initial + differential), push of outbox batches, and replacement of local ids by the
 * definitive ids returned by the server (objects, outbox, idmap, open URL).
 */
@Injectable({ providedIn: 'root' })
export class SyncService {
  private readonly db: AppDb = inject(APP_DB);
  private readonly gateway = inject(GatewayService);
  private readonly router = inject(Router);

  readonly pulling = signal(false);
  readonly lastPull = signal<string | null>(null);
  /** Last local→server id replacement, observed by open screens. */
  readonly lastReplacement = signal<{ localId: string; id: number | string } | null>(null);
  /** Bumped whenever local object data changed because of a sync (screens may reload). */
  readonly dataVersion = signal(0);

  private pullPromise: Promise<boolean> | null = null;

  async init(): Promise<void> {
    this.lastPull.set((await this.db.getMeta<string>('lastPull')) ?? null);
  }

  // --- PULL ----------------------------------------------------------------------------------

  /** Differential pull (initial full pull when no syncToken yet). Single-flight. */
  pull(): Promise<boolean> {
    if (!this.pullPromise) {
      this.pullPromise = this.doPull().finally(() => (this.pullPromise = null));
    }
    return this.pullPromise;
  }

  private async doPull(): Promise<boolean> {
    this.pulling.set(true);
    try {
      const since = (await this.db.getMeta<string>('syncToken')) ?? null;
      let cursor: string | null = null;
      let syncToken: string | null = null;
      do {
        const env: Envelope<SyncPullResult> = await this.gateway.call<SyncPullResult>({
          action: 'sync.pull',
          params: { profile: 'default', since, cursor, limit: 200 },
        });
        if (!env.ok || !env.data) {
          return false;
        }
        await this.applyPull(env.data);
        cursor = env.data.nextCursor ?? null;
        syncToken = env.data.syncToken ?? syncToken;
      } while (cursor);

      if (syncToken) {
        await this.db.setMeta('syncToken', syncToken);
      }
      const now = new Date().toISOString();
      await this.db.setMeta('lastPull', now);
      this.lastPull.set(now);
      this.dataVersion.update((v) => v + 1);
      return true;
    } catch (e) {
      if (e instanceof GatewayTransportError) {
        return false;
      }
      throw e;
    } finally {
      this.pulling.set(false);
    }
  }

  private async applyPull(res: SyncPullResult): Promise<void> {
    await this.db.transaction('rw', this.db.objects, async () => {
      const dirtyKeys = new Set(
        (await this.db.objects.where('dirty').equals(1).toArray()).map((o) => `${o.element}:${o.id}`),
      );
      const rows: StoredObject[] = [];
      for (const ch of res.changes ?? []) {
        const id = ch.id ?? serverId(ch.object);
        if (dirtyKeys.has(`${ch.element}:${id}`)) {
          continue; // local pending changes win; conflicts are detected at push time
        }
        rows.push(this.toStored(ch.element, id, ch.object));
      }
      await this.db.objects.bulkPut(rows);
      for (const d of res.deleted ?? []) {
        if (!dirtyKeys.has(`${d.element}:${d.id}`)) {
          await this.db.objects.delete([d.element, d.id]);
        }
      }
    });
  }

  toStored(element: string, id: number | string, obj: DolibarrObject): StoredObject {
    return {
      element,
      id,
      data: { ...obj, rowid: id },
      tms: (obj.tms as string | undefined) ?? null,
      dirty: 0,
      updatedAt: Date.now(),
    };
  }

  /** Re-reads one object from the server and replaces the local copy (not for dirty objects). */
  async refreshObject(element: string, id: number | string, force = false): Promise<StoredObject | undefined> {
    const local = await this.db.objects.get([element, id]);
    if (local?.dirty && !force) {
      return local;
    }
    try {
      const env = await this.gateway.call<{ object: DolibarrObject }>({
        action: 'object.read',
        element,
        params: { id },
      });
      if (env.ok && env.data?.object) {
        const rec = this.toStored(element, id, env.data.object);
        await this.db.objects.put(rec);
        return rec;
      }
      if (!env.ok && env.errors.some((e) => e.code === 'NOT_FOUND') && local && !local.dirty) {
        await this.db.objects.delete([element, id]);
        return undefined;
      }
    } catch (e) {
      if (!(e instanceof GatewayTransportError)) {
        throw e;
      }
    }
    return this.db.objects.get([element, id]);
  }

  // --- PUSH ----------------------------------------------------------------------------------

  /** Pushes a batch (≤ 50) of outbox operations already marked `sending`. */
  async push(batch: OutboxOp[]): Promise<PushOutcome> {
    const outcome: PushOutcome = { transportFailed: false, halted: false, done: 0 };
    const boot = bootEntityId();
    // This Dexie DB is scoped to the boot entity: force the stamp on every op (N1/N2).
    if (boot !== undefined) {
      for (const o of batch) {
        if (o.entity !== boot) {
          o.entity = boot;
          await this.setOp(o.opId, { entity: boot });
        }
      }
    }
    let env: Envelope<SyncPushResult>;
    try {
      env = await this.gateway.call<SyncPushResult>({
        action: 'sync.push',
        params: {
          operations: batch.map((o) => ({
            opId: o.opId,
            seq: o.seq,
            action: o.action,
            element: o.element,
            entity: o.entity ?? boot,
            localId: o.localId,
            params: o.params,
            dependsOn: o.dependsOn,
          })),
        },
      });
    } catch (e) {
      if (e instanceof GatewayTransportError) {
        outcome.transportFailed = true;
        await this.releaseBatch(batch, true);
        return outcome;
      }
      throw e;
    }

    if (!env.ok || !env.data) {
      const codes = env.errors.map((e) => e.code);
      if (codes.includes('ENTITY_MISMATCH')) {
        // Stop retrying — a pending release + reload looped forever. Gateway reloads once (N2).
        outcome.halted = true;
        await this.failBatch(batch, env.errors[0]);
      } else if (codes.some((c) => ['SESSION_EXPIRED', 'CLIENT_OUTDATED', 'DEVICE_REVOKED', 'DEVICE_UNKNOWN', 'RATE_LIMITED'].includes(c))) {
        outcome.halted = true;
        await this.releaseBatch(batch, false);
      } else if (codes.includes('INTERNAL_ERROR') || codes.includes('DOLIBARR_ERROR')) {
        outcome.transportFailed = true; // retry with back-off
        await this.releaseBatch(batch, true);
      } else {
        // BAD_REQUEST / UNKNOWN_ACTION / FORBIDDEN … for the whole batch: needs attention.
        await this.failBatch(batch, env.errors[0]);
      }
      return outcome;
    }

    for (const m of env.data.idmap ?? []) {
      const op = batch.find((o) => o.localId === m.localId);
      if (op?.action === 'object.create') {
        continue; // handled with the op result below (carries code_client, tms…)
      }
      await this.replaceLocalId(m.localId, m.id, op?.element ?? 'societe', { ref: m.ref });
    }

    const byId = new Map(batch.map((o) => [o.opId, o]));
    for (const r of env.data.results ?? []) {
      const op = byId.get(r.opId);
      if (!op) {
        continue;
      }
      byId.delete(r.opId);
      if (await this.applyResult(op, r, env.data.idmap ?? [])) {
        outcome.done++;
      }
    }
    // Operations missing from the answer: try again later.
    for (const op of byId.values()) {
      await this.setOp(op.opId, { status: 'pending', nextAttemptAt: Date.now() + backoffMs(op.attempts) });
    }
    this.dataVersion.update((v) => v + 1);
    return outcome;
  }

  private async releaseBatch(batch: OutboxOp[], backoff: boolean): Promise<void> {
    for (const op of batch) {
      await this.setOp(op.opId, {
        status: 'pending',
        nextAttemptAt: backoff ? Date.now() + backoffMs(op.attempts) : Date.now(),
        attempts: backoff ? op.attempts : Math.max(0, op.attempts - 1),
      });
    }
  }

  private async failBatch(batch: OutboxOp[], err: GatewayErrorItem | undefined): Promise<void> {
    for (const op of batch) {
      await this.setOp(op.opId, { status: 'error', lastError: err ?? { code: 'INTERNAL_ERROR', message: '' } });
    }
  }

  private async setOp(opId: string, patch: Partial<OutboxOp>): Promise<void> {
    await this.db.outbox.where('opId').equals(opId).modify(patch);
  }

  /** @returns true when the operation is finished (removed from the outbox). */
  private async applyResult(
    op: OutboxOp,
    r: SyncPushResultItem,
    idmap: { localId: string; id: number; ref?: string }[],
  ): Promise<boolean> {
    switch (r.status) {
      case 'done': {
        await this.applyDone(op, r, idmap);
        return true;
      }
      case 'pending': {
        await this.setOp(op.opId, { status: 'pending', nextAttemptAt: Date.now() + backoffMs(op.attempts) });
        return false;
      }
      case 'conflict': {
        return this.handleConflict(
          op,
          r.errors?.[0] ?? { code: 'CONFLICT', message: '' },
          (r.data?.['server'] as DolibarrObject | undefined) ?? null,
          (r.data?.['changedFields'] as string[] | undefined) ?? [],
        );
      }
      case 'rejected':
      default: {
        const err = r.errors?.[0] ?? { code: 'DOLIBARR_ERROR', message: '' };
        if (err.code === 'CONFLICT') {
          return this.handleConflict(
            op,
            err,
            (r.data?.['server'] as DolibarrObject | undefined) ?? null,
            (r.data?.['changedFields'] as string[] | undefined) ?? [],
          );
        } else if (err.code === 'DEPENDENCY_PENDING') {
          await this.setOp(op.opId, { status: 'pending', nextAttemptAt: Date.now() + backoffMs(op.attempts) });
        } else if (err.code === 'ENTITY_MISMATCH') {
          // Do not auto-reload/retry here — that looped with applyContractCodes + outbox heal.
          const boot = bootEntityId();
          await this.setOp(op.opId, {
            entity: boot ?? op.entity,
            status: 'error',
            lastError: err,
          });
        } else {
          await this.setOp(op.opId, { status: 'error', lastError: err });
        }
        return false;
      }
    }
  }

  private async applyDone(
    batchOp: OutboxOp,
    r: SyncPushResultItem,
    idmap: { localId: string; id: number; ref?: string }[],
  ): Promise<void> {
    const data = r.data ?? {};
    // Re-read: an earlier result of this very batch may have rewritten this operation's ids.
    const op = (await this.db.outbox.where('opId').equals(batchOp.opId).first()) ?? batchOp;
    await this.db.outbox.where('opId').equals(op.opId).delete();

    if (op.action === 'object.create') {
      const localId = (data['localId'] as string | undefined) ?? op.localId;
      const id = (data['id'] ?? idmap.find((m) => m.localId === localId)?.id) as number | undefined;
      if (localId && id !== undefined) {
        await this.replaceLocalId(localId, id, op.element, data);
      }
      return;
    }

    if (op.action === 'object.delete') {
      const id = op.params['id'] as number | string;
      await this.db.objects.delete([op.element, id]);
      return;
    }

    // update
    const id = op.params['id'] as number | string;
    const rec = await this.db.objects.get([op.element, id]);
    if (!rec) {
      return;
    }
    const tms = (data['tms'] as string | undefined) ?? (data['object'] as DolibarrObject | undefined)?.tms;
    rec.dirty = (await this.hasPendingOps(op.element, id)) ? 1 : 0;
    if (tms) {
      rec.tms = tms;
      rec.data = { ...rec.data, tms };
    }
    await this.db.objects.put(rec);
    if (!tms && !rec.dirty) {
      void this.refreshObject(op.element, id, true); // learn the new tms for later baseTms checks
    }
  }

  private async hasPendingOps(element: string, id: number | string): Promise<boolean> {
    const ops = await this.db.outbox.where('element').equals(element).toArray();
    return ops.some((o) => o.params['id'] === id || o.localId === id);
  }

  /**
   * OFF-31: auto-merge when client/server field changes do not overlap; otherwise surface conflict.
   * @returns true only when the op was fully resolved (rare — auto-merge requeues, so false).
   */
  private async handleConflict(
    op: OutboxOp,
    err: GatewayErrorItem,
    server: DolibarrObject | null,
    serverChangedFields: string[],
  ): Promise<boolean> {
    if (!server || op.action !== 'object.update') {
      await this.setOp(op.opId, {
        status: 'conflict',
        lastError: err,
        server,
        changedFields: serverChangedFields,
      });
      return false;
    }

    const mine = (op.params['values'] ?? {}) as Record<string, unknown>;
    const base = (op.params['baseValues'] ?? {}) as Record<string, unknown>;
    const overlapping: string[] = [];
    if (Object.keys(base).length) {
      for (const field of Object.keys(mine)) {
        const baseVal = field in base ? base[field] : null;
        const srvVal = field in server ? (server as Record<string, unknown>)[field] : null;
        if (sameConflictValue(srvVal, baseVal)) {
          continue;
        }
        if (sameConflictValue(mine[field], srvVal)) {
          continue;
        }
        if (!sameConflictValue(mine[field], baseVal)) {
          overlapping.push(field);
        }
      }
    } else if (serverChangedFields.length) {
      overlapping.push(...serverChangedFields.filter((f) => f in mine));
    } else {
      overlapping.push(...Object.keys(mine));
    }

    if (overlapping.length === 0) {
      // Auto-merge: rebase on server tms and retry (same as keepMine).
      const tms = server.tms;
      const params = { ...op.params };
      if (tms) {
        params['baseTms'] = tms;
        const baseValues: Record<string, unknown> = { ...(params['baseValues'] ?? {}) };
        for (const k of Object.keys(mine)) {
          if (k in server) {
            baseValues[k] = (server as Record<string, unknown>)[k];
          }
        }
        params['baseValues'] = baseValues;
      }
      await this.setOp(op.opId, {
        params,
        status: 'pending',
        attempts: 0,
        nextAttemptAt: 0,
        lastError: null,
        server: null,
        changedFields: [],
      });
      return false;
    }

    await this.setOp(op.opId, {
      status: 'conflict',
      lastError: err,
      server,
      changedFields: overlapping,
    });
    return false;
  }

  // --- localId replacement ---------------------------------------------------------------------

  /** Replaces a temporary id everywhere: object, remaining outbox operations, idmap, open URL. */
  async replaceLocalId(
    localId: string,
    id: number,
    element: string,
    serverData: Record<string, any> = {},
  ): Promise<void> {
    await this.db.transaction('rw', [this.db.objects, this.db.outbox, this.db.idmap], async () => {
      // 1. outbox: rewrite ids (and ids used as references inside values)
      const ops = await this.db.outbox.toArray();
      for (const o of ops) {
        const params = replaceDeep(o.params, localId, id);
        if (params !== o.params && JSON.stringify(params) !== JSON.stringify(o.params)) {
          await this.db.outbox.update(o.seq!, { params });
        }
      }
      // 2. object
      const old = await this.db.objects.get([element, localId]);
      if (old) {
        const remaining = (await this.db.outbox.where('element').equals(element).toArray()).some(
          (o) => o.params['id'] === id,
        );
        const tms = (serverData['tms'] as string | undefined) ?? null;
        const data: DolibarrObject = { ...old.data, rowid: id };
        for (const key of ['ref', 'code_client', 'code_fournisseur']) {
          if (serverData[key] !== undefined && serverData[key] !== null) {
            data[key] = serverData[key];
          }
        }
        if (tms) {
          data.tms = tms;
        }
        await this.db.objects.delete([element, localId]);
        await this.db.objects.put({
          element,
          id,
          data,
          tms,
          dirty: remaining ? 1 : 0,
          pendingDelete: old.pendingDelete,
          updatedAt: Date.now(),
        });
      }
      // 3. mirror of the server idmap
      await this.db.idmap.put({ localId, id, element, ref: serverData['ref'] as string | undefined, at: Date.now() });
    });

    this.lastReplacement.set({ localId, id });
    this.rewriteOpenUrl(localId, id);
  }

  private rewriteOpenUrl(localId: string, id: number): void {
    const url = this.router.url;
    for (const needle of new Set([localId, encodeURIComponent(localId)])) {
      if (url.includes(needle)) {
        void this.router.navigateByUrl(url.replace(needle, String(id)), { replaceUrl: true });
        return;
      }
    }
  }
}
