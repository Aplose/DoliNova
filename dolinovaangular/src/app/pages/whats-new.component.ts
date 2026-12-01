import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { MatIconModule } from '@angular/material/icon';
import { RouterLink } from '@angular/router';
import { I18nService, TranslatePipe } from '../i18n/i18n.service';
import { APP_VERSION } from '../version';

/** Highlight bullets for the current product line (Lot 7 — prise en main). */
const HIGHLIGHTS: Record<'fr' | 'en', string[]> = {
  fr: [
    'Masquage de l’interface classique (redirection + vue intégrée) et compteurs d’usage',
    'Administration : modules, extrafields, utilisateurs / groupes, multi-société',
    'Isolation stricte entre sociétés (pas de mélange de données)',
    'Écosystème : manifeste d’extension et ponts modules Aplose',
    'Opérations : projets, tickets, interventions, stocks, achats…',
  ],
  en: [
    'Classic UI masking (redirect + in-shell view) and usage counters',
    'Admin: modules, extrafields, users / groups, multi-company',
    'Strict company isolation (no cross-entity data mix)',
    'Ecosystem: extension manifest and Aplose module bridges',
    'Operations: projects, tickets, interventions, stock, purchasing…',
  ],
};

@Component({
  selector: 'dn-whats-new',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterLink, MatIconModule, TranslatePipe],
  template: `
    <header class="head">
      <h1><mat-icon>new_releases</mat-icon> {{ 'whatsNew.title' | t }}</h1>
      <p class="ver">{{ 'whatsNew.version' | t: { v: version } }}</p>
      <p class="hint">{{ 'whatsNew.hint' | t }}</p>
    </header>
    <ul>
      @for (item of items(); track item) {
        <li>{{ item }}</li>
      }
    </ul>
    <p>
      <a routerLink="/home">{{ 'common.back' | t }}</a>
    </p>
  `,
  styles: `
    .head {
      margin-bottom: 16px;
      h1 {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0 0 4px;
        font: var(--mat-sys-headline-small);
      }
      .ver {
        margin: 0;
        font: var(--mat-sys-title-medium);
        color: var(--mat-sys-primary);
      }
      .hint {
        color: var(--mat-sys-on-surface-variant);
      }
    }
    ul {
      padding-left: 1.2rem;
      max-width: 40rem;
      li {
        margin: 8px 0;
        font: var(--mat-sys-body-large);
      }
    }
    a {
      color: var(--mat-sys-primary);
    }
  `,
})
export class WhatsNewComponent {
  private readonly i18n = inject(I18nService);
  readonly version = APP_VERSION;
  readonly items = computed(() => HIGHLIGHTS[this.i18n.lang()] ?? HIGHLIGHTS.en);
}
