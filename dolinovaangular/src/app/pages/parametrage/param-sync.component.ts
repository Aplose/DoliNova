import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { GatewayService } from '../../core/gateway.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

@Component({
  selector: 'dn-param-sync',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    MatButtonModule,
    MatCheckboxModule,
    MatFormFieldModule,
    MatInputModule,
    MatProgressBarModule,
    MatSnackBarModule,
    TranslatePipe,
  ],
  template: `
    <h2>{{ 'param.sync' | t }}</h2>
    <p class="dn-hint">{{ 'param.sync.hint' | t }}</p>
    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }
    <p class="dn-hint">{{ 'param.sync.emptyMeansAll' | t }}</p>
    <div class="dn-list">
      @for (a of available(); track a.element) {
        <mat-checkbox [checked]="selected().has(a.element)" (change)="toggle(a.element, $event.checked)">
          {{ a.label }} ({{ a.element }})
        </mat-checkbox>
      }
    </div>
    <mat-form-field appearance="outline" class="dn-months">
      <mat-label>{{ 'param.sync.monthsRecent' | t }}</mat-label>
      <input matInput type="number" min="1" max="120" [ngModel]="monthsRecent()" (ngModelChange)="monthsRecent.set(+$event || 12)" />
    </mat-form-field>
    <mat-checkbox [checked]="activeOnly()" (change)="activeOnly.set($event.checked)">
      {{ 'param.sync.activeOnly' | t }}
    </mat-checkbox>
    <div class="dn-actions">
      <button mat-flat-button color="primary" type="button" [disabled]="busy()" (click)="save()">
        {{ 'param.save' | t }}
      </button>
    </div>
  `,
  styles: `
    .dn-hint {
      color: var(--mat-sys-on-surface-variant);
    }
    .dn-list {
      display: flex;
      flex-direction: column;
      gap: 6px;
      margin: 12px 0 16px;
    }
    .dn-months {
      display: block;
      max-width: 220px;
      margin-bottom: 8px;
    }
    .dn-actions {
      margin-top: 16px;
    }
  `,
})
export class ParamSyncComponent {
  private readonly gateway = inject(GatewayService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly available = signal<Array<{ element: string; label: string }>>([]);
  readonly selected = signal<Set<string>>(new Set());
  readonly monthsRecent = signal(12);
  readonly activeOnly = signal(true);

  constructor() {
    void this.reload();
  }

  toggle(el: string, on: boolean): void {
    const next = new Set(this.selected());
    if (on) {
      next.add(el);
    } else {
      next.delete(el);
    }
    this.selected.set(next);
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    try {
      const env = await this.gateway.call<{
        available: Array<{ element: string; label: string }>;
        config: { elements: string[]; monthsRecent?: number; activeOnly?: boolean };
      }>({ action: 'sync.profileGet' });
      if (!env.ok || !env.data) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.available.set(env.data.available ?? []);
      this.selected.set(new Set(env.data.config?.elements ?? []));
      this.monthsRecent.set(env.data.config?.monthsRecent ?? 12);
      this.activeOnly.set(env.data.config?.activeOnly !== false);
    } finally {
      this.loading.set(false);
    }
  }

  async save(): Promise<void> {
    this.busy.set(true);
    try {
      const env = await this.gateway.call({
        action: 'sync.profileSet',
        params: {
          elements: [...this.selected()],
          activeOnly: this.activeOnly(),
          monthsRecent: this.monthsRecent(),
        },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4500 });
        return;
      }
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2000 });
    } finally {
      this.busy.set(false);
    }
  }
}
