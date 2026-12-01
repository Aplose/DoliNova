import { Injectable, signal } from '@angular/core';
import { runtimeConfig } from './config';

interface BeforeInstallPromptEvent extends Event {
  prompt(): Promise<void>;
  userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

/** Service worker registration (network-first worker) and install prompt handling. */
@Injectable({ providedIn: 'root' })
export class PwaService {
  readonly standalone = signal(this.isStandalone());
  readonly canInstall = signal(false);
  readonly iosHint = signal(false);
  private deferred: BeforeInstallPromptEvent | null = null;

  constructor() {
    window.addEventListener('beforeinstallprompt', (e) => {
      e.preventDefault();
      this.deferred = e as BeforeInstallPromptEvent;
      this.canInstall.set(!this.standalone());
    });
    window.addEventListener('appinstalled', () => {
      this.canInstall.set(false);
      this.standalone.set(true);
    });
    const ios = /iphone|ipad|ipod/i.test(navigator.userAgent);
    this.iosHint.set(ios && !this.standalone());
  }

  async install(): Promise<void> {
    if (!this.deferred) {
      return;
    }
    await this.deferred.prompt();
    await this.deferred.userChoice;
    this.deferred = null;
    this.canInstall.set(false);
  }

  /**
   * Registers the service worker. In device mode PHP serves `public/sw.php` (wrapper around
   * `sw-dolinova.js`, scope = module); in session mode the static script next to index.html is used.
   */
  async register(): Promise<void> {
    const cfg = runtimeConfig();
    if (cfg.swUrl === false || !('serviceWorker' in navigator)) {
      return;
    }
    // `public/app.php` (device mode) registers its own PHP-served worker (`public/sw.php`).
    if (cfg.swUrl === undefined && /\/public\/[^/]*\.php$/.test(location.pathname)) {
      await this.warmCache();
      return;
    }
    const url = cfg.swUrl ?? new URL('sw-dolinova.js', document.baseURI).toString();
    try {
      await navigator.serviceWorker.register(url, { updateViaCache: 'none' });
      await this.warmCache();
    } catch (e) {
      console.warn('[DoliNova] service worker registration failed', e);
    }
  }

  /** Asks the worker to store what this page already loaded (the first visit is not intercepted). */
  private async warmCache(): Promise<void> {
    try {
      const reg = await navigator.serviceWorker.ready;
      const urls = [
        location.href.split('#')[0],
        ...performance.getEntriesByType('resource').map((r) => r.name),
      ].filter((u) => u.startsWith(location.origin) && !u.includes('gateway.php'));
      reg.active?.postMessage({ type: 'CACHE_URLS', urls });
    } catch {
      /* no worker available */
    }
  }

  /** Forces the latest version: drops caches and registrations, then reloads. */
  async updateAndReload(): Promise<void> {
    if ('serviceWorker' in navigator) {
      for (const reg of await navigator.serviceWorker.getRegistrations()) {
        await reg.unregister();
      }
    }
    if ('caches' in window) {
      for (const k of await caches.keys()) {
        if (k.startsWith('dolinova-')) {
          await caches.delete(k);
        }
      }
    }
    location.reload();
  }

  private isStandalone(): boolean {
    return (
      window.matchMedia('(display-mode: standalone)').matches ||
      (navigator as unknown as { standalone?: boolean }).standalone === true
    );
  }
}
