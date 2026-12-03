/**
 * Runtime configuration, optionally injected by the PHP loader (index.php / public/app.php)
 * as `window.__DOLINOVA__ = {...}`. Everything here is NON-sensitive: never put secrets in it.
 *
 * When absent (e.g. `ng serve`), values are derived from `document.baseURI`, assuming the app is
 * served from `<module>/app/browser/`.
 */
export interface DoliNovaRuntimeConfig {
  /** Forces the access mode. Session loader => 'session', public/app.php => 'device'. */
  mode?: 'session' | 'device';
  /** Absolute-path URL of the module root, e.g. `/custom/dolinova/` (trailing slash). */
  moduleUrl?: string;
  /** Overrides the session gateway URL. */
  sessionGatewayUrl?: string;
  /** Overrides the device gateway URL. */
  deviceGatewayUrl?: string;
  /** Dolibarr login page used when the session has expired. */
  loginUrl?: string;
  /** Dolibarr logout page (session mode only). */
  logoutUrl?: string;
  /** Service worker script URL (public/sw.php in device mode); `false` disables registration. */
  swUrl?: string | false;
  /** Local database scope (e.g. `u3e1` = user 3, entity 1) so users never share a replica. */
  scope?: string;
  /**
   * Entity id fixed at page load by the PHP loader (`$conf->entity`).
   * Must be used for gateway envelopes / outbox — never replace with a later whoami value (N2).
   */
  entity?: number;
  /** White-label / theme defaults from entity constants (non-secret). */
  brand?: {
    title?: string;
    primaryColor?: string;
    themeDefault?: string;
  };
}

declare global {
  interface Window {
    __DOLINOVA__?: DoliNovaRuntimeConfig;
  }
}

export function runtimeConfig(): DoliNovaRuntimeConfig {
  const injected = (typeof window !== 'undefined' && window.__DOLINOVA__) || {};
  if (injected.mode) {
    return injected;
  }
  // Without injected config the entry page tells the mode: `public/app.php` = device (no Dolibarr login).
  const device = typeof location !== 'undefined' && /\/public\/[^/]*\.php$/.test(location.pathname);
  return device ? { ...injected, mode: 'device' } : injected;
}

/**
 * Entity id fixed at page load (PHP `window.__DOLINOVA__.entity`).
 * Falls back to parsing `scope` (`u3e4` → 4) so writes never omit `entity` (ENTITY_MISMATCH).
 */
export function bootEntityId(): number | undefined {
  const cfg = runtimeConfig();
  if (typeof cfg.entity === 'number' && cfg.entity > 0) {
    return cfg.entity;
  }
  const n = Number(cfg.entity);
  if (Number.isFinite(n) && n > 0) {
    return n;
  }
  const m = /(?:^|[^0-9])e(\d+)$/.exec(cfg.scope || '');
  if (m) {
    const fromScope = Number(m[1]);
    if (fromScope > 0) {
      return fromScope;
    }
  }
  return undefined;
}

export function moduleUrl(): string {
  const cfg = runtimeConfig();
  if (cfg.moduleUrl) {
    return new URL(cfg.moduleUrl, document.baseURI).toString();
  }
  // <module>/app/browser/ -> <module>/
  return new URL('../../', document.baseURI).toString();
}

export function gatewayUrl(mode: 'session' | 'device'): string {
  const cfg = runtimeConfig();
  if (mode === 'session') {
    return cfg.sessionGatewayUrl ?? new URL('ajax/gateway.php', moduleUrl()).toString();
  }
  return cfg.deviceGatewayUrl ?? new URL('public/gateway.php', moduleUrl()).toString();
}

/** Session PHP loader URL (always index.php — never /app/browser/). */
export function sessionShellUrl(hash = '#/home'): string {
  const h = hash.startsWith('#') ? hash : `#${hash}`;
  return new URL('index.php', moduleUrl()).pathname + h;
}

/**
 * Full reload of the session shell so PHP reinjects entity/scope.
 * `location.replace(index.php#/…)` alone does NOT reload when already on index.php
 * (hash-only change) — entity.switch would appear to do nothing.
 */
export function reloadSessionShell(hash = '#/home'): void {
  const next = sessionShellUrl(hash);
  const path = next.split('#')[0] || next;
  const h = next.includes('#') ? `#${next.split('#').slice(1).join('#')}` : '#/home';
  if (location.pathname !== path) {
    location.replace(next);
    return;
  }
  if (location.hash !== h) {
    location.hash = h;
  }
  location.reload();
}

/** Angular build directory (`…/app/browser/`), for static assets under `<base href=index.php>`. */
export function appBrowserUrl(): string {
  return new URL('app/browser/', moduleUrl()).toString();
}

/** Root-relative URL of a file shipped in `app/browser/` (icons, media…). */
export function appAssetUrl(path: string): string {
  return new URL(path.replace(/^\.\//, ''), appBrowserUrl()).pathname;
}
