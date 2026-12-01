import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { DomSanitizer, SafeResourceUrl } from '@angular/platform-browser';
import { MatButtonModule } from '@angular/material/button';
import { MatIconModule } from '@angular/material/icon';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { map } from 'rxjs';
import { ConnectivityService } from '../core/connectivity.service';
import { TranslatePipe } from '../i18n/i18n.service';

/**
 * Escape hatch: embed a classic backend page inside the DoliNova shell (MOD-30).
 * Query `u` = absolute or root-relative URL. Offline: clear message, no iframe.
 */
@Component({
  selector: 'dn-classic-embed',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, MatButtonModule, MatIconModule, TranslatePipe],
  template: `
    <div class="bar">
      <a mat-button routerLink="/home"><mat-icon>arrow_back</mat-icon> {{ 'common.back' | t }}</a>
      <span class="badge">{{ 'classic.badge' | t }}</span>
      @if (pageTitle()) {
        <strong class="title">{{ pageTitle() }}</strong>
      }
    </div>
    @if (!connectivity.online()) {
      <p class="warn">{{ 'classic.offline' | t }}</p>
    } @else if (!safeUrl()) {
      <p class="warn">{{ 'classic.badUrl' | t }}</p>
    } @else {
      <iframe class="frame" [src]="safeUrl()!" title="classic"></iframe>
    }
  `,
  styles: `
    :host {
      display: flex;
      flex-direction: column;
      height: calc(100vh - 120px);
      min-height: 320px;
    }
    .bar {
      display: flex;
      align-items: center;
      gap: 8px;
      margin-bottom: 8px;
    }
    .badge {
      font: var(--mat-sys-label-large);
      padding: 4px 10px;
      border-radius: 999px;
      background: color-mix(in srgb, var(--mat-sys-tertiary) 18%, transparent);
    }
    .title {
      font: var(--mat-sys-title-small);
    }
    .warn {
      color: var(--mat-sys-error);
    }
    .frame {
      flex: 1;
      width: 100%;
      border: 0;
      border-radius: 8px;
      background: #fff;
    }
  `,
})
export class ClassicEmbedComponent {
  private readonly route = inject(ActivatedRoute);
  private readonly sanitizer = inject(DomSanitizer);
  readonly connectivity = inject(ConnectivityService);

  private readonly rawUrl = toSignal(this.route.queryParamMap.pipe(map((q) => q.get('u') || '')), {
    initialValue: '',
  });
  readonly pageTitle = toSignal(this.route.queryParamMap.pipe(map((q) => q.get('title') || '')), {
    initialValue: '',
  });

  readonly safeUrl = computed<SafeResourceUrl | null>(() => {
    const raw = this.rawUrl();
    if (!raw) {
      return null;
    }
    try {
      const u = new URL(raw, document.baseURI);
      if (u.origin !== location.origin) {
        return null;
      }
      u.searchParams.set('dol_hide_topmenu', '1');
      u.searchParams.set('dol_hide_leftmenu', '1');
      u.searchParams.set('dol_optimize_smallscreen', '1');
      return this.sanitizer.bypassSecurityTrustResourceUrl(u.toString());
    } catch {
      return null;
    }
  });
}
