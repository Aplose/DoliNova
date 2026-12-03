import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { BootService } from '../../core/boot.service';
import { reloadSessionShell } from '../../core/config';
import { GatewayService } from '../../core/gateway.service';
import { MetaService } from '../../core/meta.service';
import { OutboxService } from '../../core/outbox.service';
import { EntityInfo } from '../../core/models';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';
import { Router, RouterLink } from '@angular/router';

interface EntityListData {
  items: EntityInfo[];
  current: number;
  canManage: boolean;
  multiCompany: boolean;
}

@Component({
  selector: 'dn-param-entities',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    MatButtonModule,
    MatFormFieldModule,
    MatInputModule,
    MatIconModule,
    MatProgressBarModule,
    MatSlideToggleModule,
    MatSnackBarModule,
    RouterLink,
    TranslatePipe,
  ],
  template: `
    <h2>{{ 'param.entities' | t }}</h2>
    <p class="dn-hint">{{ 'param.entities.hint' | t }}</p>

    @if (canImport()) {
      <p>
        <a mat-stroked-button routerLink="/parametrage/entities/import">
          <mat-icon>file_download</mat-icon>
          {{ 'param.entities.import.open' | t }}
        </a>
      </p>
    }

    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }

    @if (multiCompany()) {
      <p class="dn-warn" role="status">{{ 'param.entities.multiCompany' | t }}</p>
    }

    @if (!canManage() && !multiCompany()) {
      <p class="dn-warn">{{ 'param.entities.superAdminOnly' | t }}</p>
    }

    <div class="dn-list">
      @for (e of items(); track e.id) {
        <div class="dn-row" [class.dn-current]="e.isCurrent">
          <div class="dn-id">#{{ e.id }}</div>
          <div class="dn-main">
            @if (editingId() === e.id) {
              <mat-form-field appearance="outline" class="subscript-hidden">
                <mat-label>{{ 'param.entities.label' | t }}</mat-label>
                <input matInput [(ngModel)]="editLabel" />
              </mat-form-field>
              <mat-form-field appearance="outline" class="subscript-hidden">
                <mat-label>{{ 'param.entities.description' | t }}</mat-label>
                <input matInput [(ngModel)]="editDescription" />
              </mat-form-field>
              @if (e.id !== 1) {
                <mat-slide-toggle [(ngModel)]="editActive">{{ 'param.entities.active' | t }}</mat-slide-toggle>
              }
            } @else {
              <strong>{{ e.label }}</strong>
              @if (e.description) {
                <div class="dn-desc">{{ e.description }}</div>
              }
              @if (e.isCurrent) {
                <span class="dn-badge">{{ 'param.entities.current' | t }}</span>
              }
              @if (e.active === false) {
                <span class="dn-badge dn-off">{{ 'param.entities.inactive' | t }}</span>
              }
            }
          </div>
          @if (canManage()) {
            <div class="dn-actions">
              @if (editingId() === e.id) {
                <button mat-flat-button color="primary" type="button" (click)="saveEdit(e)" [disabled]="busy()">
                  {{ 'common.save' | t }}
                </button>
                <button mat-button type="button" (click)="editingId.set(null)">{{ 'common.cancel' | t }}</button>
              } @else {
                @if (!e.isCurrent && e.active !== false) {
                  <button mat-stroked-button type="button" (click)="switchTo(e)" [disabled]="busy()">
                    <mat-icon>swap_horiz</mat-icon>
                    {{ 'entity.switchTo' | t }}
                  </button>
                }
                <button mat-icon-button type="button" (click)="startEdit(e)" [attr.aria-label]="'common.edit' | t">
                  <mat-icon>edit</mat-icon>
                </button>
              }
            </div>
          } @else if (!e.isCurrent && e.active !== false) {
            <div class="dn-actions">
              <button mat-stroked-button type="button" (click)="switchTo(e)" [disabled]="busy()">
                <mat-icon>swap_horiz</mat-icon>
                {{ 'entity.switchTo' | t }}
              </button>
            </div>
          }
        </div>
      }
    </div>

    @if (canManage()) {
      <section class="dn-create">
        <h3>{{ 'param.entities.create' | t }}</h3>
        <mat-form-field appearance="outline" class="subscript-hidden">
          <mat-label>{{ 'param.entities.label' | t }}</mat-label>
          <input matInput [(ngModel)]="newLabel" />
        </mat-form-field>
        <mat-form-field appearance="outline" class="subscript-hidden">
          <mat-label>{{ 'param.entities.description' | t }}</mat-label>
          <input matInput [(ngModel)]="newDescription" />
        </mat-form-field>
        <button mat-flat-button color="primary" type="button" (click)="create()" [disabled]="busy() || !newLabel.trim()">
          <mat-icon>add_business</mat-icon>
          {{ 'param.entities.createSubmit' | t }}
        </button>
      </section>
    }
  `,
  styles: `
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
    .dn-list {
      display: flex;
      flex-direction: column;
      gap: 8px;
      margin: 16px 0;
    }
    .dn-row {
      display: flex;
      gap: 12px;
      align-items: flex-start;
      padding: 12px;
      border: 1px solid color-mix(in srgb, var(--mat-sys-outline) 40%, transparent);
      border-radius: 12px;
    }
    .dn-row.dn-current {
      border-color: var(--mat-sys-primary);
    }
    .dn-id {
      font: var(--mat-sys-label-medium);
      color: var(--mat-sys-on-surface-variant);
      min-width: 2.5rem;
    }
    .dn-main {
      flex: 1 1 auto;
      display: flex;
      flex-direction: column;
      gap: 6px;
    }
    .dn-desc {
      color: var(--mat-sys-on-surface-variant);
      font: var(--mat-sys-body-small);
    }
    .dn-badge {
      display: inline-block;
      width: fit-content;
      padding: 2px 8px;
      border-radius: 999px;
      font: var(--mat-sys-label-small);
      background: var(--mat-sys-primary-container);
      color: var(--mat-sys-on-primary-container);
    }
    .dn-badge.dn-off {
      background: var(--mat-sys-surface-container-highest);
      color: var(--mat-sys-on-surface-variant);
    }
    .dn-actions {
      display: flex;
      gap: 4px;
      align-items: center;
    }
    .dn-create {
      margin-top: 24px;
      display: flex;
      flex-direction: column;
      gap: 8px;
      max-width: 480px;
      h3 {
        margin: 0;
        font: var(--mat-sys-title-medium);
      }
    }
  `,
})
export class ParamEntitiesComponent {
  private readonly gateway = inject(GatewayService);
  private readonly boot = inject(BootService);
  private readonly meta = inject(MetaService);
  private readonly outbox = inject(OutboxService);
  private readonly router = inject(Router);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly items = signal<EntityInfo[]>([]);
  readonly loading = signal(true);
  readonly busy = signal(false);
  readonly canManage = signal(false);
  readonly canImport = computed(() => !!this.gateway.whoamiData()?.canImportEntities);
  readonly multiCompany = signal(false);
  readonly editingId = signal<number | null>(null);

  editLabel = '';
  editDescription = '';
  editActive = true;
  newLabel = '';
  newDescription = '';

  constructor() {
    void this.reload();
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    try {
      const env = await this.gateway.call<EntityListData>({ action: 'entity.list', params: { activeOnly: false } });
      if (env.ok && env.data) {
        this.items.set(env.data.items ?? []);
        this.canManage.set(!!env.data.canManage);
        this.multiCompany.set(!!env.data.multiCompany);
      }
    } finally {
      this.loading.set(false);
    }
  }

  startEdit(e: EntityInfo): void {
    this.editingId.set(e.id);
    this.editLabel = e.label;
    this.editDescription = e.description ?? '';
    this.editActive = e.active !== false;
  }

  async saveEdit(e: EntityInfo): Promise<void> {
    this.busy.set(true);
    try {
      const env = await this.gateway.call({
        action: 'entity.update',
        params: {
          id: e.id,
          label: this.editLabel,
          description: this.editDescription,
          active: this.editActive,
        },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.editingId.set(null);
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
      await this.reload();
    } finally {
      this.busy.set(false);
    }
  }

  async create(): Promise<void> {
    const label = this.newLabel.trim();
    if (!label) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call({
        action: 'entity.create',
        params: { label, description: this.newDescription.trim(), sourceEntity: 1 },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.newLabel = '';
      this.newDescription = '';
      this.snack.open(this.i18n.t('param.entities.created'), undefined, { duration: 2500 });
      await this.reload();
      // Refresh shell whoami so the entity switcher appears as soon as a 2nd entity exists.
      await this.gateway.whoami();
    } finally {
      this.busy.set(false);
    }
  }

  async switchTo(e: EntityInfo): Promise<void> {
    if (e.isCurrent || e.active === false) {
      return;
    }
    if (this.outbox.hasBlockingOps()) {
      this.snack.open(this.i18n.t('entity.switchBlockedOutbox'), undefined, { duration: 5500 });
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call<{ entity: { id: number; label: string } }>({
        action: 'entity.switch',
        params: { id: e.id },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4500 });
        return;
      }
      reloadSessionShell('#/home');
    } finally {
      this.busy.set(false);
    }
  }
}
