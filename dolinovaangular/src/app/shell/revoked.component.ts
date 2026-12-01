import { ChangeDetectionStrategy, Component, inject, input } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { AppDb } from '../core/db';
import { GatewayService } from '../core/gateway.service';
import { OutboxService } from '../core/outbox.service';
import { APP_DB } from '../core/tokens';
import { TranslatePipe } from '../i18n/i18n.service';

/** DEVICE_REVOKED / remote wipe: export pending ops, then erase local data (CA-34 / Lot 3). */
@Component({
  selector: 'dn-revoked',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [MatButtonModule, MatIconModule, TranslatePipe],
  template: `
    <div class="overlay" role="alertdialog" aria-modal="true">
      <div class="panel">
        <mat-icon class="big">phonelink_erase</mat-icon>
        <h2>{{ (keepPairing() ? 'wipe.title' : 'revoked.title') | t }}</h2>
        <p>{{ (keepPairing() ? 'wipe.text' : 'revoked.text') | t }}</p>
        <div class="actions">
          <button mat-stroked-button type="button" (click)="export()">
            <mat-icon>download</mat-icon> {{ 'revoked.export' | t }}
          </button>
          <button mat-flat-button type="button" (click)="wipe()">
            <mat-icon>delete_forever</mat-icon> {{ 'revoked.wipe' | t }}
          </button>
        </div>
      </div>
    </div>
  `,
  styles: `
    .overlay {
      position: fixed;
      inset: 0;
      z-index: 1000;
      display: grid;
      place-items: center;
      background: color-mix(in srgb, var(--mat-sys-scrim) 60%, transparent);
    }
    .panel {
      background: var(--mat-sys-surface);
      border-radius: 28px;
      padding: 24px;
      max-width: 420px;
      margin: 16px;
      text-align: center;
    }
    .big {
      font-size: 48px;
      width: 48px;
      height: 48px;
      color: var(--mat-sys-error);
    }
    .actions {
      display: flex;
      flex-direction: column;
      gap: 8px;
      margin-top: 16px;
    }
  `,
})
export class RevokedComponent {
  readonly keepPairing = input(false);

  private readonly db: AppDb = inject(APP_DB);
  private readonly outbox = inject(OutboxService);
  private readonly gateway = inject(GatewayService);

  async export(): Promise<void> {
    const json = await this.outbox.exportJson();
    const url = URL.createObjectURL(new Blob([json], { type: 'application/json' }));
    const a = document.createElement('a');
    a.href = url;
    a.download = `dolinova-outbox-${new Date().toISOString().slice(0, 10)}.json`;
    a.click();
    URL.revokeObjectURL(url);
  }

  async wipe(): Promise<void> {
    if (this.keepPairing()) {
      try {
        await this.gateway.call({ action: 'device.wipeAck' });
      } catch {
        /* still wipe locally */
      }
    }
    await this.db.wipe(this.keepPairing());
    if ('caches' in window) {
      for (const k of await caches.keys()) {
        if (k.startsWith('dolinova-')) {
          await caches.delete(k);
        }
      }
    }
    this.gateway.remoteWipe.set(false);
    this.gateway.deviceRevoked.set(false);
    if (this.keepPairing()) {
      location.hash = '#/';
    } else {
      location.hash = '#/pair';
    }
    location.reload();
  }
}
