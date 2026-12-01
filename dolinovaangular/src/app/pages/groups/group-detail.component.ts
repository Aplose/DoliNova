import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { MatTabsModule } from '@angular/material/tabs';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { GroupAdminService } from '../../core/group-admin.service';
import { AdminGroup, AdminUser } from '../../core/models';
import { PermMatrixPayload, PermsAdminService } from '../../core/perms-admin.service';
import { UserAdminService } from '../../core/user-admin.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';
import { PermToggleEvent, PermsMatrixComponent } from '../../ui/perms-matrix.component';

@Component({
  selector: 'dn-group-detail',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    RouterLink,
    MatTabsModule,
    MatFormFieldModule,
    MatInputModule,
    MatButtonModule,
    MatIconModule,
    MatSelectModule,
    MatProgressBarModule,
    MatSnackBarModule,
    PermsMatrixComponent,
    TranslatePipe,
  ],
  template: `
    <div class="dn-head">
      <a mat-icon-button routerLink="/groups"><mat-icon>arrow_back</mat-icon></a>
      <h1>{{ isNew() ? ('groups.new' | t) : group()?.label || ('groups.title' | t) }}</h1>
    </div>
    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }
    <mat-tab-group animationDuration="0ms">
      <mat-tab [label]="'groups.tab.profile' | t">
        <div class="dn-pane">
          <mat-form-field appearance="outline">
            <mat-label>{{ 'groups.label' | t }}</mat-label>
            <input matInput [(ngModel)]="form.label" />
          </mat-form-field>
          <mat-form-field appearance="outline">
            <mat-label>{{ 'groups.note' | t }}</mat-label>
            <textarea matInput rows="3" [(ngModel)]="form.note"></textarea>
          </mat-form-field>
          <div class="dn-actions">
            <button mat-flat-button color="primary" type="button" [disabled]="busy()" (click)="saveProfile()">
              {{ 'common.save' | t }}
            </button>
            @if (!isNew()) {
              <button mat-button color="warn" type="button" [disabled]="busy()" (click)="remove()">
                {{ 'common.delete' | t }}
              </button>
            }
          </div>
        </div>
      </mat-tab>
      @if (!isNew()) {
        <mat-tab [label]="'groups.tab.members' | t">
          <div class="dn-pane">
            <mat-form-field appearance="outline" class="full">
              <mat-label>{{ 'groups.members' | t }}</mat-label>
              <mat-select multiple [(ngModel)]="selectedUserIds">
                @for (u of allUsers(); track u.id) {
                  <mat-option [value]="u.id">{{ u.label }} ({{ u.login }})</mat-option>
                }
              </mat-select>
            </mat-form-field>
            <button mat-flat-button color="primary" type="button" [disabled]="busy()" (click)="saveMembers()">
              {{ 'common.save' | t }}
            </button>
          </div>
        </mat-tab>
        <mat-tab [label]="'groups.tab.perms' | t">
          <div class="dn-pane wide">
            <dn-perms-matrix
              [modules]="matrix()?.modules ?? []"
              [rights]="matrix()?.rights ?? []"
              [canWrite]="!!matrix()?.canWrite"
              [busy]="busy()"
              (toggle)="onPermToggle($event)"
            />
          </div>
        </mat-tab>
      }
    </mat-tab-group>
  `,
  styles: `
    .dn-head {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 8px;
      h1 {
        margin: 0;
        font: var(--mat-sys-headline-small);
      }
    }
    .dn-pane {
      display: flex;
      flex-direction: column;
      gap: 12px;
      max-width: 560px;
      padding: 16px 0;
      &.wide {
        max-width: 900px;
      }
    }
    .dn-actions {
      display: flex;
      gap: 8px;
    }
    .full {
      width: 100%;
    }
  `,
})
export class GroupDetailComponent {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly groups = inject(GroupAdminService);
  private readonly users = inject(UserAdminService);
  private readonly perms = inject(PermsAdminService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly group = signal<AdminGroup | null>(null);
  readonly allUsers = signal<AdminUser[]>([]);
  readonly matrix = signal<PermMatrixPayload | null>(null);
  readonly isNew = computed(() => this.route.snapshot.data['mode'] === 'new' || this.route.snapshot.paramMap.get('id') === 'new');

  form = { label: '', note: '' };
  selectedUserIds: number[] = [];

  constructor() {
    void this.bootstrap();
  }

  private async bootstrap(): Promise<void> {
    this.loading.set(true);
    try {
      const uEnv = await this.users.list({ limit: 100 });
      if (uEnv.ok && uEnv.data) {
        this.allUsers.set(uEnv.data.items ?? []);
      }
      if (this.isNew()) {
        return;
      }
      await this.loadGroup(Number(this.route.snapshot.paramMap.get('id')));
    } finally {
      this.loading.set(false);
    }
  }

  private async loadGroup(id: number): Promise<void> {
    const env = await this.groups.get(id);
    if (!env.ok || !env.data?.group) {
      this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
      return;
    }
    const g = env.data.group;
    this.group.set(g);
    this.form = { label: g.label, note: g.note || '' };
    this.selectedUserIds = (g.members ?? []).map((m) => m.id);
    const m = await this.perms.groupGet(id);
    if (m.ok && m.data) {
      this.matrix.set(m.data);
    }
  }

  async saveProfile(): Promise<void> {
    this.busy.set(true);
    try {
      if (this.isNew()) {
        const env = await this.groups.create({ ...this.form });
        if (!env.ok || !env.data?.group) {
          this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
          return;
        }
        this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
        await this.router.navigate(['/groups', env.data.group.id]);
        return;
      }
      const id = this.group()!.id;
      const env = await this.groups.update(id, { ...this.form });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
      await this.loadGroup(id);
    } finally {
      this.busy.set(false);
    }
  }

  async saveMembers(): Promise<void> {
    const id = this.group()?.id;
    if (!id) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.groups.setMembers(id, this.selectedUserIds);
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
      await this.loadGroup(id);
    } finally {
      this.busy.set(false);
    }
  }

  async remove(): Promise<void> {
    const g = this.group();
    if (!g || !confirm(this.i18n.t('groups.confirmDelete'))) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.groups.delete(g.id);
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      await this.router.navigateByUrl('/groups');
    } finally {
      this.busy.set(false);
    }
  }

  async onPermToggle(ev: PermToggleEvent): Promise<void> {
    const id = this.group()?.id;
    if (!id) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.perms.groupSet(id, {
        grant: ev.grant,
        rightId: ev.rightId || undefined,
        module: ev.module,
      });
      if (!env.ok || !env.data) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.matrix.set(env.data);
    } finally {
      this.busy.set(false);
    }
  }
}
