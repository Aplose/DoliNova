import { DatePipe } from '@angular/common';
import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatChipsModule } from '@angular/material/chips';
import { MatDialog } from '@angular/material/dialog';
import { MatIconModule } from '@angular/material/icon';
import { BootService } from '../core/boot.service';
import { ConnectivityService } from '../core/connectivity.service';
import { OutboxOp } from '../core/db';
import { OutboxService } from '../core/outbox.service';
import { SyncService } from '../core/sync.service';
import { isLocalId } from '../core/util';
import { I18nService, TranslatePipe } from '../i18n/i18n.service';
import { ConfirmDialogComponent } from '../ui/confirm-dialog.component';
import { FixDialogComponent } from './fix-dialog.component';

type DisplayStatus = 'pending' | 'sending' | 'error' | 'conflict' | 'blocked';

interface Row {
  op: OutboxOp;
  status: DisplayStatus;
  title: string;
  message: string;
  diffs: { field: string; mine: string; server: string }[];
}

/** Sync center: operations, status, errors, fix/resend/discard, conflict resolution (OFF-13/14). */
@Component({
  selector: 'dn-sync-center',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [DatePipe, MatCardModule, MatButtonModule, MatIconModule, MatChipsModule, TranslatePipe],
  templateUrl: './sync-center.component.html',
  styleUrl: './sync-center.component.scss',
})
export class SyncCenterComponent {
  private readonly outbox = inject(OutboxService);
  private readonly boot = inject(BootService);
  private readonly dialog = inject(MatDialog);
  private readonly i18n = inject(I18nService);
  readonly sync = inject(SyncService);
  readonly connectivity = inject(ConnectivityService);

  readonly rows = computed<Row[]>(() => {
    const ops = this.outbox.ops();
    const failed = new Set(ops.filter((o) => o.status === 'error' || o.status === 'conflict').map((o) => o.opId));
    return ops.map((op) => {
      const blocked = op.status === 'pending' && op.dependsOn.some((d) => failed.has(d));
      const status: DisplayStatus = blocked ? 'blocked' : op.status;
      return {
        op,
        status,
        title: this.titleOf(op),
        message: this.messageOf(op),
        diffs: this.diffsOf(op),
      };
    });
  });

  readonly locale = computed(() => this.i18n.locale());

  private titleOf(op: OutboxOp): string {
    const values = (op.params['values'] ?? {}) as Record<string, unknown>;
    const name = values['nom'] ?? values['label'];
    const target = op.action === 'object.create' ? op.localId : op.params['id'];
    return String(name ?? target ?? op.opId);
  }

  private messageOf(op: OutboxOp): string {
    if (op.status === 'conflict') {
      return this.i18n.t('sync.conflictInfo');
    }
    const e = op.lastError;
    if (!e) {
      return '';
    }
    return e.message || this.i18n.t(`error.${e.code}`);
  }

  private diffsOf(op: OutboxOp): Row['diffs'] {
    if (op.status !== 'conflict' || !op.server) {
      return [];
    }
    const mine = (op.params['values'] ?? {}) as Record<string, unknown>;
    const fields = op.changedFields?.length ? op.changedFields : Object.keys(mine);
    return fields
      .filter((f) => f in mine)
      .map((f) => ({
        field: f,
        mine: String(mine[f] ?? ''),
        server: String(op.server?.[f] ?? ''),
      }));
  }

  canFix(row: Row): boolean {
    return row.op.status === 'error' && row.op.action !== 'object.delete';
  }

  isTemp(op: OutboxOp): boolean {
    return isLocalId(op.localId);
  }

  async syncNow(): Promise<void> {
    await this.boot.refresh();
  }

  fix(row: Row): void {
    this.dialog.open(FixDialogComponent, { data: row.op, width: '720px', maxWidth: '95vw' });
  }

  resend(row: Row): void {
    void this.outbox.resend(row.op.opId);
  }

  keepServer(row: Row): void {
    void this.outbox.keepServer(row.op.opId);
  }

  keepMine(row: Row): void {
    void this.outbox.keepMine(row.op.opId);
  }

  abandon(row: Row): void {
    this.dialog
      .open(ConfirmDialogComponent, {
        data: { message: this.i18n.t('sync.abandonConfirm'), confirmLabel: 'sync.abandon' },
      })
      .afterClosed()
      .subscribe((ok) => ok && void this.outbox.abandon(row.op.opId));
  }
}
