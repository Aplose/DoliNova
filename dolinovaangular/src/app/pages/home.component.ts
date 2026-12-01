import { DecimalPipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { RouterLink } from '@angular/router';
import { ChartConfiguration } from 'chart.js';
import { BaseChartDirective } from 'ng2-charts';
import { GatewayService } from '../core/gateway.service';
import { dnIconColor } from '../core/icon-colorizer.service';
import { TranslatePipe } from '../i18n/i18n.service';

interface DashKpi {
  id: string;
  label: string;
  icon: string;
  route: string | null;
  value: number;
}

interface DashChart {
  id: string;
  label: string;
  type: 'line' | 'bar' | 'doughnut';
  data: { labels: string[]; datasets: unknown[] };
}

interface DashboardPayload {
  kpis: DashKpi[];
  charts: DashChart[];
}

/** Home = statistics dashboard (configurable KPIs + Chart.js), not action tiles. */
@Component({
  selector: 'dn-home',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    RouterLink,
    MatCardModule,
    MatButtonModule,
    MatIconModule,
    MatProgressBarModule,
    BaseChartDirective,
    DecimalPipe,
    TranslatePipe,
  ],
  template: `
    <header class="head">
      <div>
        <h1>{{ 'home.title' | t }}</h1>
        <p>{{ 'home.subtitle' | t: { name: userName() } }}</p>
      </div>
      <button mat-icon-button type="button" (click)="reload()" [attr.aria-label]="'common.retry' | t">
        <mat-icon>refresh</mat-icon>
      </button>
    </header>

    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }

    @if (error()) {
      <p class="dn-error">{{ error() }}</p>
    }

    <section class="kpis">
      @for (k of kpis(); track k.id) {
        <a class="kpi" [routerLink]="k.route || null" [class.static]="!k.route">
          <div class="kpi-icon" [style.background]="iconBg(k.icon)">
            <mat-icon [style.color]="iconColor(k.icon)">{{ k.icon }}</mat-icon>
          </div>
          <div class="kpi-value">{{ k.value | number: '1.0-0' }}</div>
          <div class="kpi-label">{{ k.label }}</div>
        </a>
      }
    </section>

    <section class="charts">
      @for (c of charts(); track c.id) {
        <mat-card appearance="outlined" class="chart-card" [class.wide]="c.type !== 'doughnut'">
          <mat-card-header>
            <mat-card-title>{{ c.label }}</mat-card-title>
          </mat-card-header>
          <mat-card-content>
            <div class="chart-host" [class.tall]="c.type !== 'doughnut'">
              @if (c.type === 'line') {
                <canvas baseChart type="line" [data]="$any(c.data)" [options]="lineOptions"></canvas>
              } @else if (c.type === 'bar') {
                <canvas baseChart type="bar" [data]="$any(c.data)" [options]="barOptions"></canvas>
              } @else {
                <canvas baseChart type="doughnut" [data]="$any(c.data)" [options]="doughnutOptions"></canvas>
              }
            </div>
          </mat-card-content>
        </mat-card>
      }
    </section>

    @if (!loading() && kpis().length === 0 && charts().length === 0) {
      <p class="dn-empty">{{ 'home.dashEmpty' | t }}</p>
    }
  `,
  styles: `
    .head {
      display: flex;
      align-items: flex-start;
      justify-content: space-between;
      gap: 12px;
      margin-bottom: 16px;
      h1 {
        margin: 0 0 4px;
        font: var(--mat-sys-headline-small);
      }
      p {
        margin: 0;
        color: var(--mat-sys-on-surface-variant);
      }
    }
    .kpis {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(160px, 1fr));
      gap: 12px;
      margin-bottom: 16px;
    }
    .kpi {
      display: flex;
      flex-direction: column;
      gap: 6px;
      padding: 14px;
      border-radius: 14px;
      text-decoration: none;
      color: inherit;
      background: var(--mat-sys-surface-container-low);
      border: 1px solid color-mix(in srgb, var(--mat-sys-outline) 28%, transparent);
      transition: transform 0.15s ease, box-shadow 0.15s ease;
      &:not(.static):hover {
        transform: translateY(-2px);
        box-shadow: var(--mat-sys-level2);
      }
      &.static {
        pointer-events: none;
      }
    }
    .kpi-icon {
      width: 44px;
      height: 44px;
      border-radius: 12px;
      display: grid;
      place-items: center;
    }
    .kpi-value {
      font-size: 1.75rem;
      font-weight: 600;
      letter-spacing: -0.02em;
      line-height: 1.1;
    }
    .kpi-label {
      font: var(--mat-sys-label-large);
      color: var(--mat-sys-on-surface-variant);
    }
    .charts {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
      gap: 12px;
    }
    .chart-card.wide {
      grid-column: 1 / -1;
    }
    .chart-card mat-card-title {
      font: var(--mat-sys-title-medium);
    }
    /* Fixed height prevents Chart.js responsive↔resize feedback loop. */
    .chart-host {
      position: relative;
      height: 260px;
      width: 100%;
    }
    .chart-host.tall {
      height: 320px;
      max-height: 42vh;
    }
    .dn-empty,
    .dn-error {
      color: var(--mat-sys-on-surface-variant);
    }
    .dn-error {
      color: var(--mat-sys-error);
    }
  `,
})
export class HomeComponent {
  private readonly gateway = inject(GatewayService);

  readonly loading = signal(true);
  readonly error = signal('');
  readonly kpis = signal<DashKpi[]>([]);
  readonly charts = signal<DashChart[]>([]);

  readonly userName = computed(() => {
    const u = this.gateway.whoamiData()?.user;
    if (!u) {
      return '';
    }
    return [u.firstname, u.lastname].filter(Boolean).join(' ') || u.login;
  });

  readonly lineOptions: ChartConfiguration<'line'>['options'] = {
    responsive: true,
    maintainAspectRatio: false,
    interaction: { mode: 'index', intersect: false },
    scales: {
      x: { grid: { display: false } },
      y: { beginAtZero: true, grace: '5%', ticks: { maxTicksLimit: 8 } },
    },
    plugins: { legend: { display: true } },
  };

  readonly barOptions: ChartConfiguration<'bar'>['options'] = {
    responsive: true,
    maintainAspectRatio: false,
    scales: {
      x: { grid: { display: false } },
      y: { beginAtZero: true, ticks: { maxTicksLimit: 8 } },
    },
    plugins: { legend: { display: false } },
  };

  readonly doughnutOptions: ChartConfiguration<'doughnut'>['options'] = {
    responsive: true,
    maintainAspectRatio: false,
    plugins: { legend: { position: 'bottom' } },
  };

  constructor() {
    void this.reload();
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    this.error.set('');
    try {
      const env = await this.gateway.call<DashboardPayload>({ action: 'dashboard.get' });
      if (!env.ok || !env.data) {
        this.error.set(env.errors?.[0]?.message || 'error');
        this.kpis.set([]);
        this.charts.set([]);
        return;
      }
      this.kpis.set(env.data.kpis ?? []);
      this.charts.set((env.data.charts ?? []) as DashChart[]);
    } catch {
      this.error.set('error.NETWORK');
    } finally {
      this.loading.set(false);
    }
  }

  iconColor(icon: string): string {
    return dnIconColor(icon);
  }

  iconBg(icon: string): string {
    return `${dnIconColor(icon)}1a`;
  }

}
