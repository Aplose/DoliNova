import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { MatTableModule } from '@angular/material/table';
import { GatewayService } from '../../core/gateway.service';
import { MetaService } from '../../core/meta.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

interface ExtraItem {
  name: string;
  label: string;
  type: string;
  size?: string;
  pos: number;
  required: boolean;
  unique: boolean;
  list: string;
  help?: string;
  default?: string;
}

@Component({
  selector: 'dn-param-extrafields',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    MatButtonModule,
    MatCheckboxModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatIconModule,
    MatProgressBarModule,
    MatSnackBarModule,
    MatTableModule,
    TranslatePipe,
  ],
  template: `
    <h2>{{ 'param.extrafields' | t }}</h2>
    <p class="dn-hint">{{ 'param.extrafields.hint' | t }}</p>
    <div class="toolbar">
      <mat-form-field appearance="outline">
        <mat-label>{{ 'param.ecrans.element' | t }}</mat-label>
        <mat-select [(ngModel)]="element" (ngModelChange)="reload()">
          @for (el of elements(); track el) {
            <mat-option [value]="el">{{ el }}</mat-option>
          }
        </mat-select>
      </mat-form-field>
      <button mat-flat-button color="primary" type="button" (click)="startCreate()">
        <mat-icon>add</mat-icon>
        {{ 'param.extrafields.new' | t }}
      </button>
    </div>
    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }
    @if (editing()) {
      <form class="dn-form" (ngSubmit)="save()">
        <h3>{{ form.name && !isNew() ? form.name : ('param.extrafields.new' | t) }}</h3>
        <mat-form-field appearance="outline">
          <mat-label>{{ 'param.extrafields.name' | t }}</mat-label>
          <input matInput [(ngModel)]="form.name" name="name" [disabled]="!isNew()" required />
        </mat-form-field>
        <mat-form-field appearance="outline">
          <mat-label>{{ 'param.extrafields.label' | t }}</mat-label>
          <input matInput [(ngModel)]="form.label" name="label" required />
        </mat-form-field>
        <mat-form-field appearance="outline">
          <mat-label>{{ 'param.extrafields.type' | t }}</mat-label>
          <mat-select [(ngModel)]="form.type" name="type" [disabled]="!isNew()">
            @for (t of allowedTypes(); track t) {
              <mat-option [value]="t">{{ t }}</mat-option>
            }
          </mat-select>
        </mat-form-field>
        <mat-form-field appearance="outline">
          <mat-label>{{ 'param.extrafields.size' | t }}</mat-label>
          <input matInput [(ngModel)]="form.size" name="size" />
        </mat-form-field>
        <mat-form-field appearance="outline">
          <mat-label>{{ 'param.extrafields.pos' | t }}</mat-label>
          <input matInput type="number" [(ngModel)]="form.pos" name="pos" />
        </mat-form-field>
        <mat-form-field appearance="outline">
          <mat-label>{{ 'param.extrafields.list' | t }}</mat-label>
          <input matInput [(ngModel)]="form.list" name="list" />
        </mat-form-field>
        @if (form.type === 'select' || form.type === 'sellist') {
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.extrafields.options' | t }}</mat-label>
            <textarea matInput rows="3" [(ngModel)]="form.options" name="options"></textarea>
          </mat-form-field>
        }
        <mat-checkbox [(ngModel)]="form.required" name="required">{{ 'param.ecrans.required' | t }}</mat-checkbox>
        <mat-checkbox [(ngModel)]="form.unique" name="unique">{{ 'param.extrafields.unique' | t }}</mat-checkbox>
        <div class="actions">
          <button mat-flat-button color="primary" type="submit" [disabled]="busy()">{{ 'common.save' | t }}</button>
          <button mat-button type="button" (click)="editing.set(false)">{{ 'common.cancel' | t }}</button>
        </div>
      </form>
    }
    <table mat-table [dataSource]="items()" class="table">
      <ng-container matColumnDef="name">
        <th mat-header-cell *matHeaderCellDef>{{ 'param.extrafields.name' | t }}</th>
        <td mat-cell *matCellDef="let r">
          <strong>{{ r.label }}</strong>
          <small>{{ r.name }} · {{ r.type }}</small>
        </td>
      </ng-container>
      <ng-container matColumnDef="pos">
        <th mat-header-cell *matHeaderCellDef>{{ 'param.extrafields.pos' | t }}</th>
        <td mat-cell *matCellDef="let r">{{ r.pos }}</td>
      </ng-container>
      <ng-container matColumnDef="actions">
        <th mat-header-cell *matHeaderCellDef></th>
        <td mat-cell *matCellDef="let r">
          <button mat-icon-button type="button" (click)="startEdit(r)"><mat-icon>edit</mat-icon></button>
          <button mat-icon-button type="button" color="warn" (click)="remove(r)"><mat-icon>delete</mat-icon></button>
        </td>
      </ng-container>
      <tr mat-header-row *matHeaderRowDef="cols"></tr>
      <tr mat-row *matRowDef="let row; columns: cols"></tr>
    </table>
  `,
  styles: `
    .dn-hint {
      color: var(--mat-sys-on-surface-variant);
    }
    .toolbar {
      display: flex;
      gap: 12px;
      flex-wrap: wrap;
      align-items: center;
    }
    .dn-form {
      display: flex;
      flex-direction: column;
      gap: 8px;
      max-width: 520px;
      margin: 12px 0;
      padding: 12px;
      border: 1px solid color-mix(in srgb, var(--mat-sys-outline) 35%, transparent);
      border-radius: 12px;
    }
    .full {
      width: 100%;
    }
    .actions {
      display: flex;
      gap: 8px;
    }
    .table {
      width: 100%;
      margin-top: 12px;
    }
    td small {
      display: block;
      opacity: 0.7;
    }
  `,
})
export class ParamExtrafieldsComponent {
  private readonly gateway = inject(GatewayService);
  private readonly meta = inject(MetaService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly cols = ['name', 'pos', 'actions'];
  readonly loading = signal(false);
  readonly busy = signal(false);
  readonly editing = signal(false);
  readonly isNew = signal(true);
  readonly items = signal<ExtraItem[]>([]);
  readonly allowedTypes = signal<string[]>(['varchar', 'text', 'int', 'double', 'boolean', 'date', 'datetime', 'select']);
  readonly elements = signal<string[]>(['societe']);
  element = 'societe';

  form = {
    name: '',
    label: '',
    type: 'varchar',
    size: '255',
    pos: 100,
    list: '1',
    required: false,
    unique: false,
    options: '',
  };

  constructor() {
    const fromCatalog = (this.meta.catalog()?.objects ?? []).map((o) => o.element);
    this.elements.set(fromCatalog.length ? fromCatalog : ['societe', 'contact']);
    this.element = this.elements()[0];
    void this.reload();
  }

  startCreate(): void {
    this.isNew.set(true);
    this.form = {
      name: '',
      label: '',
      type: 'varchar',
      size: '255',
      pos: 100,
      list: '1',
      required: false,
      unique: false,
      options: '',
    };
    this.editing.set(true);
  }

  startEdit(r: ExtraItem): void {
    this.isNew.set(false);
    this.form = {
      name: r.name,
      label: r.label,
      type: r.type,
      size: r.size || '',
      pos: r.pos,
      list: r.list || '1',
      required: !!r.required,
      unique: !!r.unique,
      options: '',
    };
    this.editing.set(true);
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    this.editing.set(false);
    try {
      const env = await this.gateway.call<{ items: ExtraItem[]; allowedTypes: string[] }>({
        action: 'extrafield.list',
        params: { element: this.element },
      });
      if (!env.ok || !env.data) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.items.set(env.data.items ?? []);
      if (env.data.allowedTypes?.length) {
        this.allowedTypes.set(env.data.allowedTypes);
      }
    } finally {
      this.loading.set(false);
    }
  }

  async save(): Promise<void> {
    this.busy.set(true);
    try {
      const action = this.isNew() ? 'extrafield.create' : 'extrafield.update';
      const env = await this.gateway.call({
        action,
        params: {
          element: this.element,
          name: this.form.name,
          label: this.form.label,
          type: this.form.type,
          size: this.form.size,
          pos: this.form.pos,
          list: this.form.list,
          required: this.form.required,
          unique: this.form.unique,
          options: this.form.options,
        },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4500 });
        return;
      }
      this.meta.invalidateSchemas();
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2000 });
      await this.reload();
    } finally {
      this.busy.set(false);
    }
  }

  async remove(r: ExtraItem): Promise<void> {
    if (!confirm(this.i18n.t('param.extrafields.confirmDelete', { name: r.name }))) {
      return;
    }
    this.busy.set(true);
    try {
      const env = await this.gateway.call({
        action: 'extrafield.delete',
        params: { element: this.element, name: r.name },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4500 });
        return;
      }
      this.meta.invalidateSchemas();
      await this.reload();
    } finally {
      this.busy.set(false);
    }
  }
}
