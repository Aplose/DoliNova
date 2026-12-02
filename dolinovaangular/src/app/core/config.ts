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
