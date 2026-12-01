import { ChangeDetectionStrategy, Component, computed, inject, signal } from '@angular/core';
import { FormControl, FormGroup, ReactiveFormsModule } from '@angular/forms';
import { MatButtonModule } from '@angular/material/button';
import { MatCardModule } from '@angular/material/card';
import { MatFormFieldModule } from '@angular/material/form-field';
import { MatIconModule } from '@angular/material/icon';
import { MatInputModule } from '@angular/material/input';
import { MatProgressBarModule } from '@angular/material/progress-bar';
import { ActivatedRoute, Router } from '@angular/router';
import { BootService } from '../core/boot.service';
import { ConnectivityService } from '../core/connectivity.service';
import { runtimeConfig } from '../core/config';
import { DeviceService } from '../core/device.service';
import { GatewayService, GatewayTransportError } from '../core/gateway.service';
import { PairResult } from '../core/models';
import { I18nService, TranslatePipe } from '../i18n/i18n.service';

/** Extracts the invitation from a pasted URL or token (`?k=`, `?pair=`, `?code=`). */
export function parseInvitation(input: string): { code?: string; inviteToken?: string } {
  const text = input.trim();
  if (!text) {
    return {};
  }
  if (/^\d{6}$/.test(text)) {
    return { code: text };
  }
  let candidate: string | null = null;
  try {
    const url = new URL(text, document.baseURI);
    const hashQuery = url.hash.includes('?') ? new URLSearchParams(url.hash.slice(url.hash.indexOf('?'))) : null;
    candidate =
      ['k', 'pair', 'code'].map((n) => url.searchParams.get(n) ?? hashQuery?.get(n)).find((v) => !!v) ?? null;
  } catch {
    /* not a URL */
  }
  const value = (candidate ?? text).trim();
  if (/^\d{6}$/.test(value)) {
    return { code: value };
  }
  return /^[A-Za-z0-9_-]{16,}$/.test(value) ? { inviteToken: value } : {};
}

@Component({
  selector: 'dn-pair',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    ReactiveFormsModule,
    MatCardModule,
    MatFormFieldModule,
    MatInputModule,
    MatButtonModule,
    MatIconModule,
    MatProgressBarModule,
    TranslatePipe,
  ],
  templateUrl: './pair.component.html',
  styleUrl: './pair.component.scss',
})
export class PairComponent {
  private readonly route = inject(ActivatedRoute);
  private readonly router = inject(Router);
  private readonly gateway = inject(GatewayService);
  private readonly boot = inject(BootService);
  private readonly i18n = inject(I18nService);
  readonly device = inject(DeviceService);
  readonly connectivity = inject(ConnectivityService);

  /** Forced session mode (Dolibarr loader): pairing is not offered. */
  readonly sessionOnly = computed(() => runtimeConfig().mode === 'session');
  readonly paired = computed(() => !!this.device.token());

  readonly busy = signal(false);
  readonly error = signal('');
  readonly inviteDetected = signal(false);

  readonly form = new FormGroup({
    label: new FormControl(this.defaultLabel(), { nonNullable: true }),
    code: new FormControl('', { nonNullable: true }),
    link: new FormControl('', { nonNullable: true }),
  });

  constructor() {
    // `?k=` may be in the page URL (public/app.php?k=…) or inside the hash route (#/pair?k=…).
    const search = new URLSearchParams(window.location.search);
    const q = this.route.snapshot.queryParamMap;
    const k = ['k', 'pair', 'code'].map((n) => q.get(n) ?? search.get(n)).find((v) => !!v);
    if (k) {
      if (/^\d{6}$/.test(k)) {
        this.form.controls.code.setValue(k);
      } else {
        this.form.controls.link.setValue(k);
      }
      this.inviteDetected.set(true);
    }
  }

  private defaultLabel(): string {
    const nav = navigator as Navigator & { userAgentData?: { platform?: string } };
    return nav.userAgentData?.platform || navigator.platform || 'Device';
  }

  async submit(): Promise<void> {
    this.error.set('');
    const { label, code, link } = this.form.getRawValue();
    const invite = code.trim() ? parseInvitation(code) : parseInvitation(link);
    if (!invite.code && !invite.inviteToken) {
      this.error.set(this.i18n.t('pair.needCodeOrLink'));
      return;
    }
    if (!this.connectivity.browserOnline()) {
      this.error.set(this.i18n.t('pair.offline'));
      return;
    }
    this.busy.set(true);
    try {
      const nav = navigator as Navigator & { userAgentData?: { platform?: string } };
      const env = await this.gateway.call<PairResult>({
        action: 'device.pair',
        mode: 'device',
        params: {
          ...invite,
          label: label.trim() || this.defaultLabel(),
          platform: nav.userAgentData?.platform || navigator.platform || '',
          userAgent: navigator.userAgent,
        },
      });
      if (env.ok && env.data) {
        await this.device.savePairing(env.data);
        // The invitation must not stay in the address bar / history.
        history.replaceState(null, '', window.location.pathname + '#/pair');
        void this.boot.start();
        await this.router.navigateByUrl('/societe');
        return;
      }
      const code0 = env.errors[0]?.code;
      if (code0 === 'RATE_LIMITED') {
        const wait = Number((env.data as { retryAfter?: number } | null)?.retryAfter ?? 60);
        this.error.set(this.i18n.t('pair.retryAfter', { n: wait }));
      } else if (code0 === 'NOT_FOUND') {
        this.error.set(this.i18n.t('pair.invalid'));
      } else {
        this.error.set(env.errors[0]?.message || this.i18n.t(`error.${code0 ?? 'UNKNOWN'}`));
      }
    } catch (e) {
      this.error.set(
        e instanceof GatewayTransportError ? this.i18n.t(`error.${e.code}`) : this.i18n.t('error.UNKNOWN'),
      );
    } finally {
      this.busy.set(false);
    }
  }
}
