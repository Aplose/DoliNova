import { ChangeDetectionStrategy, Component, effect, inject, input, signal, untracked } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { RouterLink } from '@angular/router';
import { ConnectivityService } from '../core/connectivity.service';
import { GatewayService } from '../core/gateway.service';
import { ListRow, ObjectDataService } from '../core/object-data.service';
import { OutboxService } from '../core/outbox.service';
import { SyncService } from '../core/sync.service';
import { TranslatePipe } from '../i18n/i18n.service';

/** Contacts/addresses linked to a third party (tiers). */
@Component({
  selector: 'dn-related-contacts',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, MatButtonModule, MatCardModule, MatIconModule, MatProgressBarModule, TranslatePipe],
  template: `
    <section class="dn-related">
      <div class="dn-related-head">
        <h2>{{ 'contacts.relatedTitle' | t }}</h2>
        <span class="dn-spacer"></span>
        @if (canCreate()) {
          <a mat-stroked-button [routerLink]="['/contact', 'new']" [queryParams]="{ socid: socId() }">
            <mat-icon>person_add</mat-icon>
            {{ 'contacts.add' | t }}
          </a>
        }
      </div>

      @if (loading()) {
        <mat-progress-bar mode="indeterminate" />
      }

      @if (!loading() && rows().length === 0) {
        <p class="dn-empty">{{ 'contacts.empty' | t }}</p>
      }

      <div class="dn-cards">
        @for (row of rows(); track row.id) {
          <a class="dn-card-link" [routerLink]="['/contact', row.id]">
            <mat-card appearance="outlined" class="dn-card">
              <mat-card-header>
                <div mat-card-avatar class="dn-avatar"><mat-icon>person</mat-icon></div>
                <mat-card-title>{{ titleOf(row) }}</mat-card-title>
                @if (row.data['poste']; as poste) {
                  <mat-card-subtitle>{{ poste }}</mat-card-subtitle>
                }
              </mat-card-header>
              <mat-card-content>
                @if (row.data['email']) {
                  <div class="dn-line"><mat-icon>mail</mat-icon> {{ row.data['email'] }}</div>
                }
                @if (row.data['phone'] || row.data['phone_mobile']) {
                  <div class="dn-line">
                    <mat-icon>call</mat-icon>
                    {{ row.data['phone_mobile'] || row.data['phone'] }}
                  </div>
                }
                @if (placeOf(row); as place) {
                  <div class="dn-line"><mat-icon>place</mat-icon> {{ place }}</div>
                }
              </mat-card-content>
            </mat-card>
          </a>
        }
      </div>
    </section>
  `,
  styles: `
    .dn-related {
      margin-top: 20px;
    }
    .dn-related-head {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 8px;
      h2 {
        font: var(--mat-sys-title-medium);
        margin: 0;
        color: var(--mat-sys-primary);
      }
    }
    .dn-spacer {
      flex: 1 1 auto;
    }
    .dn-empty {
      color: var(--mat-sys-on-surface-variant);
      margin: 8px 0 0;
    }
    .dn-cards {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
      gap: 10px;
    }
    .dn-card-link {
      text-decoration: none;
      color: inherit;
    }
    .dn-card {
      height: 100%;
      cursor: pointer;
      transition: box-shadow 0.15s ease;
      &:hover {
        box-shadow: var(--mat-sys-level2);
      }
    }
    .dn-avatar {
      display: grid;
      place-items: center;
      border-radius: 50%;
      background: color-mix(in srgb, var(--mat-sys-primary) 14%, transparent);
      color: var(--mat-sys-primary);
    }
    .dn-line {
      display: flex;
      align-items: center;
      gap: 6px;
      font: var(--mat-sys-body-medium);
      margin-top: 4px;
      mat-icon {
        font-size: 18px;
        width: 18px;
        height: 18px;
        color: var(--mat-sys-on-surface-variant);
      }
    }
  `,
})
export class RelatedContactsComponent {
  private readonly data = inject(ObjectDataService);
  private readonly gateway = inject(GatewayService);
  private readonly sync = inject(SyncService);
  private readonly outbox = inject(OutboxService);
  private readonly connectivity = inject(ConnectivityService);

  readonly socId = input.required<number | string>();

  readonly rows = signal<ListRow[]>([]);
  readonly loading = signal(false);

  readonly canCreate = () => {
    const r = this.gateway.whoamiData()?.rights?.['contact'];
    return r ? r['creer'] !== false : true;
  };

  constructor() {
    effect(() => {
      const id = this.socId();
      this.sync.dataVersion();
      this.outbox.ops().length;
      this.connectivity.online();
      untracked(() => void this.load(id));
    });
  }

  private async load(socId: number | string): Promise<void> {
    if (socId === null || socId === undefined || socId === '') {
      this.rows.set([]);
      return;
    }
    this.loading.set(true);
    try {
      const page = await this.data.list('contact', {
        page: 0,
        limit: 100,
        search: '',
        sortField: 'lastname',
        sortDir: 'asc',
        fields: ['lastname', 'firstname', 'email', 'phone', 'phone_mobile', 'poste', 'town', 'zip', 'fk_soc', 'statut'],
        filters: [{ field: 'fk_soc', op: 'eq', value: Number(socId) || socId }],
      });
      this.rows.set(page.rows);
    } finally {
      this.loading.set(false);
    }
  }

  titleOf(row: ListRow): string {
    return [row.data['firstname'], row.data['lastname']].filter(Boolean).join(' ') || String(row.id);
  }

  placeOf(row: ListRow): string {
    return [row.data['zip'], row.data['town']].filter(Boolean).join(' ');
  }
}
