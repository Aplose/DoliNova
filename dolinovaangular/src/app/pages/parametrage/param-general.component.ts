import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatChipsModule } from '@angular/material/chips';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { RouterLink } from '@angular/router';
import { AdminAjaxService } from '../../core/admin-ajax.service';
import { ThemeService } from '../../core/theme.service';
import { TranslatePipe, I18nService } from '../../i18n/i18n.service';

interface ClassicPageStat {
  path: string;
  count: number;
  last: string;
}

interface SeedStatus {
  allowed: boolean;
  present: boolean;
  total: number;
  counts: Record<string, number>;
  createdAt: string | null;
}

@Component({
  selector: 'dn-param-general',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    ReactiveFormsModule,
    MatCardModule,
    MatButtonModule,
    MatCheckboxModule,
    MatChipsModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatSnackBarModule,
    MatIconModule,
    MatProgressBarModule,
    RouterLink,
    TranslatePipe,
  ],
  template: `
    <mat-card>
      <mat-card-content>
        <form class="form" [formGroup]="form" (ngSubmit)="save()">
          <mat-checkbox formControlName="redirect_legacy">{{ 'param.general.redirectLegacy' | t }}</mat-checkbox>
          <mat-checkbox formControlName="default_ui">{{ 'param.general.defaultUi' | t }}</mat-checkbox>
          <mat-checkbox formControlName="advanced_perms">{{ 'param.general.advancedPerms' | t }}</mat-checkbox>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.appTitle' | t }}</mat-label>
            <input matInput formControlName="app_title" maxlength="64" />
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.primaryColor' | t }}</mat-label>
            <input matInput formControlName="primary_color" placeholder="#1565c0" />
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.themeDefault' | t }}</mat-label>
            <mat-select formControlName="theme_default">
              <mat-option value="nova">Nova</mat-option>
              <mat-option value="nuit">Nuit</mat-option>
              <mat-option value="contraste">Contraste</mat-option>
            </mat-select>
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.inviteDays' | t }}</mat-label>
            <input matInput type="number" min="1" formControlName="invite_validity_days" />
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.deviceInactivity' | t }}</mat-label>
            <input matInput type="number" min="1" formControlName="device_inactivity_days" />
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.pairingMax' | t }}</mat-label>
            <input matInput type="number" min="1" formControlName="pairing_max_attempts" />
          </mat-form-field>
          <button mat-flat-button color="primary" type="submit" [disabled]="busy()">{{ 'common.save' | t }}</button>
        </form>
      </mat-card-content>
    </mat-card>

    <mat-card class="seed">
      <mat-card-content>
        <h2><mat-icon>database</mat-icon> {{ 'param.seed.title' | t }}</h2>
        <p class="hint">{{ 'param.seed.hint' | t }}</p>
        @if (seed() && !seed()!.allowed) {
          <p class="empty">{{ 'param.seed.notAllowed' | t }}</p>
        }
        @if (seedBusy()) {
          <mat-progress-bar mode="indeterminate" />
        }
        @if (!seed()?.present) {
          <p class="empty">{{ 'param.seed.empty' | t }}</p>
        } @else {
          <p class="total">{{ 'param.seed.present' | t: { n: seed()!.total } }}</p>
          @if (seed()?.createdAt) {
            <p class="meta">{{ 'param.seed.createdAt' | t: { d: seed()!.createdAt! } }}</p>
          }
          <div class="chips">
            @for (row of seedCounts(); track row.element) {
              <mat-chip>{{ row.element }} · {{ row.count }}</mat-chip>
            }
          </div>
        }
        <div class="seed-actions">
          <button
            mat-flat-button
            color="primary"
            type="button"
            [disabled]="seedBusy() || !seed()?.allowed"
            (click)="runSeed()"
          >
            <mat-icon>playlist_add</mat-icon>
            {{ 'param.seed.run' | t }}
          </button>
          <button
            mat-stroked-button
            type="button"
            class="danger"
            [disabled]="seedBusy() || !seed()?.present"
            (click)="purgeSeed()"
          >
            <mat-icon>delete_sweep</mat-icon>
            {{ 'param.seed.purge' | t }}
          </button>
        </div>
      </mat-card-content>
    </mat-card>

    <mat-card class="stats">
      <mat-card-content>
        <h2>{{ 'param.classicStats.title' | t }}</h2>
        <p class="hint">{{ 'param.classicStats.hint' | t }}</p>
        <p class="admin-links">
          <a routerLink="/users">{{ 'users.title' | t }}</a>
          ·
          <a routerLink="/groups">{{ 'groups.title' | t }}</a>
        </p>
        @if (!classicPages().length) {
          <p class="empty">{{ 'param.classicStats.empty' | t }}</p>
        } @else {
          <p class="total">{{ 'param.classicStats.total' | t: { n: classicTotal() } }}</p>
          <table>
            <thead>
              <tr>
                <th>{{ 'param.classicStats.path' | t }}</th>
                <th>{{ 'param.classicStats.count' | t }}</th>
                <th>{{ 'param.classicStats.last' | t }}</th>
              </tr>
            </thead>
            <tbody>
              @for (row of classicPages(); track row.path) {
                <tr>
                  <td>
                    <a [routerLink]="['/classic']" [queryParams]="{ u: row.path }">{{ row.path }}</a>
                  </td>
                  <td>{{ row.count }}</td>
                  <td>{{ row.last || '—' }}</td>
                </tr>
              }
            </tbody>
          </table>
        }
      </mat-card-content>
    </mat-card>
  `,
  styles: `
    .form {
      display: flex;
      flex-direction: column;
      gap: 12px;
      max-width: 520px;
    }
    .full {
      width: 100%;
    }
    .seed,
    .stats {
      margin-top: 16px;
      h2 {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0 0 4px;
        font: var(--mat-sys-title-medium);
      }
      .hint,
      .empty,
      .meta {
        color: var(--mat-sys-on-surface-variant);
        margin: 0 0 12px;
      }
      .total {
        font: var(--mat-sys-label-large);
        margin: 0 0 8px;
      }
      .chips {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 16px;
      }
      .seed-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
      }
      .danger {
        color: var(--mat-sys-error);
      }
      .admin-links {
        margin: 0 0 12px;
        a {
          color: var(--mat-sys-primary);
        }
      }
      table {
        width: 100%;
        border-collapse: collapse;
        th,
        td {
          text-align: left;
          padding: 6px 8px;
          border-bottom: 1px solid color-mix(in srgb, var(--mat-sys-outline) 35%, transparent);
          font: var(--mat-sys-body-medium);
        }
        th {
          font: var(--mat-sys-label-large);
        }
        a {
          color: var(--mat-sys-primary);
          word-break: break-all;
        }
      }
    }
  `,
})
export class ParamGeneralComponent implements OnInit {
  private readonly ajax = inject(AdminAjaxService);
  private readonly fb = inject(FormBuilder);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);
  private readonly theme = inject(ThemeService);

  readonly busy = signal(false);
  readonly seedBusy = signal(false);
  readonly classicPages = signal<ClassicPageStat[]>([]);
  readonly classicTotal = signal(0);
  readonly seed = signal<SeedStatus | null>(null);
  readonly seedCounts = signal<{ element: string; count: number }[]>([]);
  readonly form = this.fb.nonNullable.group({
    redirect_legacy: false,
    default_ui: false,
    advanced_perms: false,
    app_title: 'DoliNova',
    primary_color: '#1565c0',
    theme_default: 'nova',
    invite_validity_days: 7,
    device_inactivity_days: 90,
    pairing_max_attempts: 10,
  });

  ngOnInit(): void {
    void this.load();
  }

  async load(): Promise<void> {
    this.busy.set(true);
    try {
      const res = await this.ajax.get<{ success?: boolean; settings?: any }>('parametrage', 'get-general');
      if (res?.settings) {
        this.form.patchValue({
          redirect_legacy: !!Number(res.settings.redirect_legacy),
          default_ui: !!Number(res.settings.default_ui),
          advanced_perms: !!Number(res.settings.advanced_perms),
          app_title: res.settings.app_title || 'DoliNova',
          primary_color: res.settings.primary_color || '#1565c0',
          theme_default: res.settings.theme_default || 'nova',
          invite_validity_days: Number(res.settings.invite_validity_days) || 7,
          device_inactivity_days: Number(res.settings.device_inactivity_days) || 90,
          pairing_max_attempts: Number(res.settings.pairing_max_attempts) || 10,
        });
      }
      const stats = await this.ajax.get<{
        success?: boolean;
        pages?: ClassicPageStat[];
        total?: number;
      }>('parametrage', 'get-classic-stats');
      this.classicPages.set(stats?.pages ?? []);
      this.classicTotal.set(Number(stats?.total) || 0);
      await this.loadSeed();
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
    } finally {
      this.busy.set(false);
    }
  }

  private async loadSeed(): Promise<void> {
    const res = await this.ajax.get<SeedStatus & { success?: boolean }>('parametrage', 'get-demo-seed');
    const status: SeedStatus = {
      allowed: !!res?.allowed,
      present: !!res?.present,
      total: Number(res?.total) || 0,
      counts: res?.counts ?? {},
      createdAt: res?.createdAt ?? null,
    };
    this.seed.set(status);
    this.seedCounts.set(
      Object.entries(status.counts)
        .map(([element, count]) => ({ element, count }))
        .sort((a, b) => a.element.localeCompare(b.element)),
    );
  }

  async save(): Promise<void> {
    this.busy.set(true);
    try {
      const v = this.form.getRawValue();
      await this.ajax.post('parametrage', 'save-general', v);
      this.theme.brandTitle.set(v.app_title);
      // document.title is owned by App.windowTitle (brand — page context).
      if (/^#[0-9A-Fa-f]{6}$/.test(v.primary_color)) {
        this.theme.primaryColor.set(v.primary_color);
        document.documentElement.style.setProperty('--dn-brand-primary', v.primary_color);
      }
      this.theme.setTheme(v.theme_default as 'nova' | 'nuit' | 'contraste');
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
    } finally {
      this.busy.set(false);
    }
  }

  async runSeed(): Promise<void> {
    if (!this.seed()?.allowed) {
      this.snack.open(this.i18n.t('param.seed.notAllowed'), undefined, { duration: 4000 });
      return;
    }
    if (!window.confirm(this.i18n.t('param.seed.runConfirm'))) {
      return;
    }
    this.seedBusy.set(true);
    try {
      const res = await this.ajax.post<{ success?: boolean; message?: string; error?: string }>(
        'parametrage',
        'run-demo-seed',
        {},
      );
      await this.loadSeed();
      const msg = res?.success
        ? this.i18n.t('param.seed.done')
        : res?.error === 'DEMO_SEED_NOT_ALLOWED' || res?.message === 'DEMO_SEED_NOT_ALLOWED'
          ? this.i18n.t('param.seed.notAllowed')
          : res?.message || this.i18n.t('common.error');
      this.snack.open(msg, undefined, { duration: 3500 });
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
    } finally {
      this.seedBusy.set(false);
    }
  }

  async purgeSeed(): Promise<void> {
    if (!window.confirm(this.i18n.t('param.seed.purgeConfirm'))) {
      return;
    }
    this.seedBusy.set(true);
    try {
      await this.ajax.post('parametrage', 'purge-demo-seed', {});
      await this.loadSeed();
      this.snack.open(this.i18n.t('param.seed.purged'), undefined, { duration: 2500 });
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
    } finally {
      this.seedBusy.set(false);
    }
  }
}
