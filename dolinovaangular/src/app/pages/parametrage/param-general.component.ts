import { ChangeDetectionStrategy, Component, OnInit, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatCheckboxModule } from '@angular/material/checkbox';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { MatSelectModule } from '@angular/material/select';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { AdminAjaxService } from '../../core/admin-ajax.service';
import { ThemeService } from '../../core/theme.service';
import { TranslatePipe, I18nService } from '../../i18n/i18n.service';

@Component({
  selector: 'dn-param-general',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    ReactiveFormsModule,
    MatCardModule,
    MatButtonModule,
    MatCheckboxModule,
    MatFormFieldModule,
    MatInputModule,
    MatSelectModule,
    MatSnackBarModule,
    TranslatePipe,
  ],
  template: `
    <mat-card>
      <mat-card-content>
        <form class="form" [formGroup]="form" (ngSubmit)="save()">
          <mat-checkbox formControlName="redirect_legacy">{{ 'param.general.redirectLegacy' | t }}</mat-checkbox>
          <mat-checkbox formControlName="default_ui">{{ 'param.general.defaultUi' | t }}</mat-checkbox>
          <mat-checkbox formControlName="advanced_perms">{{ 'param.general.advancedPerms' | t }}</mat-checkbox>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.appTitle' | t }}</mat-label>
            <input matInput formControlName="app_title" maxlength="64" />
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.primaryColor' | t }}</mat-label>
            <input matInput formControlName="primary_color" placeholder="#1565c0" />
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.themeDefault' | t }}</mat-label>
            <mat-select formControlName="theme_default">
              <mat-option value="nova">Nova</mat-option>
              <mat-option value="nuit">Nuit</mat-option>
              <mat-option value="contraste">Contraste</mat-option>
            </mat-select>
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.inviteDays' | t }}</mat-label>
            <input matInput type="number" min="1" formControlName="invite_validity_days" />
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.deviceInactivity' | t }}</mat-label>
            <input matInput type="number" min="1" formControlName="device_inactivity_days" />
          </mat-form-field>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'param.general.pairingMax' | t }}</mat-label>
            <input matInput type="number" min="1" formControlName="pairing_max_attempts" />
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
  `,
})
export class ParamGeneralComponent implements OnInit {
  private readonly ajax = inject(AdminAjaxService);
  private readonly fb = inject(FormBuilder);
  private readonly snack = inject(MatSnackBar);
  private readonly i18n = inject(I18nService);
  private readonly theme = inject(ThemeService);

  readonly busy = signal(false);
  readonly form = this.fb.nonNullable.group({
    redirect_legacy: false,
    default_ui: false,
    advanced_perms: false,
    app_title: 'DoliNova',
    primary_color: '#1565c0',
    theme_default: 'nova',
    invite_validity_days: 7,
    device_inactivity_days: 90,
    pairing_max_attempts: 10,
  });

  ngOnInit(): void {
    void this.load();
  }

  async load(): Promise<void> {
    this.busy.set(true);
    try {
      const res = await this.ajax.get<{ success?: boolean; settings?: any }>('parametrage', 'get-general');
      if (res?.settings) {
        this.form.patchValue({
          redirect_legacy: !!Number(res.settings.redirect_legacy),
          default_ui: !!Number(res.settings.default_ui),
          advanced_perms: !!Number(res.settings.advanced_perms),
          app_title: res.settings.app_title || 'DoliNova',
          primary_color: res.settings.primary_color || '#1565c0',
          theme_default: res.settings.theme_default || 'nova',
          invite_validity_days: Number(res.settings.invite_validity_days) || 7,
          device_inactivity_days: Number(res.settings.device_inactivity_days) || 90,
          pairing_max_attempts: Number(res.settings.pairing_max_attempts) || 10,
        });
      }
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
      await this.ajax.post('parametrage', 'save-general', v);
      this.theme.brandTitle.set(v.app_title);
      document.title = v.app_title;
      if (/^#[0-9A-Fa-f]{6}$/.test(v.primary_color)) {
        this.theme.primaryColor.set(v.primary_color);
        document.documentElement.style.setProperty('--dn-brand-primary', v.primary_color);
      }
      this.theme.setTheme(v.theme_default as 'nova' | 'nuit' | 'contraste');
      this.snack.open(this.i18n.t('param.saved'), undefined, { duration: 2500 });
    } catch {
      this.snack.open(this.i18n.t('common.error'), undefined, { duration: 3000 });
    } finally {
      this.busy.set(false);
    }
  }
}
