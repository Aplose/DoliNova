import { DestroyRef, Injectable, computed, inject, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { liveQuery } from 'dexie';
import { from } from 'rxjs';
import { bootEntityId } from './config';
import { AppDb, OutboxOp, StoredObject } from './db';
import { ConnectivityService } from './connectivity.service';
import { DeviceService } from './device.service';
import { GatewayService } from './gateway.service';
import { DolibarrObject } from './models';
import { SyncService } from './sync.service';
import { APP_DB } from './tokens';
import { isLocalId, makeLocalId, makeTempRef, uuidv7 } from './util';

/**
 * ALL writes go through the outbox (ADR-0002): the local replica is updated optimistically in the
 * same Dexie transaction that records the operation, then a push is attempted immediately when
 * online. Pushes resume on network return, app start, tab focus, and with exponential back-off.
 */
@Injectable({ providedIn: 'root' })
export class OutboxService {
  private readonly db: AppDb = inject(APP_DB);
  private readonly device = inject(DeviceService);
  private readonly connectivity = inject(ConnectivityService);
  private readonly gateway = inject(GatewayService);
  private readonly sync = inject(SyncService);
  private readonly destroyRef = inject(DestroyRef);

  /** Live view of the outbox (ordered by seq). */
  readonly ops = toSignal(from(liveQuery(() => this.db.outbox.orderBy('seq').toArray())), {
    initialValue: [] as OutboxOp[],
  });
  readonly pendingCount = computed(() => this.ops().length);
  /** Ops that must be synced or discarded before switching entity (review #1). */
  readonly blockingCount = computed(
    () => this.ops().filter((o) => o.status === 'pending' || o.status === 'sending' || o.status === 'error').length,
  );
  readonly flushing = signal(false);

  hasBlockingOps(): boolean {
    return this.blockingCount() > 0;
  }

  private running = false;
  private rerun = false;
  private timer: ReturnType<typeof setTimeout> | null = null;

  /** Call once at startup: crash recovery, then listeners that trigger pushes. */
  async init(): Promise<void> {
    // Operations left `sending` by a closed tab are sent again (same opId => no duplicate, CA-23/24).
    await this.db.outbox.where('status').equals('sending').modify({ status: 'pending', nextAttemptAt: 0 });

    // Restamp ops that still carry another entity; only then re-queue ENTITY_MISMATCH.
    // If the stamp already matches boot, leave the error (retrying would loop forever).
    const boot = bootEntityId();
    if (boot !== undefined) {
      await this.db.outbox.toCollection().modify((op) => {
        const wrongStamp = op.entity !== boot;
        if (!wrongStamp) {
          return;
        }
        op.entity = boot;
        if (op.status === 'error' && op.lastError?.code === 'ENTITY_MISMATCH') {
          op.status = 'pending';
          op.attempts = 0;
          op.nextAttemptAt = 0;
          op.lastError = null;
        }
      });
    }

    this.connectivity.onBackOnline(() => void this.flush());
    document.addEventListener('visibilitychange', () => {
      if (document.visibilityState === 'visible') {
        void this.flush();
      }
    });
    // Reachability probe while the browser is online but the server did not answer.
    const probe = setInterval(() => {
      if (this.connectivity.browserOnline() && !this.connectivity.reachable()) {
        void this.gateway.whoami().then(() => this.flush());
      }
    }, 15_000);
    this.destroyRef.onDestroy(() => {
      clearInterval(probe);
      if (this.timer) {
        clearTimeout(this.timer);
      }
    });
    void this.flush();
  }

  // --- local writes ------------------------------------------------------------------------------

  /** Creates an object locally (temp id/ref, unsynced) and queues `object.create`. */
  async create(element: string, values: Record<string, any>): Promise<StoredObject> {
    const seq = await this.device.nextSeq(element);
    const localId = makeLocalId(this.device.localDeviceId(), element, seq);
    const tmpRef = makeTempRef(this.device.shortUid(), element, seq);
    // Unset fields are not sent: the server applies the Dolibarr defaults.
    values = Object.fromEntries(Object.entries(values).filter(([, v]) => v !== null && v !== undefined && v !== ''));
    const rec: StoredObject = {
      element,
      id: localId,
      localId,
      tmpRef,
      data: { ...values, rowid: localId },
      tms: null,
      dirty: 1,
      updatedAt: Date.now(),
    };
    await this.db.transaction('rw', [this.db.objects, this.db.outbox], async () => {
      await this.db.objects.put(rec);
      await this.db.outbox.add(this.newOp('object.create', element, { localId, values }, [], localId));
    });
    void this.flush();
    return rec;
  }

  /** Updates an object locally and queues `object.update` carrying only the changed fields. */
  async update(element: string, id: number | string, values: Record<string, any>): Promise<void> {
    await this.db.transaction('rw', [this.db.objects, this.db.outbox], async () => {
      const rec = await this.db.objects.get([element, id]);
      if (!rec) {
        throw new Error(`object ${element}:${id} not found locally`);
      }
      const changed: Record<string, any> = {};
      const baseValues: Record<string, any> = {};
      for (const [k, v] of Object.entries(values)) {
        const before = rec.data[k] === '' ? null : (rec.data[k] ?? null);
        const after = v === '' ? null : (v ?? null);
        if (JSON.stringify(before) !== JSON.stringify(after)) {
          changed[k] = v;
          baseValues[k] = before;
        }
      }
      if (Object.keys(changed).length === 0) {
        return;
      }
      const last = await this.lastOpFor(element, id);
      const params: Record<string, any> = { id, values: changed, baseValues };
      // Only the first operation of a chain carries baseTms; later ones depend on it (ordering).
      if (!last && !isLocalId(id) && rec.tms) {
        params['baseTms'] = rec.tms;
      }
      rec.data = { ...rec.data, ...changed };
      rec.dirty = 1;
      rec.updatedAt = Date.now();
      await this.db.objects.put(rec);
      await this.db.outbox.add(
        this.newOp('object.update', element, params, last ? [last.opId] : [], isLocalId(id) ? id : undefined),
      );
    });
    void this.flush();
  }

  /** Deletes an object (queued). A never-synced object is simply dropped with its operations. */
  async remove(element: string, id: number | string): Promise<void> {
    await this.db.transaction('rw', [this.db.objects, this.db.outbox], async () => {
      const ops = (await this.db.outbox.where('element').equals(element).toArray()).filter(
        (o) => o.params['id'] === id || o.localId === id,
      );
      if (isLocalId(id) && ops.every((o) => o.status !== 'sending')) {
        await this.db.outbox.bulkDelete(ops.map((o) => o.seq!));
        await this.db.objects.delete([element, id]);
        return;
      }
      const rec = await this.db.objects.get([element, id]);
      if (rec) {
        rec.dirty = 1;
        rec.pendingDelete = true;
        await this.db.objects.put(rec);
      }
      const last = ops.at(-1);
      await this.db.outbox.add(
        this.newOp('object.delete', element, { id }, last ? [last.opId] : [], isLocalId(id) ? id : undefined),
      );
    });
    void this.flush();
  }

  // --- sync center actions ---------------------------------------------------------------------------

  /** Puts an errored/conflicted operation back in the queue. */
  async resend(opId: string): Promise<void> {
    const boot = bootEntityId();
    await this.db.outbox
      .where('opId')
      .equals(opId)
      .modify({
        status: 'pending',
        attempts: 0,
        nextAttemptAt: 0,
        lastError: null,
        ...(boot !== undefined ? { entity: boot } : {}),
      });
    void this.flush();
  }

  /** Fixes the values of an operation (after a VALIDATION_FAILED…) and resends it. */
  async fix(opId: string, values: Record<string, any>): Promise<void> {
    const op = await this.db.outbox.where('opId').equals(opId).first();
    if (!op) {
      return;
    }
    await this.db.transaction('rw', [this.db.objects, this.db.outbox], async () => {
      const params = { ...op.params, values: { ...(op.params['values'] ?? {}), ...values } };
      await this.db.outbox.update(op.seq!, {
        params,
        status: 'pending',
        attempts: 0,
        nextAttemptAt: 0,
        lastError: null,
      });
      const target = (op.action === 'object.create' ? op.localId : op.params['id']) as number | string | undefined;
      if (target !== undefined) {
        const rec = await this.db.objects.get([op.element, target]);
        if (rec) {
          rec.data = { ...rec.data, ...values };
          await this.db.objects.put(rec);
        }
      }
    });
    void this.flush();
  }

  /** Drops an operation and all operations depending on it; reverts the local object. */
  async abandon(opId: string): Promise<void> {
    const all = await this.db.outbox.toArray();
    const drop = new Set<string>([opId]);
    let grew = true;
    while (grew) {
      grew = false;
      for (const o of all) {
        if (!drop.has(o.opId) && o.dependsOn.some((d) => drop.has(d))) {
          drop.add(o.opId);
          grew = true;
        }
      }
    }
    const dropped = all.filter((o) => drop.has(o.opId));
    await this.db.transaction('rw', [this.db.objects, this.db.outbox], async () => {
      await this.db.outbox.bulkDelete(dropped.map((o) => o.seq!));
      const left = await this.db.outbox.toArray();
      for (const o of dropped) {
        const target = (o.action === 'object.create' ? o.localId : o.params['id']) as number | string | undefined;
        if (target === undefined) {
          continue;
        }
        if (o.action === 'object.create') {
          await this.db.objects.delete([o.element, target]);
          continue;
        }
        const rec = await this.db.objects.get([o.element, target]);
        if (rec) {
          rec.pendingDelete = false;
          rec.dirty = left.some((x) => x.element === o.element && (x.params['id'] === target || x.localId === target)) ? 1 : 0;
          await this.db.objects.put(rec);
        }
      }
    });
    // Revert optimistic edits with the server copy.
    for (const o of dropped.filter((x) => x.action !== 'object.create')) {
      const target = o.params['id'] as number | string;
      if (!isLocalId(target)) {
        void this.sync.refreshObject(o.element, target);
      }
    }
  }

  /** Conflict: keep the server version — drop my operation(s) and adopt the server object. */
  async keepServer(opId: string): Promise<void> {
    const op = await this.db.outbox.where('opId').equals(opId).first();
    if (!op) {
      return;
    }
    const server = op.server as DolibarrObject | null | undefined;
    await this.abandon(opId);
    const id = op.params['id'] as number | string;
    if (server) {
      await this.db.objects.put(this.sync.toStored(op.element, id, server));
    }
  }

  /** Conflict: keep my version — rebase on the server `tms` and resend. */
  async keepMine(opId: string): Promise<void> {
    const op = await this.db.outbox.where('opId').equals(opId).first();
    if (!op) {
      return;
    }
    const tms = (op.server as DolibarrObject | null | undefined)?.tms;
    const params = { ...op.params };
    if (tms) {
      params['baseTms'] = tms;
      // Rebase baseValues on the server snapshot for the fields we still send.
      const server = (op.server ?? {}) as Record<string, unknown>;
      const values = (params['values'] ?? {}) as Record<string, unknown>;
      const baseValues: Record<string, unknown> = { ...(params['baseValues'] ?? {}) };
      for (const k of Object.keys(values)) {
        if (k in server) {
          baseValues[k] = server[k];
        }
      }
      params['baseValues'] = baseValues;
    } else {
      delete params['baseTms'];
    }
    await this.db.outbox.update(op.seq!, {
      params,
      status: 'pending',
      attempts: 0,
      nextAttemptAt: 0,
      lastError: null,
      server: null,
      changedFields: [],
    });
    void this.flush();
  }

  /**
   * Field-level merge (OFF-31): for each overlapping field pick mine or server, then resend.
   */
  async mergeFields(opId: string, choices: Record<string, 'mine' | 'server'>): Promise<void> {
    const op = await this.db.outbox.where('opId').equals(opId).first();
    if (!op || !op.server) {
      return;
    }
    const mine = { ...((op.params['values'] ?? {}) as Record<string, unknown>) };
    const server = op.server as Record<string, unknown>;
    const baseValues = { ...((op.params['baseValues'] ?? {}) as Record<string, unknown>) };
    for (const [field, choice] of Object.entries(choices)) {
      if (choice === 'server') {
        mine[field] = server[field];
        baseValues[field] = server[field];
      }
    }
    const tms = server['tms'];
    const params: Record<string, any> = {
      ...op.params,
      values: mine,
      baseValues,
    };
    if (tms) {
      params['baseTms'] = tms;
    }
    await this.db.outbox.update(op.seq!, {
      params,
      status: 'pending',
      attempts: 0,
      nextAttemptAt: 0,
      lastError: null,
      server: null,
      changedFields: [],
    });
    const id = op.params['id'] as number | string;
    const rec = await this.db.objects.get([op.element, id]);
    if (rec) {
      rec.data = { ...rec.data, ...mine };
      await this.db.objects.put(rec);
    }
    void this.flush();
  }

  /** Whole outbox as JSON (offered when a device is revoked). */
  async exportJson(): Promise<string> {
    return JSON.stringify(
      { exportedAt: new Date().toISOString(), operations: await this.db.outbox.orderBy('seq').toArray() },
      null,
      2,
    );
  }

  // --- push pipeline ------------------------------------------------------------------------------------

  /** Sends due operations (single-flight). Safe to call at any time. */
  async flush(): Promise<void> {
    if (this.running) {
      this.rerun = true;
      return;
    }
    this.running = true;
    this.flushing.set(true);
    try {
      do {
        this.rerun = false;
        // `reachable` is only a hint: an attempt is the only way to learn the server is back.
        if (!this.connectivity.browserOnline() || this.gateway.blocked()) {
          break;
        }
        for (;;) {
          const batch = await this.nextBatch();
          if (batch.length === 0) {
            break;
          }
          await this.db.transaction('rw', this.db.outbox, async () => {
            for (const op of batch) {
              op.attempts += 1;
              await this.db.outbox.update(op.seq!, { status: 'sending', attempts: op.attempts });
            }
          });
          const outcome = await this.sync.push(batch);
          if (outcome.transportFailed || outcome.halted || outcome.done === 0) {
            break; // retry later (timer / online event / user action)
          }
        }
      } while (this.rerun);
    } finally {
      this.running = false;
      this.flushing.set(false);
      await this.scheduleRetry();
    }
  }

  /** Due, unblocked `pending` operations in seq order (≤ 50). */
  private async nextBatch(): Promise<OutboxOp[]> {
    const all = await this.db.outbox.orderBy('seq').toArray();
    const now = Date.now();
    const included = new Set<string>();
    const excluded = new Set<string>();
    const batch: OutboxOp[] = [];
    for (const op of all) {
      const blockedByDep = op.dependsOn.some((d) => excluded.has(d));
      const eligible = op.status === 'pending' && op.nextAttemptAt <= now && !blockedByDep && batch.length < 50;
      if (eligible) {
        batch.push(op);
        included.add(op.opId);
      } else {
        excluded.add(op.opId);
      }
    }
    return batch;
  }

  private async scheduleRetry(): Promise<void> {
    if (this.timer) {
      clearTimeout(this.timer);
      this.timer = null;
    }
    if (!this.connectivity.browserOnline() || this.gateway.blocked()) {
      return; // resumed by the `online` event / user action
    }
    const pending = await this.db.outbox.where('status').equals('pending').toArray();
    if (pending.length === 0) {
      return;
    }
    const next = Math.min(...pending.map((o) => o.nextAttemptAt));
    const delay = Math.max(1000, next - Date.now());
    this.timer = setTimeout(() => void this.flush(), delay);
  }

  // --- helpers --------------------------------------------------------------------------------------------

  private newOp(
    action: OutboxOp['action'],
    element: string,
    params: Record<string, any>,
    dependsOn: string[],
    localId?: string,
  ): OutboxOp {
    const bootEntity = bootEntityId();
    return {
      opId: uuidv7(),
      action,
      element,
      entity: bootEntity,
      localId,
      params,
      dependsOn,
      status: 'pending',
      attempts: 0,
      nextAttemptAt: 0,
      lastError: null,
      createdAt: Date.now(),
    };
  }

  private async lastOpFor(element: string, id: number | string): Promise<OutboxOp | undefined> {
    const ops = (await this.db.outbox.where('element').equals(element).toArray()).filter(
      (o) => o.params['id'] === id || o.localId === id,
    );
    return ops.sort((a, b) => a.seq! - b.seq!).at(-1);
  }
}
