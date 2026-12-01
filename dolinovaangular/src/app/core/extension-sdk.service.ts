import { Injectable, inject, signal } from '@angular/core';
import { Router } from '@angular/router';
import { GatewayService } from './gateway.service';
import { MetaService } from './meta.service';
import { Catalog, CatalogExtension, CatalogWebComponent } from './models';

/** Host-side DoliNova SDK exposed as window.DoliNova for level-3 Web Components. */
@Injectable({ providedIn: 'root' })
export class ExtensionSdkService {
  private readonly gateway = inject(GatewayService);
  private readonly meta = inject(MetaService);
  private readonly router = inject(Router);

  private readonly loadedScripts = new Set<string>();
  readonly theme = signal<string>(
    (typeof document !== 'undefined' && document.documentElement.getAttribute('data-theme')) || 'nova',
  );

  /** Publish SDK on window and preload declared Web Components from the catalog. */
  installFromCatalog(catalog: Catalog | null): void {
    this.publishSdk();
    const wcs = catalog?.webComponents ?? [];
    for (const wc of wcs) {
      void this.ensureScript(wc);
    }
  }

  publishSdk(): void {
    const gw = this.gateway;
    const router = this.router;
    const themeSig = this.theme;
    const who = gw.whoamiData() ?? null;
    const rightKeys = who?.rights ? Object.keys(who.rights) : [];

    const sdk = {
      version: '1.0.0',
      session: {
        mode: gw.mode(),
        userId: who?.user?.id ?? null,
        userLabel: who?.user?.login ?? null,
        entity: who?.entity?.id ?? null,
        language: who?.user?.lang ?? null,
        rights: rightKeys,
      },
      data: {
        call: <T = unknown>(req: {
          action: string;
          element?: string;
          params?: Record<string, unknown>;
          opId?: string;
        }) => gw.call<T>(req),
        list: (element: string, params?: Record<string, unknown>) =>
          gw.call({ action: 'object.list', element, params }),
        read: (element: string, id: number | string) =>
          gw.call({ action: 'object.read', element, params: { id } }),
      },
      ui: {
        notify: (message: string, level: 'info' | 'success' | 'warn' | 'error' = 'info') => {
          console.info(`[DoliNova:${level}]`, message);
        },
        navigate: (route: string) => {
          void router.navigateByUrl(route.startsWith('/') ? route : `/${route}`);
        },
        confirm: async (message: string) => window.confirm(message),
      },
      theme: {
        current: () => themeSig(),
        onChange: (cb: (t: string) => void) => {
          const obs = new MutationObserver(() => {
            const t = document.documentElement.getAttribute('data-theme') || 'nova';
            themeSig.set(t);
            cb(t);
          });
          obs.observe(document.documentElement, { attributes: true, attributeFilter: ['data-theme'] });
          return () => obs.disconnect();
        },
      },
      i18n: {
        language: () => who?.user?.lang || 'fr_FR',
        t: (key: string) => key,
      },
    };
    (window as unknown as { DoliNova: typeof sdk }).DoliNova = sdk;
  }

  extensions(): CatalogExtension[] {
    return this.meta.catalog()?.extensions ?? [];
  }

  webComponents(): CatalogWebComponent[] {
    return this.meta.catalog()?.webComponents ?? [];
  }

  private async ensureScript(wc: CatalogWebComponent): Promise<void> {
    if (!wc.script || this.loadedScripts.has(wc.script)) {
      return;
    }
    this.loadedScripts.add(wc.script);
    await new Promise<void>((resolve, reject) => {
      const s = document.createElement('script');
      s.type = 'module';
      s.src = wc.script;
      s.onload = () => resolve();
      s.onerror = () => reject(new Error(`Failed to load extension script ${wc.script}`));
      document.head.appendChild(s);
    }).catch((e) => console.warn('[DoliNova] extension script', e));
  }
}
