import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatChipsModule } from '@angular/material/chips';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatPaginatorModule, PageEvent } from '@angular/material/paginator';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { RouterLink } from '@angular/router';
import { AdminUser } from '../../core/models';
import { UserAdminService } from '../../core/user-admin.service';
import { TranslatePipe } from '../../i18n/i18n.service';

@Component({
  selector: 'dn-user-list',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    RouterLink,
    MatCardModule,
    MatButtonModule,
    MatIconModule,
    MatFormFieldModule,
    MatInputModule,
    MatChipsModule,
    MatPaginatorModule,
    MatProgressBarModule,
    TranslatePipe,
  ],
  template: `
    <div class="dn-list-head">
      <h1>{{ 'users.title' | t }}</h1>
      <span class="dn-spacer"></span>
      <a mat-flat-button color="primary" routerLink="/users/new">
        <mat-icon>person_add</mat-icon>
        {{ 'common.new' | t }}
      </a>
    </div>
    <mat-form-field appearance="outline" class="dn-search subscript-hidden">
      <mat-label>{{ 'common.search' | t }}</mat-label>
      <mat-icon matPrefix>search</mat-icon>
      <input matInput type="search" [ngModel]="search()" (ngModelChange)="onSearch($event)" />
    </mat-form-field>
    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }
    <div class="dn-cards">
      @for (u of items(); track u.id) {
        <a class="dn-card" [routerLink]="['/users', u.id]">
          <mat-card appearance="outlined">
            <mat-card-header>
              <div mat-card-avatar class="dn-avatar"><mat-icon>person</mat-icon></div>
              <mat-card-title>{{ u.label }}</mat-card-title>
              <mat-card-subtitle>{{ u.login }}</mat-card-subtitle>
            </mat-card-header>
            <mat-card-content>
              @if (u.email) {
                <div class="dn-line"><mat-icon>mail</mat-icon> {{ u.email }}</div>
              }
              <div class="dn-chips">
                @if (u.admin) {
                  <mat-chip>{{ 'users.admin' | t }}</mat-chip>
                }
                <mat-chip [class.off]="u.status === 0">{{
                  u.status ? ('users.active' | t) : ('users.inactive' | t)
                }}</mat-chip>
              </div>
            </mat-card-content>
          </mat-card>
        </a>
      }
    </div>
    @if (!loading() && items().length === 0) {
      <p class="dn-empty">{{ 'users.empty' | t }}</p>
    }
    <mat-paginator
      [length]="total()"
      [pageIndex]="page()"
      [pageSize]="limit()"
      [pageSizeOptions]="[12, 24, 48]"
      (page)="onPage($event)"
    />
  `,
  styles: `
    .dn-list-head {
      display: flex;
      align-items: center;
      gap: 12px;
      margin-bottom: 12px;
      h1 {
        margin: 0;
        font: var(--mat-sys-headline-small);
      }
    }
    .dn-spacer {
      flex: 1;
    }
    .dn-search {
      width: min(420px, 100%);
      margin-bottom: 12px;
    }
    .dn-cards {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
      gap: 12px;
    }
    .dn-card {
      text-decoration: none;
      color: inherit;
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
      margin-top: 4px;
      mat-icon {
        font-size: 18px;
        width: 18px;
        height: 18px;
      }
    }
    .dn-chips {
      display: flex;
      flex-wrap: wrap;
      gap: 6px;
      margin-top: 8px;
    }
    .off {
      opacity: 0.7;
    }
    .dn-empty {
      color: var(--mat-sys-on-surface-variant);
    }
  `,
})
export class UserListComponent {
  private readonly users = inject(UserAdminService);

  readonly items = signal<AdminUser[]>([]);
  readonly total = signal(0);
  readonly page = signal(0);
  readonly limit = signal(24);
  readonly search = signal('');
  readonly loading = signal(false);
  private timer: ReturnType<typeof setTimeout> | null = null;

  constructor() {
    void this.reload();
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    try {
      const env = await this.users.list({
        search: this.search(),
        page: this.page(),
        limit: this.limit(),
      });
      if (env.ok && env.data) {
        this.items.set(env.data.items ?? []);
        this.total.set(env.data.total ?? 0);
      }
    } finally {
      this.loading.set(false);
    }
  }

  onSearch(v: string): void {
    if (this.timer) {
      clearTimeout(this.timer);
    }
    this.timer = setTimeout(() => {
      this.search.set(v);
      this.page.set(0);
      void this.reload();
    }, 300);
  }

  onPage(e: PageEvent): void {
    this.page.set(e.pageIndex);
    this.limit.set(e.pageSize);
    void this.reload();
  }
}
