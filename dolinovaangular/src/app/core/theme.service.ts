import { Injectable, signal } from '@angular/core';
import { runtimeConfig } from './config';

export type DnTheme = 'nova' | 'nuit' | 'contraste';

const STORAGE_KEY = 'dn.theme';

@Injectable({ providedIn: 'root' })
export class ThemeService {
  readonly theme = signal<DnTheme>('nova');
  readonly brandTitle = signal('DoliNova');
  readonly primaryColor = signal('#1565c0');

  init(): void {
    const brand = runtimeConfig().brand;
    if (brand?.title) {
      this.brandTitle.set(brand.title);
      // document.title is owned by App.windowTitle (brand — page context).
    }
    if (brand?.primaryColor && /^#[0-9A-Fa-f]{6}$/.test(brand.primaryColor)) {
      this.primaryColor.set(brand.primaryColor);
      document.documentElement.style.setProperty('--dn-brand-primary', brand.primaryColor);
      const meta = document.querySelector('meta[name="theme-color"]');
      if (meta) {
        meta.setAttribute('content', brand.primaryColor);
      }
    }
    const stored = (localStorage.getItem(STORAGE_KEY) || brand?.themeDefault || 'nova') as DnTheme;
    this.setTheme(stored);
  }

  setTheme(theme: DnTheme): void {
    if (!['nova', 'nuit', 'contraste'].includes(theme)) {
      theme = 'nova';
    }
    this.theme.set(theme);
    localStorage.setItem(STORAGE_KEY, theme);
    document.documentElement.setAttribute('data-dn-theme', theme);
    document.documentElement.style.colorScheme = theme === 'nuit' ? 'dark' : 'light';
  }

  cycle(): void {
    const order: DnTheme[] = ['nova', 'nuit', 'contraste'];
    const i = order.indexOf(this.theme());
    this.setTheme(order[(i + 1) % order.length]);
  }
}
