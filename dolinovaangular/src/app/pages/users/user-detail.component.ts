import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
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
  selector: 'dn-user-detail',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    RouterLink,
    MatTabsModule,
    MatFormFieldModule,
    MatInputModule,
    MatButtonModule,
    MatIconModule,
    MatCheckboxModule,
    MatSelectModule,
    MatProgressBarModule,
    MatSnackBarModule,
    PermsMatrixComponent,
    TranslatePipe,
  ],
  template: `
    <div class="dn-head">
      <a mat-icon-button routerLink="/users"><mat-icon>arrow_back</mat-icon></a>
      <h1>{{ isNew() ? ('users.new' | t) : user()?.label || ('users.title' | t) }}</h1>
    </div>
    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }
    <mat-tab-group animationDuration="0ms" [selectedIndex]="tab()" (selectedIndexChange)="tab.set($event)">
      <mat-tab [label]="'users.tab.profile' | t">
        <div class="dn-pane">
          <mat-form-field appearance="outline">
            <mat-label>{{ 'users.login' | t }}</mat-label>
            <input matInput [(ngModel)]="form.login" [disabled]="!isNew()" />
          </mat-form-field>
          <mat-form-field appearance="outline">
            <mat-label>{{ 'users.lastname' | t }}</mat-label>
            <input matInput [(ngModel)]="form.lastname" />
          </mat-form-field>
          <mat-form-field appearance="outline">
            <mat-label>{{ 'users.firstname' | t }}</mat-label>
            <input matInput [(ngModel)]="form.firstname" />
          </mat-form-field>
          <mat-form-field appearance="outline">
            <mat-label>{{ 'users.email' | t }}</mat-label>
            <input matInput type="email" [(ngModel)]="form.email" />
          </mat-form-field>
          <mat-form-field appearance="outline">
            <mat-label>{{ 'users.job' | t }}</mat-label>
            <input matInput [(ngModel)]="form.job" />
          </mat-form-field>
          <mat-checkbox [(ngModel)]="form.admin">{{ 'users.admin' | t }}</mat-checkbox>
          <mat-checkbox [(ngModel)]="form.employee">{{ 'users.employee' | t }}</mat-checkbox>
          <div class="dn-actions">
            <button mat-flat-button color="primary" type="button" [disabled]="busy()" (click)="saveProfile()">
              {{ 'common.save' | t }}
            </button>
            @if (!isNew()) {
              <button mat-stroked-button type="button" [disabled]="busy()" (click)="toggleStatus()">
                {{ user()?.status ? ('users.disable' | t) : ('users.enable' | t) }}
              </button>
              <button mat-button color="warn" type="button" [disabled]="busy()" (click)="remove()">
                {{ 'common.delete' | t }}
              </button>
            }
          </div>
        </div>
      </mat-tab>
      @if (!isNew()) {
        <mat-tab [label]="'users.tab.groups' | t">
          <div class="dn-pane">
            <mat-form-field appearance="outline" class="full">
              <mat-label>{{ 'users.groups' | t }}</mat-label>
              <mat-select multiple [(ngModel)]="selectedGroupIds">
                @for (g of allGroups(); track g.id) {
                  <mat-option [value]="g.id">{{ g.label }}</mat-option>
                }
              </mat-select>
            </mat-form-field>
            <button mat-flat-button color="primary" type="button" [disabled]="busy()" (click)="saveGroups()">
              {{ 'common.save' | t }}
            </button>
          </div>
        </mat-tab>
        <mat-tab [label]="'users.tab.perms' | t">
          <div class="dn-pane">
            <dn-perms-matrix
              [modules]="matrix()?.modules ?? []"
              [rights]="matrix()?.rights ?? []"
              [canWrite]="!!matrix()?.canWrite"
              [busy]="busy()"
              (toggle)="onPermToggle($event)"
            />
          </div>
        </mat-tab>
        <mat-tab [label]="'users.tab.password' | t">
          <div class="dn-pane">
            <mat-form-field appearance="outline">
              <mat-label>{{ 'users.password' | t }}</mat-label>
              <input matInput type="password" autocomplete="new-password" [(ngModel)]="password" />
            </mat-form-field>
            <mat-form-field appearance="outline">
              <mat-label>{{ 'users.passwordConfirm' | t }}</mat-label>
              <input matInput type="password" autocomplete="new-password" [(ngModel)]="password2" />
            </mat-form-field>
            <button mat-flat-button color="primary" type="button" [disabled]="busy()" (click)="savePassword()">
              {{ 'users.setPassword' | t }}
            </button>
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
    }
    .dn-actions {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
    }
    .full {
      width: 100%;
    }
  `,
})
export class UserDetailComponent {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly users = inject(UserAdminService);
  private readonly groups = inject(GroupAdminService);
  private readonly perms = inject(PermsAdminService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly user = signal<AdminUser | null>(null);
  readonly allGroups = signal<AdminGroup[]>([]);
  readonly matrix = signal<PermMatrixPayload | null>(null);
  readonly tab = signal(0);
  readonly isNew = computed(() => this.route.snapshot.data['mode'] === 'new' || this.route.snapshot.paramMap.get('id') === 'new');

  form = {
    login: '',
    lastname: '',
    firstname: '',
    email: '',
    job: '',
    admin: false,
    employee: true,
  };
  selectedGroupIds: number[] = [];
  password = '';
  password2 = '';

  constructor() {
    void this.bootstrap();
  }

  private async bootstrap(): Promise<void> {
    this.loading.set(true);
    try {
      const gEnv = await this.groups.list();
      if (gEnv.ok && gEnv.data) {
        this.allGroups.set(gEnv.data.items ?? []);
      }
      if (this.isNew()) {
        return;
      }
      const id = Number(this.route.snapshot.paramMap.get('id'));
      await this.loadUser(id);
    } finally {
      this.loading.set(false);
    }
  }

  private async loadUser(id: number): Promise<void> {
    const env = await this.users.get(id);
    if (!env.ok || !env.data?.user) {
      this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
      return;
    }
    const u = env.data.user;
    this.user.set(u);
    this.form = {
      login: u.login,
      lastname: u.lastname || '',
      firstname: u.firstname || '',
      email: u.email || '',
      job: u.job || '',
      admin: !!u.admin,
      employee: u.employee !== false,
    };
    this.selectedGroupIds = (u.groups ?? []).map((g) => g.id);
    const m = await this.perms.userGet(id);
    if (m.ok && m.data) {
      this.matrix.set(m.data);
    }
  }

  async saveProfile(): Promise<void> {
    this.busy.set(true);
    try {
      if (this.isNew()) {
        const env = await this.users.create({ ...this.form });
        if (!env.ok || !env.data?.user) {
          this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
          return;
        }
        this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
        await this.router.navigate(['/users', env.data.user.id]);
        return;
      }
      const id = this.user()!.id;
      const env = await this.users.update(id, { ...this.form });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
      await this.loadUser(id);
    } finally {
      this.busy.set(false);
    }
  }

  async saveGroups(): Promise<void> {
    const id = this.user()?.id;
    if (!id) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.users.setGroups(id, this.selectedGroupIds);
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
      await this.loadUser(id);
    } finally {
      this.busy.set(false);
    }
  }

  async savePassword(): Promise<void> {
    const id = this.user()?.id;
    if (!id) {
      return;
    }
    if (!this.password || this.password !== this.password2) {
      this.snack.open(this.i18n.t('users.passwordMismatch'), undefined, { duration: 3500 });
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.users.setPassword(id, this.password);
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.password = '';
      this.password2 = '';
      this.snack.open(this.i18n.t('users.passwordSet'), undefined, { duration: 2500 });
    } finally {
      this.busy.set(false);
    }
  }

  async toggleStatus(): Promise<void> {
    const u = this.user();
    if (!u) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.users.setStatus(u.id, u.status ? 0 : 1);
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      await this.loadUser(u.id);
    } finally {
      this.busy.set(false);
    }
  }

  async remove(): Promise<void> {
    const u = this.user();
    if (!u || !confirm(this.i18n.t('users.confirmDelete'))) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.users.delete(u.id);
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      await this.router.navigateByUrl('/users');
    } finally {
      this.busy.set(false);
    }
  }

  async onPermToggle(ev: PermToggleEvent): Promise<void> {
    const id = this.user()?.id;
    if (!id) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.perms.userSet(id, {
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
