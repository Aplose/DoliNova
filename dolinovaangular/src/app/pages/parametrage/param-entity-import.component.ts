import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { RouterLink } from '@angular/router';
import { GatewayService } from '../../core/gateway.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

interface ImportItem {
  id: number;
  label: string;
  description: string;
  active: boolean;
  isTemplate: boolean;
  status: 'new' | 'update' | 'unchanged' | 'skip_template' | string;
  dest: { label: string; description: string; active: boolean } | null;
}

interface ImportPreview {
  available: boolean;
  reason: string | null;
  multiCompany: boolean;
  items: ImportItem[];
}

interface ImportResult {
  inserted: number;
  updated: number;
  skipped: number;
  ids: number[];
}

@Component({
  selector: 'dn-param-entity-import',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    MatButtonModule,
    MatCheckboxModule,
    MatIconModule,
    MatProgressBarModule,
    MatSlideToggleModule,
    MatSnackBarModule,
    RouterLink,
    TranslatePipe,
  ],
  template: `
    <div class="dn-head">
      <a mat-button routerLink="/parametrage/entities">
        <mat-icon>arrow_back</mat-icon>
        {{ 'param.entities' | t }}
      </a>
      <h2>{{ 'param.entities.import' | t }}</h2>
      <p class="dn-hint">{{ 'param.entities.import.hint' | t }}</p>
    </div>

    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }

    @if (preview(); as p) {
      @if (!p.available) {
        <p class="dn-warn" role="status">{{ reasonLabel(p.reason) }}</p>
      } @else {
        @if (p.multiCompany) {
          <p class="dn-warn" role="status">{{ 'param.entities.import.multiCompany' | t }}</p>
        }

        <div class="dn-toolbar">
          <mat-slide-toggle [(ngModel)]="updateExisting">
            {{ 'param.entities.import.updateExisting' | t }}
          </mat-slide-toggle>
          <button mat-stroked-button type="button" (click)="selectEligible()" [disabled]="busy()">
            {{ 'param.entities.import.selectEligible' | t }}
          </button>
          <button mat-button type="button" (click)="clearSelection()" [disabled]="busy()">
            {{ 'param.entities.import.clearSelection' | t }}
          </button>
          <button
            mat-flat-button
            color="primary"
            type="button"
            (click)="runImport()"
            [disabled]="busy() || selectedCount() === 0"
          >
            <mat-icon>file_download</mat-icon>
            {{ 'param.entities.import.run' | t }} ({{ selectedCount() }})
          </button>
        </div>

        <div class="dn-list">
          @for (item of p.items; track item.id) {
            <div class="dn-row" [class.dn-disabled]="!isSelectable(item)">
              <mat-checkbox
                [checked]="!!selected()[item.id]"
                [disabled]="!isSelectable(item) || busy()"
                (change)="toggle(item.id, $event.checked)"
              />
              <div class="dn-id">#{{ item.id }}</div>
              <div class="dn-main">
                <strong>{{ item.label }}</strong>
                @if (item.description) {
                  <div class="dn-desc">{{ item.description }}</div>
                }
                <span class="dn-badge" [attr.data-status]="item.status">{{ statusLabel(item.status) }}</span>
                @if (item.status === 'update' && item.dest) {
                  <div class="dn-diff">
                    {{ 'param.entities.import.currentDest' | t }}: {{ item.dest.label }}
                    @if (item.dest.description) {
                      — {{ item.dest.description }}
                    }
                  </div>
                }
              </div>
            </div>
          } @empty {
            <p class="dn-hint">{{ 'param.entities.import.empty' | t }}</p>
          }
        </div>
      }
    }
  `,
  styles: `
    .dn-head {
      h2 {
        margin: 8px 0 4px;
      }
    }
    .dn-hint {
      color: var(--mat-sys-on-surface-variant);
      margin-top: 0;
    }
    .dn-warn {
      padding: 10px 12px;
      border-radius: 8px;
      background: var(--mat-sys-tertiary-container);
      color: var(--mat-sys-on-tertiary-container);
    }
    .dn-toolbar {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      align-items: center;
      margin: 16px 0;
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
      padding: 12px;
      border: 1px solid color-mix(in srgb, var(--mat-sys-outline) 40%, transparent);
      border-radius: 12px;
    }
    .dn-row.dn-disabled {
      opacity: 0.65;
    }
    .dn-id {
      font: var(--mat-sys-label-medium);
      color: var(--mat-sys-on-surface-variant);
      min-width: 2.5rem;
      padding-top: 2px;
    }
    .dn-main {
      flex: 1 1 auto;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    .dn-desc,
    .dn-diff {
      color: var(--mat-sys-on-surface-variant);
      font: var(--mat-sys-body-small);
    }
    .dn-badge {
      display: inline-block;
      width: fit-content;
      padding: 2px 8px;
      border-radius: 999px;
      font: var(--mat-sys-label-small);
      background: var(--mat-sys-surface-container-highest);
      color: var(--mat-sys-on-surface-variant);
    }
    .dn-badge[data-status='new'] {
      background: var(--mat-sys-primary-container);
      color: var(--mat-sys-on-primary-container);
    }
    .dn-badge[data-status='update'] {
      background: var(--mat-sys-tertiary-container);
      color: var(--mat-sys-on-tertiary-container);
    }
  `,
})
export class ParamEntityImportComponent {
  private readonly gateway = inject(GatewayService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly loading = signal(true);
  readonly busy = signal(false);
  readonly preview = signal<ImportPreview | null>(null);
  readonly selected = signal<Record<number, boolean>>({});

  updateExisting = true;

  readonly selectedCount = computed(() => Object.values(this.selected()).filter(Boolean).length);

  constructor() {
    void this.reload();
  }

  isSelectable(item: ImportItem): boolean {
    return item.status === 'new' || item.status === 'update';
  }

  statusLabel(status: string): string {
    return this.i18n.t(`param.entities.import.status.${status}`);
  }

  reasonLabel(reason: string | null): string {
    if (reason === 'NO_SOURCE') {
      return this.i18n.t('param.entities.import.noSource');
    }
    if (reason === 'NO_TARGET') {
      return this.i18n.t('param.entities.import.noTarget');
    }
    return this.i18n.t('param.entities.import.unavailable');
  }

  toggle(id: number, checked: boolean): void {
    this.selected.update((m) => ({ ...m, [id]: checked }));
  }

  selectEligible(): void {
    const next: Record<number, boolean> = {};
    for (const item of this.preview()?.items ?? []) {
      if (this.isSelectable(item)) {
        if (item.status === 'update' && !this.updateExisting) {
          continue;
        }
        next[item.id] = true;
      }
    }
    this.selected.set(next);
  }

  clearSelection(): void {
    this.selected.set({});
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    try {
      const env = await this.gateway.call<ImportPreview>({ action: 'entity.importPreview' });
      if (!env.ok || !env.data) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        this.preview.set(null);
        return;
      }
      this.preview.set(env.data);
      const next: Record<number, boolean> = {};
      for (const item of env.data.items ?? []) {
        if (item.status === 'new') {
          next[item.id] = true;
        }
      }
      this.selected.set(next);
    } finally {
      this.loading.set(false);
    }
  }

  async runImport(): Promise<void> {
    const ids = Object.entries(this.selected())
      .filter(([, v]) => v)
      .map(([k]) => Number(k));
    if (!ids.length) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call<ImportResult>({
        action: 'entity.importFromEntity',
        params: { ids, updateExisting: this.updateExisting },
      });
      if (!env.ok || !env.data) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4500 });
        return;
      }
      const r = env.data;
      this.snack.open(
        this.i18n.t('param.entities.import.done', {
          inserted: String(r.inserted),
          updated: String(r.updated),
          skipped: String(r.skipped),
        }),
        undefined,
        { duration: 5000 },
      );
      await this.gateway.whoami();
      await this.reload();
    } finally {
      this.busy.set(false);
    }
  }
}
