import { Injectable, computed, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { APP_VERSION, CONTRACT_VERSION } from '../version';
import { AppDb } from './db';
import { ConnectivityService } from './connectivity.service';
import { DeviceService } from './device.service';
import { I18nService } from '../i18n/i18n.service';
import { bootEntityId, gatewayUrl, reloadSessionShell, runtimeConfig } from './config';
import { APP_DB } from './tokens';
import { AccessMode, Envelope, GatewayErrorItem, WhoAmI } from './models';
import { uuidv7 } from './util';

/** Thrown when the server could not be reached or answered with an infrastructure error. */
export class GatewayTransportError extends Error {
  constructor(
    readonly code: 'NETWORK' | 'HTTP',
    message: string,
    readonly status = 0,
  ) {
    super(message);
  }
}

export interface CallOptions {
  action: string;
  element?: string;
  params?: Record<string, unknown>;
  /** Idempotency key; auto-generated for write actions when omitted. */
  opId?: string;
  /** Force a transport mode (pairing always uses the device gateway). */
  mode?: AccessMode;
}

const WRITE_ACTIONS = new Set([
  'object.create',
  'object.update',
  'object.delete',
  'line.add',
  'line.update',
  'line.delete',
  'workflow.validate',
  'workflow.convert',
  'workflow.builddoc',
  'workflow.sendmail',
  'workflow.addPayment',
  'session.logout',
  'entity.create',
  'entity.update',
  'entity.switch',
  'dashboard.saveConfig',
  'user.create',
  'user.update',
  'user.setStatus',
  'user.delete',
  'user.setPassword',
  'user.setGroups',
  'group.create',
  'group.update',
  'group.delete',
  'group.setMembers',
  'perms.userSet',
  'perms.groupSet',
  'perms.setAdvanced',
  'module.setEnabled',
  'module.setConfig',
  'extrafield.create',
  'extrafield.update',
  'extrafield.delete',
  'sync.profileSet',
  'file.upload',
  'file.delete',
  'timespent.add',
  'device.adminCreateInvite',
  'device.adminRevokeDevice',
  'device.adminWipeDevice',
  'device.adminRevokeInvite',
  'device.wipeAck',
]);

/**
 * Single entry point to the module gateway (contract v1): envelope, session cookie + CSRF
 * (session mode) or `X-DoliNova-Token` (device mode), and handling of the contract error codes.
 */
@Injectable({ providedIn: 'root' })
export class GatewayService {
  private readonly db: AppDb = inject(APP_DB);
  private readonly device = inject(DeviceService);
  private readonly connectivity = inject(ConnectivityService);
  private readonly i18n = inject(I18nService);
  private readonly router = inject(Router);

  /** Effective access mode. */
  readonly mode = computed<AccessMode>(
    () => runtimeConfig().mode ?? (this.device.token() ? 'device' : 'session'),
  );

  readonly whoamiData = signal<WhoAmI | null>(null);
  readonly csrfToken = signal<string | null>(null);

  // Contract error-code driven UI states
  readonly sessionExpired = signal(false);
  readonly clientOutdated = signal(false);
  readonly deviceRevoked = signal(false);
  /** Remote wipe requested while pairing stays valid (device.ping wipe=true). */
  readonly remoteWipe = signal(false);

  /** True when pushes must not be attempted (nothing useful can happen until the user acts). */
  readonly blocked = computed(
    () => this.clientOutdated() || this.deviceRevoked() || this.remoteWipe() || this.sessionExpired(),
  );

  /** Performs a gateway call. Resolves with the envelope (ok or business error); rejects with GatewayTransportError. */
  async call<T = unknown>(opts: CallOptions): Promise<Envelope<T>> {
    const mode = opts.mode ?? this.mode();
    const body = this.buildBody(opts, mode);
    let env = await this.post<T>(mode, body, opts.action);

    if (!env.ok && env.errors.some((e) => e.code === 'CSRF_INVALID') && mode === 'session') {
      await this.whoami(); // refreshes the CSRF token
      body['token'] = this.csrfToken() ?? undefined;
      env = await this.post<T>(mode, body, opts.action); // replay once
    }
    this.applyContractCodes(env, opts.action);
    return env;
  }

  /** `session.whoami`; on network failure falls back to the cached copy. */
  async whoami(): Promise<WhoAmI | null> {
    try {
      const env = await this.call<WhoAmI>({ action: 'session.whoami' });
      if (env.ok && env.data) {
        const bootEntity = bootEntityId();
        const serverEntity = env.data.entity?.id;
        // Session entity changed in another tab — reload so Dexie scope + boot entity match (N2).
        if (bootEntity && serverEntity && serverEntity !== bootEntity) {
          this.reloadForEntityOnce();
          return null;
        }
        this.whoamiData.set(env.data);
        this.csrfToken.set(env.data.csrfToken ?? null);
        this.i18n.setFromDolibarr(env.data.user?.lang);
        await this.db.setMeta('whoami', { ...env.data, csrfToken: null });
        return env.data;
      }
    } catch (e) {
      if (!(e instanceof GatewayTransportError)) {
        throw e;
      }
    }
    if (!this.whoamiData()) {
      const cached = await this.db.getMeta<WhoAmI>('whoami');
      if (cached) {
        this.whoamiData.set(cached);
        this.i18n.setFromDolibarr(cached.user?.lang);
      }
    }
    return this.whoamiData();
  }

  /** Redirects to the Dolibarr login page (session mode), keeping the current URL as return target. */
  goToLogin(): void {
    const url = runtimeConfig().loginUrl ?? new URL('../../', document.baseURI).toString();
    window.location.href = url;
  }

  /** Clears the "session expired" flag (after the user signed in again). */
  clearSessionExpired(): void {
    this.sessionExpired.set(false);
  }

  // ---------------------------------------------------------------------------------------------

  private buildBody(opts: CallOptions, mode: AccessMode): Record<string, any> {
    const isWrite = WRITE_ACTIONS.has(opts.action);
    const body: Record<string, any> = {
      v: CONTRACT_VERSION,
      action: opts.action,
    };
    if (opts.element) {
      body['element'] = opts.element;
    }
    if (opts.params) {
      body['params'] = opts.params;
    }
    // Entity fixed at page load (PHP loader) — never whoami (N2).
    // Always stamp writes / sync.push; omitting entity → ENTITY_MISMATCH on the server.
    const entityId = bootEntityId();
    if (entityId !== undefined) {
      body['entity'] = entityId;
    } else if (isWrite || opts.action === 'sync.push') {
      // Better a client-side halt than a permanent outbox poison with ENTITY_MISMATCH.
      console.error('[DoliNova] missing boot entity for', opts.action);
    }
    if (isWrite) {
      body['opId'] = opts.opId ?? uuidv7();
    } else if (opts.opId) {
      body['opId'] = opts.opId;
    }
    // CSRF token for session-mode writes (sync.push contains writes as well).
    if (mode === 'session' && (isWrite || opts.action === 'sync.push') && this.csrfToken()) {
      body['token'] = this.csrfToken();
    }
    return body;
  }

  private async post<T>(mode: AccessMode, body: Record<string, any>, action: string): Promise<Envelope<T>> {
    const headers: Record<string, string> = { 'Content-Type': 'application/json; charset=utf-8' };
    if (mode === 'device') {
      headers['X-DoliNova'] = '1';
      const token = this.device.token();
      if (token) {
        headers['X-DoliNova-Token'] = token;
      }
    }

    let res: Response;
    try {
      res = await fetch(gatewayUrl(mode), {
        method: 'POST',
        headers,
        body: JSON.stringify(body),
        credentials: mode === 'session' ? 'include' : 'omit',
        cache: 'no-store',
        signal: AbortSignal.timeout(45_000),
      });
    } catch {
      this.connectivity.reachable.set(false);
      throw new GatewayTransportError('NETWORK', 'network error');
    }

    // Business answers are always HTTP 200; 401/403/5xx are infrastructure errors.
    if (res.status === 401 && mode === 'session') {
      this.connectivity.reachable.set(true);
      return this.synthetic<T>('SESSION_EXPIRED', 'Session expired');
    }
    if (!res.ok) {
      if (res.status >= 500) {
        this.connectivity.reachable.set(false);
      }
      throw new GatewayTransportError('HTTP', `HTTP ${res.status} on ${action}`, res.status);
    }

    let json: any;
    try {
      json = await res.json();
    } catch {
      // A login page / proxy HTML instead of JSON: in session mode that means the session is gone.
      this.connectivity.reachable.set(true);
      if (mode === 'session') {
        return this.synthetic<T>('SESSION_EXPIRED', 'Session expired');
      }
      throw new GatewayTransportError('HTTP', 'invalid JSON response', res.status);
    }
    this.connectivity.reachable.set(true);
    return this.normalize<T>(json);
  }

  private normalize<T>(json: any): Envelope<T> {
    const warnings = Array.isArray(json?.warnings)
      ? json.warnings.map((w: unknown) => (typeof w === 'string' ? w : JSON.stringify(w)))
      : [];
    return {
      ok: !!json?.ok,
      data: (json?.data ?? null) as T | null,
      errors: Array.isArray(json?.errors) ? (json.errors as GatewayErrorItem[]) : [],
      warnings,
      meta: json?.meta,
    };
  }

  private synthetic<T>(code: string, message: string): Envelope<T> {
    return { ok: false, data: null, errors: [{ code, message }], warnings: [] };
  }

  /** Reactions mandated by the contract §3 that are global to the app. */
  private applyContractCodes(env: Envelope<unknown>, action: string): void {
    if (env.ok) {
      this.sessionExpired.set(false);
      return;
    }
    const codes = new Set(env.errors.map((e) => e.code));
    if (codes.has('ENTITY_MISMATCH')) {
      // One reload max — unbounded reload+flush was an infinite sync loop.
      this.reloadForEntityOnce();
      return;
    }
    if (codes.has('SESSION_EXPIRED')) {
      this.sessionExpired.set(true);
    }
    if (codes.has('CLIENT_OUTDATED')) {
      this.clientOutdated.set(true);
    }
    if (codes.has('DEVICE_REVOKED')) {
      this.deviceRevoked.set(true);
    }
    if (codes.has('DEVICE_UNKNOWN') && action !== 'device.pair') {
      // Unknown token: back to pairing, outbox is kept.
      void this.device.forgetPairing().then(() => this.router.navigateByUrl('/pair'));
    }
  }

  get appVersion(): string {
    return APP_VERSION;
  }

  /** Reload at most once per 15s when session entity diverges from the page boot entity. */
  private reloadForEntityOnce(): void {
    try {
      const key = 'dn.entityReloadAt';
      const last = Number(sessionStorage.getItem(key) || '0');
      if (Number.isFinite(last) && Date.now() - last < 15_000) {
        return;
      }
      sessionStorage.setItem(key, String(Date.now()));
    } catch {
      /* private mode / blocked storage — still attempt a single reload */
    }
    reloadSessionShell(location.hash || '#/home');
  }
}
