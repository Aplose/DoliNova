import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { AdminAjaxService } from '../../core/admin-ajax.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

interface CheckItem {
  id: string;
  label: string;
  ok: boolean;
  severity: string;
  message: string;
}

interface CheckResult {
  success?: boolean;
  ok?: boolean;
  version?: string;
  checks?: CheckItem[];
  message?: string;
}

@Component({
  selector: 'dn-param-check-module',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [MatCardModule, MatButtonModule, MatIconModule, MatSnackBarModule, TranslatePipe],
  template: `
    <div class="actions">
      <button mat-stroked-button type="button" [disabled]="busy()" (click)="runCheck()">
        <mat-icon>play_arrow</mat-icon>
        {{ 'param.check.run' | t }}
      </button>
      <button mat-flat-button color="primary" type="button" [disabled]="busy() || !result()" (click)="reload()">
        <mat-icon>refresh</mat-icon>
        {{ 'param.check.reload' | t }}
      </button>
      @if (result()?.version) {
        <span class="version">{{ 'param.check.version' | t }}: {{ result()!.version }}</span>
      }
    </div>
    <p class="hint">{{ 'param.check.reloadHint' | t }}</p>

    @if (result(); as r) {
      <mat-card class="card" [class.ok]="r.ok" [class.err]="!r.ok">
        <mat-card-content>
          <strong>{{ r.ok ? ('param.check.overallOk' | t) : ('param.check.overallKo' | t) }}</strong>
        </mat-card-content>
      </mat-card>
      @for (c of r.checks ?? []; track c.id) {
        <mat-card class="card">
          <mat-card-header>
            <mat-icon mat-card-avatar>{{ c.ok ? 'check_circle' : c.severity === 'warn' ? 'warning' : 'error' }}</mat-icon>
            <mat-card-title>{{ c.label }}</mat-card-title>
            <mat-card-subtitle>{{ c.message }}</mat-card-subtitle>
          </mat-card-header>
        </mat-card>
      }
    }
  `,
  styles: `
    .actions {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      align-items: center;
      margin-bottom: 8px;
    }
    .version {
      color: var(--mat-sys-on-surface-variant);
      font-size: 0.9rem;
    }
    .hint {
      color: var(--mat-sys-on-surface-variant);
      font-size: 0.9rem;
    }
    .card {
      margin-top: 12px;
    }
    .card.ok {
      border-left: 4px solid #2e7d32;
    }
    .card.err {
      border-left: 4px solid #c62828;
    }
  `,
})
export class ParamCheckModuleComponent implements OnInit {
  private readonly ajax = inject(AdminAjaxService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly busy = signal(false);
  readonly result = signal<CheckResult | null>(null);

  ngOnInit(): void {
    void this.runCheck();
  }

  async runCheck(): Promise<void> {
    this.busy.set(true);
    try {
      const res = await this.ajax.get<CheckResult>('check-module', 'check-module');
      this.result.set(res);
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
    } finally {
      this.busy.set(false);
    }
  }

  async reload(): Promise<void> {
    if (!confirm(this.i18n.t('param.check.reloadConfirm'))) {
      return;
    }
    this.busy.set(true);
    try {
      const res = await this.ajax.post<CheckResult>('check-module', 'reload-module', { confirm: 'RELOAD_DOLINOVA' });
      this.snack.open(res?.message || this.i18n.t('param.check.reloaded'), undefined, { duration: 3000 });
      await this.runCheck();
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
      this.busy.set(false);
    }
  }
}
