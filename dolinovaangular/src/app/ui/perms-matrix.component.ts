import { ChangeDetectionStrategy, Component, computed, input, output, signal } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatIconModule } from '@angular/material/icon';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatTooltipModule } from '@angular/material/tooltip';
import { PermMatrixRow, PermModule, PermState } from '../core/models';
import { TranslatePipe } from '../i18n/i18n.service';

export interface PermToggleEvent {
  rightId: number;
  grant: boolean;
  module?: string;
}

@Component({
  selector: 'dn-perms-matrix',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    MatExpansionModule,
    MatCheckboxModule,
    MatButtonModule,
    MatIconModule,
    MatTooltipModule,
    MatProgressBarModule,
    TranslatePipe,
  ],
  template: `
    @if (busy()) {
      <mat-progress-bar mode="indeterminate" />
    }
    @if (!canWrite()) {
      <p class="dn-hint">{{ 'perms.readOnly' | t }}</p>
    }
    @if (canWrite()) {
      <div class="dn-bulk">
        <button mat-stroked-button type="button" [disabled]="busy()" (click)="bulkAll(true)">
          {{ 'perms.grantAll' | t }}
        </button>
        <button mat-stroked-button type="button" [disabled]="busy()" (click)="bulkAll(false)">
          {{ 'perms.revokeAll' | t }}
        </button>
      </div>
    }
    <mat-accordion multi>
      @for (m of modules(); track m.module) {
        <mat-expansion-panel>
          <mat-expansion-panel-header>
            <mat-panel-title>{{ m.label }}</mat-panel-title>
            <mat-panel-description>{{ m.module }}</mat-panel-description>
          </mat-expansion-panel-header>
          @if (canWrite()) {
            <div class="dn-mod-bulk">
              <button mat-button type="button" [disabled]="busy()" (click)="bulkModule(m.module, true)">
                {{ 'perms.grantModule' | t }}
              </button>
              <button mat-button type="button" [disabled]="busy()" (click)="bulkModule(m.module, false)">
                {{ 'perms.revokeModule' | t }}
              </button>
            </div>
          }
          <ul class="dn-rights">
            @for (r of m.rights; track r.id) {
              <li>
                <mat-checkbox
                  [checked]="isOn(r.id)"
                  [disabled]="busy() || !canWrite() || !isEditable(r.id)"
                  [matTooltip]="tooltipFor(r.id)"
                  (change)="onToggle(r.id, $event.checked)"
                >
                  {{ r.label }}
                  @if (r.advanced) {
                    <span class="dn-adv">{{ 'perms.advancedBadge' | t }}</span>
                  }
                  @if (stateOf(r.id) === 'group') {
                    <span class="dn-inh">{{ 'perms.fromGroup' | t }}</span>
                  }
                  @if (stateOf(r.id) === 'admin') {
                    <span class="dn-inh">{{ 'perms.fromAdmin' | t }}</span>
                  }
                </mat-checkbox>
              </li>
            }
          </ul>
        </mat-expansion-panel>
      }
    </mat-accordion>
  `,
  styles: `
    .dn-hint {
      color: var(--mat-sys-on-surface-variant);
    }
    .dn-bulk,
    .dn-mod-bulk {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 12px;
    }
    .dn-rights {
      list-style: none;
      margin: 0;
      padding: 0;
      display: flex;
      flex-direction: column;
      gap: 4px;
    }
    .dn-adv,
    .dn-inh {
      margin-left: 8px;
      font: var(--mat-sys-label-small);
      color: var(--mat-sys-on-surface-variant);
    }
  `,
})
export class PermsMatrixComponent {
  readonly modules = input<PermModule[]>([]);
  readonly rights = input<PermMatrixRow[]>([]);
  readonly canWrite = input(false);
  readonly busy = input(false);
  readonly toggle = output<PermToggleEvent>();

  private readonly stateMap = computed(() => {
    const map = new Map<number, PermMatrixRow>();
    for (const r of this.rights()) {
      map.set(r.id, r);
    }
    return map;
  });

  stateOf(id: number): PermState {
    return this.stateMap().get(id)?.state ?? 'none';
  }

  isOn(id: number): boolean {
    const s = this.stateOf(id);
    return s === 'direct' || s === 'group' || s === 'admin';
  }

  isEditable(id: number): boolean {
    return this.stateMap().get(id)?.editable !== false && this.stateOf(id) !== 'group' && this.stateOf(id) !== 'admin';
  }

  tooltipFor(id: number): string {
    const s = this.stateOf(id);
    if (s === 'group') {
      return 'group';
    }
    if (s === 'admin') {
      return 'admin';
    }
    return '';
  }

  onToggle(rightId: number, grant: boolean): void {
    if (!this.canWrite() || !this.isEditable(rightId)) {
      return;
    }
    this.toggle.emit({ rightId, grant });
  }

  bulkModule(module: string, grant: boolean): void {
    this.toggle.emit({ rightId: 0, grant, module });
  }

  bulkAll(grant: boolean): void {
    this.toggle.emit({ rightId: 0, grant, module: 'allmodules' });
  }
}
