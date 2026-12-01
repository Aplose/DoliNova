import { Injectable, Pipe, PipeTransform, inject, signal } from '@angular/core';
import { Lang, TRANSLATIONS } from './translations';

const STORAGE_KEY = 'dolinova.lang';

@Injectable({ providedIn: 'root' })
export class I18nService {
  readonly lang = signal<Lang>(this.initialLang());

  private initialLang(): Lang {
    try {
      const stored = localStorage.getItem(STORAGE_KEY);
      if (stored === 'fr' || stored === 'en') {
        return stored;
      }
    } catch {
      /* storage unavailable */
    }
    return this.fromLocale(navigator.language);
  }

  /** Maps a Dolibarr/BCP47 locale (`fr_FR`, `en-US`) to a supported language. */
  fromLocale(locale: string | undefined | null): Lang {
    return (locale ?? '').toLowerCase().startsWith('fr') ? 'fr' : 'en';
  }

  /** Called with the Dolibarr user language after `session.whoami`. */
  setFromDolibarr(locale: string | undefined | null): void {
    if (locale) {
      this.set(this.fromLocale(locale));
    }
  }

  set(lang: Lang): void {
    this.lang.set(lang);
    document.documentElement.lang = lang;
    try {
      localStorage.setItem(STORAGE_KEY, lang);
    } catch {
      /* ignore */
    }
  }

  /** Locale tag for Intl formatting. */
  locale(): string {
    return this.lang() === 'fr' ? 'fr-FR' : 'en-GB';
  }

  t(key: string, params?: Record<string, string | number>): string {
    const dict = TRANSLATIONS[this.lang()];
    let text = dict[key] ?? TRANSLATIONS.en[key] ?? key;
    if (params) {
      for (const [k, v] of Object.entries(params)) {
        text = text.replaceAll(`{{${k}}}`, String(v));
      }
    }
    return text;
  }
}

/** Impure on purpose: re-evaluated on each change detection and tracks the language signal. */
@Pipe({ name: 't', pure: false })
export class TranslatePipe implements PipeTransform {
  private readonly i18n = inject(I18nService);

  transform(key: string, params?: Record<string, string | number>): string {
    return this.i18n.t(key, params);
  }
}
