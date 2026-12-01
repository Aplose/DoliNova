import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSlideToggleModule } from '@angular/material/slide-toggle';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { AdminAjaxService } from '../../core/admin-ajax.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

const MODELS = ['mistral-small-latest', 'mistral-medium-latest', 'mistral-large-latest'];

@Component({
  selector: 'dn-param-ia',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    ReactiveFormsModule,
    MatCardModule,
    MatButtonModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatSlideToggleModule,
    MatSnackBarModule,
    TranslatePipe,
  ],
  template: `
    <mat-card>
      <mat-card-content>
        <form class="form" [formGroup]="form" (ngSubmit)="save()">
          <mat-slide-toggle formControlName="ia_enabled">{{ 'param.ia.enabled' | t }}</mat-slide-toggle>
          <p class="hint">{{ 'param.ia.provider' | t }}</p>
          @if (hasApiKey()) {
            <p class="hint">{{ 'param.ia.keyMasked' | t }}: {{ apiKeyMasked() }}</p>
          } @else {
            <p class="hint warn">{{ 'param.ia.keyMissing' | t }}</p>
          }
          @if (apiKeySource() === 'aplose') {
            <p class="hint">{{ 'param.ia.keySourceAplose' | t }}</p>
          }
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.ia.apiKey' | t }}</mat-label>
            <input matInput type="password" formControlName="ia_api_key" autocomplete="off" [placeholder]="apiKeyMasked() || '••••'" />
            <mat-hint>{{ 'param.ia.apiKeyHint' | t }}</mat-hint>
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.ia.model' | t }}</mat-label>
            <mat-select formControlName="ia_model">
              @for (m of models; track m) {
                <mat-option [value]="m">{{ m }}</mat-option>
              }
            </mat-select>
          </mat-form-field>
          <button mat-flat-button color="primary" type="submit" [disabled]="busy()">{{ 'common.save' | t }}</button>
        </form>
      </mat-card-content>
    </mat-card>
  `,
  styles: `
    .form {
      display: flex;
      flex-direction: column;
      gap: 12px;
      max-width: 520px;
    }
    .full {
      width: 100%;
    }
    .hint {
      margin: 0;
      color: var(--mat-sys-on-surface-variant);
      font-size: 0.9rem;
    }
    .warn {
      color: var(--mat-sys-error);
    }
  `,
})
export class ParamIaComponent implements OnInit {
  private readonly ajax = inject(AdminAjaxService);
  private readonly fb = inject(FormBuilder);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);

  readonly models = MODELS;
  readonly busy = signal(false);
  readonly hasApiKey = signal(false);
  readonly apiKeyMasked = signal('');
  readonly apiKeySource = signal('none');

  readonly form = this.fb.nonNullable.group({
    ia_enabled: false,
    ia_model: 'mistral-small-latest',
    ia_api_key: '',
  });

  ngOnInit(): void {
    void this.load();
  }

  async load(): Promise<void> {
    this.busy.set(true);
    try {
      const res = await this.ajax.get<{ success?: boolean; settings?: any }>('parametrage', 'get-ia');
      const s = res?.settings ?? {};
      this.hasApiKey.set(!!s.has_api_key);
      this.apiKeyMasked.set(String(s.api_key_masked || ''));
      this.apiKeySource.set(String(s.api_key_source || 'none'));
      this.form.patchValue({
        ia_enabled: !!Number(s.ia_enabled),
        ia_model: String(s.ia_model || 'mistral-small-latest'),
        ia_api_key: '',
      });
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
    } finally {
      this.busy.set(false);
    }
  }

  async save(): Promise<void> {
    this.busy.set(true);
    try {
      const v = this.form.getRawValue();
      await this.ajax.post('parametrage', 'save-ia', v);
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
      await this.load();
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
      this.busy.set(false);
    }
  }
}
