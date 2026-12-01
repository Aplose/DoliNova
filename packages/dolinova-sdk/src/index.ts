/**
 * @aplose/dolinova-sdk — stable contract for DoliNova level-3 Web Components.
 * GPL-3.0-or-later
 */

export const SDK_VERSION = '1.0.0';

export type DoliNovaTheme = 'nova' | 'nuit' | 'contraste' | string;

export interface DoliNovaSession {
  mode: 'session' | 'device';
  userId: number | null;
  userLabel: string | null;
  entity: number | null;
  language: string | null;
  rights: string[];
}

export interface DoliNovaEnvelope<T = unknown> {
  ok: boolean;
  data: T | null;
  errors?: Array<{ code: string; message: string; field?: string }>;
  warnings?: unknown[];
  meta?: Record<string, unknown>;
}

export interface DoliNovaDataApi {
  call<T = unknown>(req: {
    action: string;
    element?: string;
    params?: Record<string, unknown>;
    opId?: string;
  }): Promise<DoliNovaEnvelope<T>>;
  list(element: string, params?: Record<string, unknown>): Promise<DoliNovaEnvelope>;
  read(element: string, id: number | string): Promise<DoliNovaEnvelope>;
}

export interface DoliNovaUiApi {
  notify(message: string, level?: 'info' | 'success' | 'warn' | 'error'): void;
  navigate(route: string): void;
  confirm(message: string): Promise<boolean>;
}

export interface DoliNovaThemeApi {
  current(): DoliNovaTheme;
  onChange(cb: (theme: DoliNovaTheme) => void): () => void;
}

export interface DoliNovaI18nApi {
  language(): string;
  t(key: string, params?: Record<string, string | number>): string;
}

export interface DoliNovaSdk {
  version: string;
  session: DoliNovaSession;
  data: DoliNovaDataApi;
  ui: DoliNovaUiApi;
  theme: DoliNovaThemeApi;
  i18n: DoliNovaI18nApi;
}

declare global {
  interface Window {
    DoliNova?: DoliNovaSdk;
  }
}

/** Read the host-injected SDK (set by the DoliNova shell before loading a Web Component). */
export function getDoliNovaSdk(): DoliNovaSdk {
  const sdk = typeof window !== 'undefined' ? window.DoliNova : undefined;
  if (!sdk) {
    throw new Error('@aplose/dolinova-sdk: window.DoliNova is not available (host shell missing)');
  }
  return sdk;
}

export function createStubSdk(partial?: Partial<DoliNovaSdk>): DoliNovaSdk {
  const themeListeners = new Set<(t: DoliNovaTheme) => void>();
  let theme: DoliNovaTheme = 'nova';
  return {
    version: SDK_VERSION,
    session: {
      mode: 'session',
      userId: null,
      userLabel: null,
      entity: 1,
      language: 'fr_FR',
      rights: [],
    },
    data: {
      async call() {
        return { ok: false, data: null, errors: [{ code: 'NOT_IMPLEMENTED', message: 'stub' }] };
      },
      async list(element, params) {
        return this.call({ action: 'object.list', element, params });
      },
      async read(element, id) {
        return this.call({ action: 'object.read', element, params: { id } });
      },
    },
    ui: {
      notify(message, level = 'info') {
        console.log(`[DoliNova:${level}]`, message);
      },
      navigate(route) {
        console.log('[DoliNova:navigate]', route);
      },
      async confirm(message) {
        return typeof window !== 'undefined' ? window.confirm(message) : false;
      },
    },
    theme: {
      current: () => theme,
      onChange(cb) {
        themeListeners.add(cb);
        return () => themeListeners.delete(cb);
      },
    },
    i18n: {
      language: () => 'fr_FR',
      t: (key) => key,
    },
    ...partial,
  };
}
