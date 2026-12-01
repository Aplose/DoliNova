import { Injectable, computed, signal } from '@angular/core';

/**
 * "Online" = the browser reports a network AND the last gateway call reached the server.
 * GatewayService flips `reachable` on transport failures/successes.
 */
@Injectable({ providedIn: 'root' })
export class ConnectivityService {
  readonly browserOnline = signal(typeof navigator === 'undefined' ? true : navigator.onLine);
  readonly reachable = signal(true);
  readonly online = computed(() => this.browserOnline() && this.reachable());

  /** Callbacks fired when the network comes back (browser `online` event). */
  private readonly listeners: (() => void)[] = [];

  constructor() {
    window.addEventListener('online', () => {
      this.browserOnline.set(true);
      this.reachable.set(true);
      this.listeners.forEach((l) => l());
    });
    window.addEventListener('offline', () => this.browserOnline.set(false));
  }

  onBackOnline(cb: () => void): void {
    this.listeners.push(cb);
  }
}
