import { IDBKeyRange as FakeKeyRange, indexedDB as fakeIndexedDB } from 'fake-indexeddb';
import { signal } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Router } from '@angular/router';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { ConnectivityService } from './connectivity.service';
import { AppDb } from './db';
import { DeviceService } from './device.service';
import { GatewayService } from './gateway.service';
import { Envelope, SyncPushResultItem } from './models';
import { OutboxService } from './outbox.service';
import { SyncService } from './sync.service';
import { APP_DB } from './tokens';

let counter = 0;

function env<T>(data: T): Envelope<T> {
  return { ok: true, data, errors: [], warnings: [] };
}

describe('Outbox + Sync (offline create → reconnect)', () => {
  let db: AppDb;
  let outbox: OutboxService;
  let sync: SyncService;
  let connectivity: ConnectivityService;
  let pushed: { opId: string; action: string; params: any; dependsOn: string[] }[][];
  let answer: (ops: any[]) => { results: SyncPushResultItem[]; idmap: any[] };
  const navigateByUrl = vi.fn();

  beforeEach(async () => {
    db = new AppDb(`test-${++counter}`, { indexedDB: fakeIndexedDB, IDBKeyRange: FakeKeyRange });
    pushed = [];
    navigateByUrl.mockReset();
    const gateway = {
      blocked: signal(false),
      call: vi.fn(async (opts: { action: string; params?: any }) => {
        if (opts.action === 'sync.push') {
          pushed.push(opts.params.operations);
          return env(answer(opts.params.operations));
        }
        return env({});
      }),
      whoami: vi.fn(async () => null),
    };
    TestBed.configureTestingModule({
      providers: [
        { provide: APP_DB, useValue: db },
        { provide: GatewayService, useValue: gateway },
        { provide: Router, useValue: { url: '/', navigateByUrl } },
      ],
    });
    connectivity = TestBed.inject(ConnectivityService);
    await TestBed.inject(DeviceService).init();
    outbox = TestBed.inject(OutboxService);
    sync = TestBed.inject(SyncService);
  });

  it('keeps writes in the outbox while offline, then replaces the localId on reconnect (CA-20..22)', async () => {
    connectivity.browserOnline.set(false);

    const rec = await outbox.create('societe', { nom: 'Dupont SARL', code_client: 'auto' });
    expect(rec.id).toMatch(/^tmp:dev_[0-9A-F]{4}:societe:1$/);
    expect(rec.tmpRef).toMatch(/^~TI-[0-9A-F]{4}-0001$/);
    expect(rec.dirty).toBe(1);

    await outbox.update('societe', rec.id, { phone: '0411939014' });
    const ops = await db.outbox.orderBy('seq').toArray();
    expect(ops.map((o) => o.action)).toEqual(['object.create', 'object.update']);
    expect(ops[1].dependsOn).toEqual([ops[0].opId]);
    expect(pushed).toHaveLength(0); // offline: nothing sent

    // reopening keeps the modifications
    expect((await db.objects.get(['societe', rec.id]))!.data['phone']).toBe('0411939014');

    answer = (operations) => ({
      results: operations.map((o) =>
        o.action === 'object.create'
          ? { opId: o.opId, status: 'done' as const, data: { id: 42, ref: 'Dupont SARL', code_client: 'CU2612-0042', tms: '2026-12-01T10:00:00Z', localId: rec.id } }
          : { opId: o.opId, status: 'done' as const, data: { id: 42, tms: '2026-12-01T10:00:05Z' } },
      ),
      idmap: [{ localId: rec.id as string, id: 42, ref: 'Dupont SARL' }],
    });

    connectivity.browserOnline.set(true);
    await outbox.flush();

    expect(pushed).toHaveLength(1);
    expect(pushed[0].map((o) => o.action)).toEqual(['object.create', 'object.update']);
    // the update's target was rewritten before/at replacement; ops are gone from the outbox
    expect(await db.outbox.count()).toBe(0);
    expect(await db.objects.get(['societe', rec.id])).toBeUndefined();
    const synced = await db.objects.get(['societe', 42]);
    expect(synced).toBeDefined();
    expect(synced!.dirty).toBe(0);
    expect(synced!.tmpRef).toBeUndefined();
    expect(synced!.data['code_client']).toBe('CU2612-0042');
    expect(synced!.data['phone']).toBe('0411939014');
    expect((await db.idmap.get(rec.id as string))!.id).toBe(42);
  });

  it('rewrites the id of operations still queued and the open URL', async () => {
    connectivity.browserOnline.set(false);
    const rec = await outbox.create('societe', { nom: 'A' });
    await outbox.update('societe', rec.id, { town: 'Lyon' });
    (TestBed.inject(Router) as any).url = `/societe/${encodeURIComponent(rec.id as string)}`;

    await sync.replaceLocalId(rec.id as string, 7, 'societe', { ref: 'A', code_client: 'CU1' });

    const update = (await db.outbox.toArray()).find((o) => o.action === 'object.update')!;
    expect(update.params['id']).toBe(7);
    expect(navigateByUrl).toHaveBeenCalledWith('/societe/7', { replaceUrl: true });
    expect((await db.objects.get(['societe', 7]))!.dirty).toBe(1); // update still pending
  });

  it('flags a rejected operation, accepts the corrected one (CA-25)', async () => {
    connectivity.browserOnline.set(false);
    const rec = await outbox.create('societe', { nom: '' });
    answer = (operations) => ({
      results: operations.map((o) => ({
        opId: o.opId,
        status: 'rejected' as const,
        data: null,
        errors: [{ code: 'VALIDATION_FAILED', message: 'Name required', field: 'nom' }],
      })),
      idmap: [],
    });
    connectivity.browserOnline.set(true);
    await outbox.flush();
    const [op] = await db.outbox.toArray();
    expect(op.status).toBe('error');
    expect(op.lastError?.field).toBe('nom');

    answer = (operations) => ({
      results: operations.map((o) => ({
        opId: o.opId,
        status: 'done' as const,
        data: { id: 9, ref: 'Fixed', code_client: 'CU9', tms: 't', localId: rec.id },
      })),
      idmap: [{ localId: rec.id as string, id: 9 }],
    });
    await outbox.fix(op.opId, { nom: 'Fixed' });
    await vi.waitFor(async () => expect(await db.outbox.count()).toBe(0));
    expect((await db.objects.get(['societe', 9]))!.data['nom']).toBe('Fixed');
  });

  it('returns operations to pending on network failure and replays the SAME opId (CA-23)', async () => {
    const { GatewayTransportError } = await import('./gateway.service');
    const gateway = TestBed.inject(GatewayService) as any;
    const original = gateway.call;
    let first = true;
    gateway.call = vi.fn(async (opts: any) => {
      if (opts.action === 'sync.push' && first) {
        first = false;
        pushed.push(opts.params.operations); // the request left, the answer was lost
        throw new GatewayTransportError('NETWORK', 'down');
      }
      return original(opts);
    });
    answer = (operations) => ({
      results: operations.map((o) => ({ opId: o.opId, status: 'done' as const, data: { id: 5, localId: o.params.localId, tms: 't' } })),
      idmap: [],
    });

    connectivity.browserOnline.set(true);
    await outbox.create('societe', { nom: 'Retry' });
    await vi.waitFor(async () => {
      const [op] = await db.outbox.toArray();
      expect(op?.status).toBe('pending');
      expect(op?.attempts).toBe(1);
    });
    const [op] = await db.outbox.toArray();
    expect(op.nextAttemptAt).toBeGreaterThan(Date.now()); // back-off

    await db.outbox.update(op.seq!, { nextAttemptAt: 0 });
    await outbox.flush();
    expect(await db.outbox.count()).toBe(0);
    expect(new Set(pushed.flat().map((o) => o.opId)).size).toBe(1); // idempotent replay
  });
});
