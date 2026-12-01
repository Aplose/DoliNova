import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { GatewayService } from '../../core/gateway.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

interface WidgetOpt {
  id: string;
  label: string;
  icon?: string;
  type?: string;
}

interface DashboardPayload {
  config: { kpis: string[]; charts: string[] };
  catalog: { kpis: WidgetOpt[]; charts: WidgetOpt[] };
}

@Component({
  selector: 'dn-param-dashboard',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    MatButtonModule,
    MatCheckboxModule,
    MatIconModule,
    MatProgressBarModule,
    MatSnackBarModule,
    TranslatePipe,
  ],
  template: `
    <h2>{{ 'param.dashboard' | t }}</h2>
    <p class="hint">{{ 'param.dashboard.hint' | t }}</p>

    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }

    <section>
      <h3>{{ 'param.dashboard.kpis' | t }}</h3>
      <div class="opts">
        @for (w of kpiCatalog(); track w.id) {
          <mat-checkbox [checked]="kpiOn().has(w.id)" (change)="toggleKpi(w.id, $event.checked)">
            {{ w.label }}
          </mat-checkbox>
        }
      </div>
    </section>

    <section>
      <h3>{{ 'param.dashboard.charts' | t }}</h3>
      <div class="opts">
        @for (w of chartCatalog(); track w.id) {
          <mat-checkbox [checked]="chartOn().has(w.id)" (change)="toggleChart(w.id, $event.checked)">
            {{ w.label }}
          </mat-checkbox>
        }
      </div>
    </section>

    <button mat-flat-button color="primary" type="button" (click)="save()" [disabled]="busy() || loading()">
      <mat-icon>save</mat-icon>
      {{ 'common.save' | t }}
    </button>
  `,
  styles: `
    .hint {
      color: var(--mat-sys-on-surface-variant);
      margin-top: 0;
    }
    section {
      margin: 16px 0 20px;
      h3 {
        margin: 0 0 8px;
        font: var(--mat-sys-title-medium);
      }
    }
    .opts {
      display: grid;
      gap: 4px;
    }
  `,
})
export class ParamDashboardComponent {
  private readonly gateway = inject(GatewayService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly loading = signal(true);
  readonly busy = signal(false);
  readonly kpiCatalog = signal<WidgetOpt[]>([]);
  readonly chartCatalog = signal<WidgetOpt[]>([]);
  readonly kpiOn = signal(new Set<string>());
  readonly chartOn = signal(new Set<string>());

  constructor() {
    void this.reload();
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    try {
      const env = await this.gateway.call<DashboardPayload>({ action: 'dashboard.get' });
      if (env.ok && env.data) {
        this.kpiCatalog.set(env.data.catalog?.kpis ?? []);
        this.chartCatalog.set(env.data.catalog?.charts ?? []);
        this.kpiOn.set(new Set(env.data.config?.kpis ?? []));
        this.chartOn.set(new Set(env.data.config?.charts ?? []));
      }
    } finally {
      this.loading.set(false);
    }
  }

  toggleKpi(id: string, on: boolean): void {
    const next = new Set(this.kpiOn());
    if (on) {
      next.add(id);
    } else {
      next.delete(id);
    }
    this.kpiOn.set(next);
  }

  toggleChart(id: string, on: boolean): void {
    const next = new Set(this.chartOn());
    if (on) {
      next.add(id);
    } else {
      next.delete(id);
    }
    this.chartOn.set(next);
  }

  async save(): Promise<void> {
    this.busy.set(true);
    try {
      const env = await this.gateway.call({
        action: 'dashboard.saveConfig',
        params: {
          kpis: [...this.kpiOn()],
          charts: [...this.chartOn()],
        },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
    } finally {
      this.busy.set(false);
    }
  }
}
