import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { MatTableModule } from '@angular/material/table';
import { MatTooltipModule } from '@angular/material/tooltip';
import { AdminAjaxService } from '../../core/admin-ajax.service';
import { MetaService } from '../../core/meta.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

interface BaseField {
  key: string;
  label: string;
  source: string;
  type: string;
  required: boolean;
  readonly: boolean;
  noteditable?: boolean;
  position: number;
  section: string;
  contexts: Record<string, boolean>;
}

type LayoutContext = 'list' | 'card' | 'create' | 'edit' | 'mobile-list' | 'mobile-card';

interface FieldOverride {
  used: boolean;
  required: boolean;
  readonly: boolean;
  position: number;
  section: string;
  contexts: Record<LayoutContext, boolean>;
}

const CONTEXTS = ['list', 'card', 'create', 'edit', 'mobile-list', 'mobile-card'] as const;

@Component({
  selector: 'dn-param-ecrans',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    MatCardModule,
    MatButtonModule,
    MatCheckboxModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatSnackBarModule,
    MatTableModule,
    MatTooltipModule,
    TranslatePipe,
  ],
  template: `
    <mat-card>
      <mat-card-content>
        <div class="toolbar">
          <mat-form-field appearance="outline">
            <mat-label>{{ 'param.ecrans.element' | t }}</mat-label>
            <mat-select [(ngModel)]="element" (ngModelChange)="load()">
              @for (el of elements(); track el) {
                <mat-option [value]="el">{{ el }}</mat-option>
              }
            </mat-select>
          </mat-form-field>
          <button mat-flat-button color="primary" type="button" [disabled]="busy()" (click)="save()">
            {{ 'common.save' | t }}
          </button>
        </div>
        <p class="hint">{{ 'param.ecrans.hint' | t }}</p>

        <table mat-table [dataSource]="rows()" class="table">
          <ng-container matColumnDef="label">
            <th mat-header-cell *matHeaderCellDef>{{ 'param.ecrans.field' | t }}</th>
            <td mat-cell *matCellDef="let r">
              <strong>{{ r.label }}</strong>
              <small>{{ r.key }} · {{ r.source }}</small>
            </td>
          </ng-container>
          <ng-container matColumnDef="used">
            <th mat-header-cell *matHeaderCellDef>{{ 'param.ecrans.used' | t }}</th>
            <td mat-cell *matCellDef="let r">
              <mat-checkbox
                [(ngModel)]="r.ov.used"
                [disabled]="r.baseRequired"
                [matTooltip]="r.baseRequired ? ('param.ecrans.requiredLocked' | t) : ''"
              ></mat-checkbox>
            </td>
          </ng-container>
          @for (ctx of contexts; track ctx) {
            <ng-container [matColumnDef]="'ctx_' + ctx">
              <th mat-header-cell *matHeaderCellDef>{{ ('param.ecrans.ctx.' + ctx) | t }}</th>
              <td mat-cell *matCellDef="let r">
                <mat-checkbox
                  [(ngModel)]="r.ov.contexts[ctx]"
                  [disabled]="!r.ov.used || (r.baseRequired && (ctx === 'create' || ctx === 'edit'))"
                  [matTooltip]="
                    r.baseRequired && (ctx === 'create' || ctx === 'edit') ? ('param.ecrans.requiredLocked' | t) : ''
                  "
                ></mat-checkbox>
              </td>
            </ng-container>
          }
          <ng-container matColumnDef="required">
            <th mat-header-cell *matHeaderCellDef>{{ 'param.ecrans.required' | t }}</th>
            <td mat-cell *matCellDef="let r">
              <mat-checkbox
                [(ngModel)]="r.ov.required"
                [disabled]="r.baseRequired || !r.ov.used"
                [matTooltip]="r.baseRequired ? ('param.ecrans.requiredLocked' | t) : ''"
              ></mat-checkbox>
            </td>
          </ng-container>
          <ng-container matColumnDef="readonly">
            <th mat-header-cell *matHeaderCellDef>{{ 'param.ecrans.readonly' | t }}</th>
            <td mat-cell *matCellDef="let r">
              <mat-checkbox [(ngModel)]="r.ov.readonly" [disabled]="r.noteditable || !r.ov.used"></mat-checkbox>
            </td>
          </ng-container>
          <ng-container matColumnDef="position">
            <th mat-header-cell *matHeaderCellDef>{{ 'param.ecrans.position' | t }}</th>
            <td mat-cell *matCellDef="let r">
              <input class="pos" type="number" [(ngModel)]="r.ov.position" [disabled]="!r.ov.used" />
            </td>
          </ng-container>
          <ng-container matColumnDef="section">
            <th mat-header-cell *matHeaderCellDef>{{ 'param.ecrans.section' | t }}</th>
            <td mat-cell *matCellDef="let r">
              <select [(ngModel)]="r.ov.section" [disabled]="!r.ov.used">
                @for (s of sections(); track s.key) {
                  <option [value]="s.key">{{ s.label }}</option>
                }
              </select>
            </td>
          </ng-container>

          <tr mat-header-row *matHeaderRowDef="displayedColumns"></tr>
          <tr mat-row *matRowDef="let row; columns: displayedColumns"></tr>
        </table>
      </mat-card-content>
    </mat-card>
  `,
  styles: `
    .toolbar {
      display: flex;
      flex-wrap: wrap;
      gap: 12px;
      align-items: center;
      margin-bottom: 8px;
    }
    .hint {
      color: var(--mat-sys-on-surface-variant);
      font-size: 0.9rem;
    }
    .table {
      width: 100%;
    }
    td small {
      display: block;
      opacity: 0.7;
    }
    .pos {
      width: 72px;
    }
  `,
})
export class ParamEcransComponent implements OnInit {
  private readonly ajax = inject(AdminAjaxService);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  private readonly meta = inject(MetaService);

  readonly contexts = CONTEXTS;
  readonly displayedColumns = [
    'label',
    'used',
    'ctx_list',
    'ctx_card',
    'ctx_create',
    'ctx_edit',
    'ctx_mobile-list',
    'ctx_mobile-card',
    'required',
    'readonly',
    'position',
    'section',
  ];

  element = 'societe';
  readonly elements = signal<string[]>(['societe']);
  readonly busy = signal(false);
  readonly rows = signal<
    Array<{
      key: string;
      label: string;
      source: string;
      baseRequired: boolean;
      noteditable: boolean;
      ov: FieldOverride;
    }>
  >([]);
  readonly sections = signal<Array<{ key: string; label: string }>>([]);

  ngOnInit(): void {
    const fromCatalog = (this.meta.catalog()?.objects ?? []).map((o) => o.element).filter(Boolean);
    const els = fromCatalog.length ? fromCatalog : ['societe', 'contact'];
    this.elements.set(els);
    if (!els.includes(this.element)) {
      this.element = els[0];
    }
    void this.load();
  }

  async load(): Promise<void> {
    this.busy.set(true);
    try {
      const res = await this.ajax.get<{
        success?: boolean;
        base?: { fields: BaseField[]; sections: Array<{ key: string; label: string }> };
        layout?: { fields?: Record<string, any> };
      }>('parametrage', 'get-fields-layout', { element: this.element });
      const baseFields = res?.base?.fields ?? [];
      const layoutFields = res?.layout?.fields ?? {};
      this.sections.set(res?.base?.sections ?? []);
      this.rows.set(
        baseFields.map((f) => {
          const ovRaw = layoutFields[f.key] ?? {};
          const contexts: Record<LayoutContext, boolean> = {
            list: ovRaw.contexts?.['list'] ?? f.contexts?.['list'] ?? false,
            card: ovRaw.contexts?.['card'] ?? f.contexts?.['card'] ?? false,
            create: ovRaw.contexts?.['create'] ?? f.contexts?.['create'] ?? false,
            edit: ovRaw.contexts?.['edit'] ?? f.contexts?.['edit'] ?? false,
            'mobile-list':
              ovRaw.contexts?.['mobile-list'] ??
              f.contexts?.['mobile-list'] ??
              ovRaw.contexts?.['list'] ??
              f.contexts?.['list'] ??
              false,
            'mobile-card':
              ovRaw.contexts?.['mobile-card'] ??
              f.contexts?.['mobile-card'] ??
              ovRaw.contexts?.['card'] ??
              f.contexts?.['card'] ??
              false,
          };
          const baseRequired = !!f.required;
          if (baseRequired) {
            // Mandatory Dolibarr/descriptor fields cannot be hidden from write forms.
            contexts.create = true;
            contexts.edit = true;
          }
          return {
            key: f.key,
            label: f.label,
            source: f.source,
            baseRequired,
            noteditable: !!f.noteditable,
            ov: {
              used: baseRequired ? true : ovRaw.used !== undefined ? !!ovRaw.used : true,
              required: baseRequired ? true : ovRaw.required !== undefined ? !!ovRaw.required : !!f.required,
              readonly: ovRaw.readonly !== undefined ? !!ovRaw.readonly : !!f.readonly,
              position: ovRaw.position !== undefined ? Number(ovRaw.position) : f.position,
              section: ovRaw.section || f.section || 'main',
              contexts,
            },
          };
        }),
      );
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
    } finally {
      this.busy.set(false);
    }
  }

  async save(): Promise<void> {
    this.busy.set(true);
    try {
      const fields: Record<string, FieldOverride> = {};
      for (const r of this.rows()) {
        const contexts = { ...r.ov.contexts };
        if (r.baseRequired) {
          contexts.create = true;
          contexts.edit = true;
        }
        fields[r.key] = {
          used: r.baseRequired ? true : r.ov.used,
          required: r.baseRequired ? true : r.ov.required,
          readonly: r.noteditable ? true : r.ov.readonly,
          position: Number(r.ov.position) || 0,
          section: r.ov.section,
          contexts,
        };
      }
      await this.ajax.post('parametrage', 'save-fields-layout', {
        element: this.element,
        content: { fields },
      });
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
    } finally {
      this.busy.set(false);
    }
  }
}
