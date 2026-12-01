import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { GatewayService } from '../../core/gateway.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

interface ConfigField {
  key: string;
  label: string;
  type: string;
  value: string;
  enabled?: boolean;
}

@Component({
  selector: 'dn-param-module-config',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    FormsModule,
    RouterLink,
    MatButtonModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatSlideToggleModule,
    MatIconModule,
    MatProgressBarModule,
    MatSnackBarModule,
    TranslatePipe,
  ],
  template: `
    <a mat-button routerLink="/parametrage/modules"><mat-icon>arrow_back</mat-icon> {{ 'common.back' | t }}</a>
    <h2>{{ label() || ('param.modules.configure' | t) }}</h2>
    @if (loading()) {
      <mat-progress-bar mode="indeterminate" />
    }
    @if (!loading() && !fields().length) {
      <p class="dn-hint">{{ 'param.modules.noGenerated' | t }}</p>
      @if (classicUrl()) {
        <a mat-flat-button color="primary" [routerLink]="['/classic']" [queryParams]="{ u: classicUrl(), title: label() }">
          <mat-icon>open_in_browser</mat-icon>
          {{ 'param.modules.openClassic' | t }}
        </a>
      }
    }
    <form class="dn-form" (ngSubmit)="save()">
      @for (f of fields(); track f.key) {
        @if (f.enabled !== false) {
          @if (f.type === 'yesno' || f.type === 'boolean') {
            <mat-slide-toggle [(ngModel)]="yesno[f.key]" [name]="f.key" [ngModelOptions]="{ standalone: true }">
              {{ f.label }}
            </mat-slide-toggle>
          } @else {
            <mat-form-field appearance="outline" class="full">
              <mat-label>{{ f.label }}</mat-label>
              <input matInput [(ngModel)]="values[f.key]" [name]="f.key" />
            </mat-form-field>
          }
        }
      }
      @if (fields().length) {
        <button mat-flat-button color="primary" type="submit" [disabled]="busy()">{{ 'param.save' | t }}</button>
      }
    </form>
  `,
  styles: `
    .dn-hint {
      color: var(--mat-sys-on-surface-variant);
    }
    .dn-form {
      display: flex;
      flex-direction: column;
      gap: 12px;
      max-width: 560px;
      margin-top: 12px;
    }
    .full {
      width: 100%;
    }
  `,
})
export class ParamModuleConfigComponent {
  private readonly gateway = inject(GatewayService);
  private readonly route = inject(ActivatedRoute);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly loading = signal(true);
  readonly busy = signal(false);
  readonly label = signal('');
  readonly fields = signal<ConfigField[]>([]);
  readonly classicUrl = signal<string | null>(null);
  values: Record<string, string> = {};
  yesno: Record<string, boolean> = {};
  private modId = '';

  constructor() {
    this.modId = this.route.snapshot.paramMap.get('id') || '';
    void this.reload();
  }

  async reload(): Promise<void> {
    this.loading.set(true);
    try {
      const env = await this.gateway.call<{
        label: string;
        fields: ConfigField[];
        configPageUrl?: string | null;
        hasGeneratedConfig?: boolean;
      }>({ action: 'module.getConfig', params: { id: this.modId } });
      if (!env.ok || !env.data) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4000 });
        return;
      }
      this.label.set(env.data.label);
      this.classicUrl.set(env.data.configPageUrl || null);
      const fields = env.data.fields || [];
      this.fields.set(fields);
      this.values = {};
      this.yesno = {};
      for (const f of fields) {
        if (f.type === 'yesno' || f.type === 'boolean') {
          this.yesno[f.key] = f.value === '1' || f.value === 'true' || f.value === 'yes';
        } else {
          this.values[f.key] = f.value ?? '';
        }
      }
    } finally {
      this.loading.set(false);
    }
  }

  async save(): Promise<void> {
    this.busy.set(true);
    try {
      const payload: Record<string, string> = { ...this.values };
      for (const [k, v] of Object.entries(this.yesno)) {
        payload[k] = v ? '1' : '0';
      }
      const env = await this.gateway.call({
        action: 'module.setConfig',
        params: { id: this.modId, values: payload },
      });
      if (!env.ok) {
        this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4500 });
        return;
      }
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2000 });
      await this.reload();
    } finally {
      this.busy.set(false);
    }
  }
}
