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
    const root = document.documentElement;
    root.setAttribute('data-dn-theme', theme);
    // Drives Material M3 `light-dark()` system tokens (must not be forced light on body).
    root.style.colorScheme = theme === 'nuit' ? 'dark' : 'light';
    const meta = document.querySelector('meta[name="theme-color"]');
    if (meta) {
      const surface =
        theme === 'nuit'
          ? '#121316'
          : theme === 'contraste'
            ? '#ffffff'
            : this.primaryColor();
      meta.setAttribute('content', surface);
    }
  }

  cycle(): void {
    const order: DnTheme[] = ['nova', 'nuit', 'contraste'];
    const i = order.indexOf(this.theme());
    this.setTheme(order[(i + 1) % order.length]);
  }
}
