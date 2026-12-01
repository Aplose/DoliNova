import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatChipsModule } from '@angular/material/chips';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { Router, RouterLink } from '@angular/router';
import { GatewayService } from '../../core/gateway.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

interface ModuleItem {
  id: string;
  modName: string;
  label: string;
  family: string;
  version?: string;
  enabled: boolean;
  protected: boolean;
  description?: string;
  publisher?: string;
  depends?: string[];
  missingDepends?: string[];
  requiredBy?: string[];
  configPageUrl?: string | null;
  hasGeneratedConfig?: boolean;
  canConfigure?: boolean;
}

@Component({
  selector: 'dn-param-modules',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    RouterLink,
    MatButtonModule,
    MatChipsModule,
    MatFormFieldModule,
    MatInputModule,
    MatIconModule,
    MatSlideToggleModule,
    MatProgressBarModule,
    MatSnackBarModule,
    TranslatePipe,
  ],
  template: `
    <h2>{{ 'param.modules' | t }}</h2>
    <p class="dn-hint">{{ 'param.modules.hint' | t: { entity: entityId() } }}</p>
    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }
    <mat-form-field appearance="outline" class="dn-search subscript-hidden">
      <mat-label>{{ 'common.search' | t }}</mat-label>
      <mat-icon matPrefix>search</mat-icon>
      <input matInput [(ngModel)]="search" (ngModelChange)="filter()" />
    </mat-form-field>
    <div class="dn-list">
      @for (m of filtered(); track m.id) {
        <div class="dn-row">
          <div class="dn-main">
            <strong>{{ m.label }}</strong>
            <div class="dn-meta">
              {{ m.family }} · {{ m.id }}
              @if (m.version) {
                · v{{ m.version }}
              }
              @if (m.publisher) {
                · {{ m.publisher }}
              }
            </div>
            @if (m.description) {
              <div class="dn-desc">{{ m.description }}</div>
            }
            @if (m.depends?.length) {
              <div class="dn-chips">
                <span class="dn-chip-label">{{ 'param.modules.depends' | t }}</span>
                @for (d of m.depends; track d) {
                  <span class="dn-chip" [class.warn]="m.missingDepends?.includes(d)">{{ d }}</span>
                }
              </div>
            }
            @if (m.requiredBy?.length) {
              <div class="dn-chips">
                <span class="dn-chip-label">{{ 'param.modules.requiredBy' | t }}</span>
                @for (d of m.requiredBy; track d) {
                  <span class="dn-chip">{{ d }}</span>
                }
              </div>
            }
          </div>
          <div class="dn-actions">
            @if (m.canConfigure && m.enabled) {
              @if (m.hasGeneratedConfig) {
                <a mat-stroked-button [routerLink]="['/parametrage/modules', m.id]">
                  <mat-icon>tune</mat-icon>
                  {{ 'param.modules.configure' | t }}
                </a>
              } @else if (m.configPageUrl) {
                <a mat-stroked-button [routerLink]="['/classic']" [queryParams]="classicQuery(m)">
                  <mat-icon>open_in_browser</mat-icon>
                  {{ 'param.modules.configure' | t }}
                </a>
              }
            }
            <mat-slide-toggle
              [checked]="m.enabled"
              [disabled]="busy() || m.protected"
              (change)="toggle(m, $event.checked)"
            >
              {{ m.enabled ? ('param.modules.enabled' | t) : ('param.modules.disabled' | t) }}
            </mat-slide-toggle>
          </div>
        </div>
      }
    </div>
  `,
  styles: `
    .dn-hint {
      color: var(--mat-sys-on-surface-variant);
      margin-top: 0;
    }
    .dn-search {
      width: min(420px, 100%);
      margin-bottom: 12px;
    }
    .dn-list {
      display: flex;
      flex-direction: column;
      gap: 8px;
    }
    .dn-row {
      display: flex;
      gap: 12px;
      align-items: flex-start;
      justify-content: space-between;
      padding: 12px;
      border: 1px solid color-mix(in srgb, var(--mat-sys-outline) 40%, transparent);
      border-radius: 12px;
      flex-wrap: wrap;
    }
    .dn-main {
      min-width: 0;
      flex: 1 1 220px;
    }
    .dn-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      align-items: center;
    }
    .dn-meta,
    .dn-desc {
      color: var(--mat-sys-on-surface-variant);
      font: var(--mat-sys-body-small);
    }
    .dn-chips {
      display: flex;
      flex-wrap: wrap;
      gap: 4px;
      align-items: center;
      margin-top: 6px;
    }
    .dn-chip-label {
      font: var(--mat-sys-label-small);
      color: var(--mat-sys-on-surface-variant);
      margin-right: 4px;
    }
    .dn-chip {
      font: var(--mat-sys-label-small);
      padding: 2px 8px;
      border-radius: 999px;
      background: color-mix(in srgb, var(--mat-sys-primary) 12%, transparent);
      &.warn {
        background: var(--mat-sys-error-container);
        color: var(--mat-sys-on-error-container);
      }
    }
  `,
})
export class ParamModulesComponent {
  private readonly gateway = inject(GatewayService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);
  private readonly router = inject(Router);

  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly items = signal<ModuleItem[]>([]);
  readonly entityId = signal(1);
  readonly filtered = signal<ModuleItem[]>([]);
  search = '';

  constructor() {
    void this.reload();
  }

  classicQuery(m: ModuleItem): Record<string, string> {
    return { u: m.configPageUrl || '', title: m.label };
  }

  filter(): void {
    const q = this.search.trim().toLowerCase();
    const all = this.items();
    this.filtered.set(
      !q
        ? all
        : all.filter(
            (m) =>
              m.label.toLowerCase().includes(q) ||
              m.id.toLowerCase().includes(q) ||
              m.family.toLowerCase().includes(q) ||
              (m.publisher || '').toLowerCase().includes(q),
          ),
    );
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    try {
      const env = await this.gateway.call<{ entity: number; items: ModuleItem[] }>({ action: 'module.list' });
      if (env.ok && env.data) {
        this.entityId.set(env.data.entity);
        this.items.set(env.data.items ?? []);
        this.filter();
      } else {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
      }
    } finally {
      this.loading.set(false);
    }
  }

  async toggle(m: ModuleItem, enabled: boolean): Promise<void> {
    if (m.protected && !enabled) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call({
        action: 'module.setEnabled',
        params: { modName: m.modName, enabled },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4500 });
        await this.reload();
        return;
      }
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2000 });
      await this.reload();
    } finally {
      this.busy.set(false);
    }
  }
}
