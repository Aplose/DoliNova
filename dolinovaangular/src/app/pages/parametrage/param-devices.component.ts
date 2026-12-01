import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { GatewayService } from '../../core/gateway.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

@Component({
  selector: 'dn-param-devices',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [MatButtonModule, MatIconModule, MatProgressBarModule, MatSnackBarModule, TranslatePipe],
  template: `
    <h2>{{ 'param.devices' | t }}</h2>
    <p class="dn-hint">{{ 'param.devices.hint' | t }}</p>
    <button mat-flat-button color="primary" type="button" [disabled]="busy()" (click)="invite()">
      <mat-icon>qr_code_2</mat-icon>
      {{ 'param.devices.invite' | t }}
    </button>
    @if (created()) {
      <div class="dn-once">
        <p><strong>{{ 'param.devices.codeOnce' | t }}</strong></p>
        <code>{{ created()!.code }}</code>
        <p><a [href]="created()!.url" target="_blank" rel="noopener">{{ created()!.url }}</a></p>
      </div>
    }
    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }
    <h3>{{ 'param.devices.list' | t }}</h3>
    <div class="dn-list">
      @for (d of devices(); track d.rowid) {
        <div class="dn-row">
          <div>
            <strong>{{ d.label || d.device_uid }}</strong>
            <div class="meta">{{ d.user_login }} · {{ d.platform || '—' }} · {{ d.status }}</div>
          </div>
          @if (d.status === 'active') {
            <div class="dn-actions">
              <button mat-stroked-button type="button" (click)="wipeDevice(d.rowid)">
                {{ 'param.devices.wipe' | t }}
              </button>
              <button mat-stroked-button color="warn" type="button" (click)="revokeDevice(d.rowid)">
                {{ 'param.devices.revoke' | t }}
              </button>
            </div>
          }
        </div>
      }
    </div>
    <h3>{{ 'param.devices.invites' | t }}</h3>
    <div class="dn-list">
      @for (i of invites(); track i.rowid) {
        <div class="dn-row">
          <div>
            <strong>{{ i.user_login }}</strong>
            <div class="meta">{{ i.status }} · {{ i.date_expire_iso }}</div>
          </div>
          @if (i.status === 'active') {
            <button mat-stroked-button color="warn" type="button" (click)="revokeInvite(i.rowid)">
              {{ 'param.devices.revoke' | t }}
            </button>
          }
        </div>
      }
    </div>
  `,
  styles: `
    .dn-hint {
      color: var(--mat-sys-on-surface-variant);
    }
    .dn-once {
      margin: 12px 0;
      padding: 12px;
      border-radius: 12px;
      background: color-mix(in srgb, var(--mat-sys-tertiary) 14%, transparent);
      code {
        font-size: 1.4rem;
        letter-spacing: 0.2em;
      }
    }
    .dn-list {
      display: flex;
      flex-direction: column;
      gap: 8px;
      margin-bottom: 16px;
    }
    .dn-row {
      display: flex;
      justify-content: space-between;
      gap: 12px;
      align-items: center;
      padding: 10px 12px;
      border: 1px solid color-mix(in srgb, var(--mat-sys-outline) 35%, transparent);
      border-radius: 12px;
    }
    .meta {
      font: var(--mat-sys-body-small);
      color: var(--mat-sys-on-surface-variant);
    }
    .dn-actions {
      display: flex;
      gap: 8px;
      flex-wrap: wrap;
      justify-content: flex-end;
    }
  `,
})
export class ParamDevicesComponent {
  private readonly gateway = inject(GatewayService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly devices = signal<any[]>([]);
  readonly invites = signal<any[]>([]);
  readonly created = signal<{ code: string; url: string } | null>(null);

  constructor() {
    void this.reload();
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    try {
      const env = await this.gateway.call<{ devices: any[]; invites: any[] }>({ action: 'device.adminList' });
      if (env.ok && env.data) {
        this.devices.set(env.data.devices ?? []);
        this.invites.set(env.data.invites ?? []);
      } else {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
      }
    } finally {
      this.loading.set(false);
    }
  }

  async invite(): Promise<void> {
    this.busy.set(true);
    try {
      const env = await this.gateway.call<{ code: string; url: string }>({ action: 'device.adminCreateInvite' });
      if (!env.ok || !env.data) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4500 });
        return;
      }
      this.created.set({ code: env.data.code, url: env.data.url });
      await this.reload();
    } finally {
      this.busy.set(false);
    }
  }

  async wipeDevice(id: number): Promise<void> {
    const env = await this.gateway.call({ action: 'device.adminWipeDevice', params: { id } });
    if (!env.ok) {
      this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
      return;
    }
    this.snack.open(this.i18n.t('param.devices.wipeQueued'), undefined, { duration: 2500 });
    await this.reload();
  }

  async revokeDevice(id: number): Promise<void> {
    const env = await this.gateway.call({ action: 'device.adminRevokeDevice', params: { id } });
    if (!env.ok) {
      this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
      return;
    }
    await this.reload();
  }

  async revokeInvite(id: number): Promise<void> {
    const env = await this.gateway.call({ action: 'device.adminRevokeInvite', params: { id } });
    if (!env.ok) {
      this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
      return;
    }
    await this.reload();
  }
}
