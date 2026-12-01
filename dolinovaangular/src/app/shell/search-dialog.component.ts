import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatListModule } from '@angular/material/list';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { Router } from '@angular/router';
import { GatewayService } from '../core/gateway.service';
import { MetaService } from '../core/meta.service';
import { TranslatePipe } from '../i18n/i18n.service';

interface SearchItem {
  id: number;
  label: string;
  ref: string;
  route: string;
}

interface SearchGroup {
  element: string;
  label: string;
  icon: string;
  items: SearchItem[];
}

/** Ctrl+K palette: global search + quick create shortcuts. */
@Component({
  selector: 'dn-search-dialog',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    MatDialogModule,
    MatFormFieldModule,
    MatInputModule,
    MatButtonModule,
    MatIconModule,
    MatListModule,
    MatProgressBarModule,
    TranslatePipe,
  ],
  template: `
    <h2 mat-dialog-title>{{ 'search.title' | t }}</h2>
    <mat-dialog-content>
      <mat-form-field appearance="outline" class="full">
        <mat-label>{{ 'search.placeholder' | t }}</mat-label>
        <input matInput [(ngModel)]="query" (ngModelChange)="onType($event)" autofocus />
        <mat-icon matPrefix>search</mat-icon>
      </mat-form-field>

      @if (loading()) {
        <mat-progress-bar mode="indeterminate" />
      }

      <div class="quick">
        <div class="quick-title">{{ 'search.quickCreate' | t }}</div>
        <div class="quick-row">
          @for (c of quickCreates(); track c.element) {
            <button mat-stroked-button type="button" (click)="go('/' + c.element + '/new')">
              <mat-icon>{{ c.icon || 'add' }}</mat-icon>
              {{ c.label }}
            </button>
          }
        </div>
      </div>

      @for (g of groups(); track g.element) {
        <div class="group">
          <div class="group-title">
            <mat-icon>{{ g.icon }}</mat-icon>
            {{ g.label }}
          </div>
          <mat-nav-list dense>
            @for (it of g.items; track it.id) {
              <a mat-list-item (click)="go(it.route)">
                <span matListItemTitle>{{ it.label }}</span>
                @if (it.ref && it.ref !== it.label) {
                  <span matListItemLine>{{ it.ref }}</span>
                }
              </a>
            }
          </mat-nav-list>
        </div>
      }

      @if (!loading() && query.trim().length >= 2 && groups().length === 0) {
        <p class="empty">{{ 'search.empty' | t }}</p>
      }
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button type="button" mat-dialog-close>{{ 'common.close' | t }}</button>
    </mat-dialog-actions>
  `,
  styles: `
    .full {
      width: 100%;
    }
    .quick {
      margin-bottom: 12px;
    }
    .quick-title,
    .group-title {
      display: flex;
      align-items: center;
      gap: 6px;
      font: var(--mat-sys-title-small);
      margin: 8px 0;
    }
    .quick-row {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .empty {
      color: var(--mat-sys-on-surface-variant);
      text-align: center;
    }
    mat-dialog-content {
      min-width: min(520px, 90vw);
      max-height: 70vh;
    }
  `,
})
export class SearchDialogComponent {
  private readonly gateway = inject(GatewayService);
  private readonly meta = inject(MetaService);
  private readonly router = inject(Router);
  private readonly dialogRef = inject(MatDialogRef<SearchDialogComponent>);
  readonly data = inject(MAT_DIALOG_DATA, { optional: true }) as { q?: string } | null;

  query = this.data?.q ?? '';
  readonly loading = signal(false);
  readonly groups = signal<SearchGroup[]>([]);
  private timer: ReturnType<typeof setTimeout> | null = null;

  readonly quickCreates = signal(
    (this.meta.catalog()?.objects ?? [])
      .filter((o) => !o.document || ['propal', 'commande', 'facture', 'product', 'societe', 'contact', 'action'].includes(o.element))
      .slice(0, 8)
      .map((o) => ({ element: o.element, label: o.label, icon: o.icon })),
  );

  constructor() {
    if (this.query.trim().length >= 2) {
      void this.search(this.query);
    }
  }

  onType(value: string): void {
    this.query = value;
    if (this.timer) {
      clearTimeout(this.timer);
    }
    this.timer = setTimeout(() => void this.search(value), 250);
  }

  async search(q: string): Promise<void> {
    const term = q.trim();
    if (term.length < 2) {
      this.groups.set([]);
      return;
    }
    this.loading.set(true);
    try {
      const env = await this.gateway.call<{ groups: SearchGroup[] }>({
        action: 'search.query',
        params: { q: term, limit: 8 },
      });
      if (env.ok && env.data) {
        this.groups.set(env.data.groups ?? []);
      }
    } finally {
      this.loading.set(false);
    }
  }

  go(route: string): void {
    this.dialogRef.close();
    void this.router.navigateByUrl(route);
  }
}
