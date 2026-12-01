import { ChangeDetectionStrategy, Component, inject } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { AppDb } from '../core/db';
import { OutboxService } from '../core/outbox.service';
import { APP_DB } from '../core/tokens';
import { TranslatePipe } from '../i18n/i18n.service';

/** DEVICE_REVOKED: offer the export of pending operations, then wipe local data (CA-34). */
@Component({
  selector: 'dn-revoked',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [MatButtonModule, MatIconModule, TranslatePipe],
  template: `
    <div class="overlay" role="alertdialog" aria-modal="true">
      <div class="panel">
        <mat-icon class="big">phonelink_erase</mat-icon>
        <h2>{{ 'revoked.title' | t }}</h2>
        <p>{{ 'revoked.text' | t }}</p>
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
  private readonly db: AppDb = inject(APP_DB);
  private readonly outbox = inject(OutboxService);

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
    await this.db.wipe();
    if ('caches' in window) {
      for (const k of await caches.keys()) {
        if (k.startsWith('dolinova-')) {
          await caches.delete(k);
        }
      }
    }
    // Back to the pairing screen with a clean state.
    location.hash = '#/pair';
    location.reload();
  }
}
