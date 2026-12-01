import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { OutboxOp } from '../core/db';
import { MetaService } from '../core/meta.service';
import { Schema } from '../core/models';
import { ObjectDataService } from '../core/object-data.service';
import { OutboxService } from '../core/outbox.service';
import { TranslatePipe } from '../i18n/i18n.service';
import { EntityFormComponent } from '../ui/entity-form.component';

/** Lets the user correct a rejected create/update operation, then resends it (A9, CA-25). */
@Component({
  selector: 'dn-fix-dialog',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [MatDialogModule, EntityFormComponent, TranslatePipe],
  template: `
    <h2 mat-dialog-title>{{ 'sync.fixTitle' | t }}</h2>
    <mat-dialog-content>
      @if (schema(); as s) {
        <dn-entity-form
          [schema]="s"
          [values]="values()"
          [serverErrors]="errors()"
          submitLabel="sync.resend"
          (submitted)="submit($event)"
          (cancelled)="ref.close()"
        />
      }
    </mat-dialog-content>
  `,
})
export class FixDialogComponent implements OnInit {
  protected readonly op = inject<OutboxOp>(MAT_DIALOG_DATA);
  protected readonly ref = inject<MatDialogRef<FixDialogComponent>>(MatDialogRef);
  private readonly meta = inject(MetaService);
  private readonly data = inject(ObjectDataService);
  private readonly outbox = inject(OutboxService);

  readonly schema = signal<Schema | null>(null);
  readonly values = signal<Record<string, any>>({});
  readonly errors = signal<Record<string, string>>({});

  async ngOnInit(): Promise<void> {
    const isCreate = this.op.action === 'object.create';
    this.schema.set(await this.meta.getSchema(this.op.element, isCreate ? 'create' : 'edit'));
    const target = isCreate ? this.op.localId : this.op.params['id'];
    const rec = target !== undefined ? await this.data.get(this.op.element, target) : undefined;
    this.values.set({ ...(rec?.data ?? {}), ...(this.op.params['values'] ?? {}) });
    const err = this.op.lastError;
    if (err?.field) {
      this.errors.set({ [err.field]: err.message });
    }
  }

  async submit(values: Record<string, any>): Promise<void> {
    let out = values;
    if (this.op.action === 'object.update') {
      // Only re-send the fields this operation carries.
      const keys = Object.keys(this.op.params['values'] ?? {});
      out = Object.fromEntries(Object.entries(values).filter(([k]) => keys.includes(k)));
    }
    await this.outbox.fix(this.op.opId, out);
    this.ref.close(true);
  }
}
