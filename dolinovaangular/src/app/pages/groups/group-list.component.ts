import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { RouterLink } from '@angular/router';
import { GroupAdminService } from '../../core/group-admin.service';
import { AdminGroup } from '../../core/models';
import { TranslatePipe } from '../../i18n/i18n.service';

@Component({
  selector: 'dn-group-list',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    RouterLink,
    MatCardModule,
    MatButtonModule,
    MatIconModule,
    MatFormFieldModule,
    MatInputModule,
    MatProgressBarModule,
    TranslatePipe,
  ],
  template: `
    <div class="dn-list-head">
      <h1>{{ 'groups.title' | t }}</h1>
      <span class="dn-spacer"></span>
      <a mat-flat-button color="primary" routerLink="/groups/new">
        <mat-icon>group_add</mat-icon>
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
      @for (g of items(); track g.id) {
        <a class="dn-card" [routerLink]="['/groups', g.id]">
          <mat-card appearance="outlined">
            <mat-card-header>
              <div mat-card-avatar class="dn-avatar"><mat-icon>group</mat-icon></div>
              <mat-card-title>{{ g.label }}</mat-card-title>
              <mat-card-subtitle>{{ 'groups.membersCount' | t: { n: g.memberCount ?? 0 } }}</mat-card-subtitle>
            </mat-card-header>
            @if (g.note) {
              <mat-card-content>
                <p>{{ g.note }}</p>
              </mat-card-content>
            }
          </mat-card>
        </a>
      }
    </div>
    @if (!loading() && items().length === 0) {
      <p class="dn-empty">{{ 'groups.empty' | t }}</p>
    }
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
      background: color-mix(in srgb, #6a1b9a 14%, transparent);
      color: #6a1b9a;
    }
    .dn-empty {
      color: var(--mat-sys-on-surface-variant);
    }
  `,
})
export class GroupListComponent {
  private readonly groups = inject(GroupAdminService);
  readonly items = signal<AdminGroup[]>([]);
  readonly search = signal('');
  readonly loading = signal(false);
  private timer: ReturnType<typeof setTimeout> | null = null;

  constructor() {
    void this.reload();
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    try {
      const env = await this.groups.list({ search: this.search() });
      if (env.ok && env.data) {
        this.items.set(env.data.items ?? []);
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
      void this.reload();
    }, 300);
  }
}
