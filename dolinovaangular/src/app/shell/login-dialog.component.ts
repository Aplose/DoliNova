import { ChangeDetectionStrategy, Component, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule, Validators } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule, MatDialogRef } from '@angular/material/dialog';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatInputModule } from '@angular/material/input';
import { AdminAjaxService } from '../core/admin-ajax.service';
import { I18nService, TranslatePipe } from '../i18n/i18n.service';

export interface LoginDialogData {
  captchaRequired: boolean;
  captchaImageUrl: string;
}

@Component({
  selector: 'dn-login-dialog',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [ReactiveFormsModule, MatDialogModule, MatButtonModule, MatFormFieldModule, MatInputModule, TranslatePipe],
  template: `
    <h2 mat-dialog-title>{{ 'login.title' | t }}</h2>
    <mat-dialog-content>
      <p>{{ 'login.intro' | t }}</p>
      <form class="form" [formGroup]="form" (ngSubmit)="submit()">
        <mat-form-field appearance="outline" class="full">
          <mat-label>{{ 'login.username' | t }}</mat-label>
          <input matInput formControlName="username" autocomplete="username" />
        </mat-form-field>
        <mat-form-field appearance="outline" class="full">
          <mat-label>{{ 'login.password' | t }}</mat-label>
          <input matInput type="password" formControlName="password" autocomplete="current-password" />
        </mat-form-field>
        @if (captchaRequired()) {
          <div class="captcha">
            <img [src]="captchaSrc()" alt="" width="80" height="32" />
            <button mat-button type="button" (click)="refreshCaptcha()">{{ 'login.refreshCaptcha' | t }}</button>
          </div>
          <mat-form-field appearance="outline" class="full">
            <mat-label>{{ 'login.captcha' | t }}</mat-label>
            <input matInput formControlName="code" autocomplete="off" maxlength="8" />
          </mat-form-field>
        }
        @if (error()) {
          <p class="err">{{ error() }}</p>
        }
      </form>
    </mat-dialog-content>
    <mat-dialog-actions align="end">
      <button mat-button type="button" mat-dialog-close>{{ 'common.cancel' | t }}</button>
      <button mat-flat-button color="primary" type="button" [disabled]="busy()" (click)="submit()">
        {{ 'login.submit' | t }}
      </button>
    </mat-dialog-actions>
  `,
  styles: `
    .form {
      display: flex;
      flex-direction: column;
      gap: 8px;
      min-width: min(360px, 80vw);
    }
    .full {
      width: 100%;
    }
    .captcha {
      display: flex;
      align-items: center;
      gap: 8px;
    }
    .err {
      color: var(--mat-sys-error);
      margin: 0;
    }
  `,
})
export class LoginDialogComponent {
  private readonly ajax = inject(AdminAjaxService);
  private readonly fb = inject(FormBuilder);
  private readonly i18n = inject(I18nService);
  private readonly dialogRef = inject(MatDialogRef<LoginDialogComponent, boolean>);
  private readonly data = inject<LoginDialogData>(MAT_DIALOG_DATA);

  readonly busy = signal(false);
  readonly error = signal('');
  readonly captchaRequired = signal(!!this.data.captchaRequired);
  readonly captchaSrc = signal(this.withBust(this.data.captchaImageUrl));

  readonly form = this.fb.nonNullable.group({
    username: ['', Validators.required],
    password: ['', Validators.required],
    code: [''],
  });

  private withBust(url: string): string {
    if (!url) {
      return '';
    }
    const u = new URL(url, document.baseURI);
    u.searchParams.set('_', String(Date.now()));
    return u.toString();
  }

  refreshCaptcha(): void {
    this.captchaSrc.set(this.withBust(this.data.captchaImageUrl));
  }

  async submit(): Promise<void> {
    if (this.form.invalid) {
      this.form.markAllAsTouched();
      return;
    }
    this.busy.set(true);
    this.error.set('');
    try {
      const v = this.form.getRawValue();
      const res = await this.ajax.post<{ success?: boolean; error?: string; message?: string }>(
        'session_auth',
        'login',
        {
          username: v.username,
          password: v.password,
          code: v.code,
        },
      );
      if (res?.success) {
        this.dialogRef.close(true);
        return;
      }
      this.error.set(this.mapError(res?.error, res?.message));
      this.refreshCaptcha();
    } catch {
      this.error.set(this.i18n.t('login.failed'));
      this.refreshCaptcha();
    } finally {
      this.busy.set(false);
    }
  }

  private mapError(code?: string, message?: string): string {
    if (code === 'BAD_CAPTCHA') {
      return this.i18n.t('login.badCaptcha');
    }
    if (code === 'BAD_LOGIN') {
      return message || this.i18n.t('login.badCredentials');
    }
    return message || this.i18n.t('login.failed');
  }
}
