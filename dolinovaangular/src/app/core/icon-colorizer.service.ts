import { Injectable } from '@angular/core';

/** Shared icon → color map (Aplose modules pattern: DoliCarbon / DoliQMS). */
export const DN_ICON_COLORS: Record<string, string> = {
  home: '#1976d2',
  dashboard: '#1976d2',
  groups: '#6a1b9a',
  business: '#6a1b9a',
  person: '#00897b',
  person_add: '#00897b',
  group: '#6a1b9a',
  group_add: '#6a1b9a',
  security: '#455a64',
  sync: '#ef6c00',
  sync_alt: '#ef6c00',
  settings: '#546e7a',
  qr_code_2: '#3949ab',
  open_in_browser: '#5d4037',
  apartment: '#1565c0',
  swap_horiz: '#00838f',
  add: '#43a047',
  edit: '#ef6c00',
  delete: '#c62828',
  search: '#455a64',
  place: '#2e7d32',
  call: '#1565c0',
  mail: '#6a1b9a',
  cloud_off: '#c62828',
  cloud_done: '#2e7d32',
  account_circle: '#3949ab',
  trending_up: '#1976d2',
  people: '#00897b',
  person_off: '#8d6e63',
  storefront: '#6a1b9a',
  handshake: '#2e7d32',
  travel_explore: '#ef6c00',
  local_shipping: '#00838f',
  receipt_long: '#c62828',
  shopping_cart: '#6a1b9a',
  account_tree: '#1565c0',
  badge: '#00897b',
  admin_panel_settings: '#455a64',
  folder: '#6d4c41',
  expand_more: '#546e7a',
  tune: '#546e7a',
  extension: '#6a1b9a',
  dashboard_customize: '#1976d2',
  view_quilt: '#00838f',
  smart_toy: '#3949ab',
  health_and_safety: '#2e7d32',
};

export const DN_ICON_FALLBACK_PALETTE = [
  '#1e88e5',
  '#8e24aa',
  '#00897b',
  '#ef6c00',
  '#6d4c41',
  '#3949ab',
  '#2e7d32',
  '#c62828',
];

export function dnIconColor(iconName: string): string {
  const key = (iconName || '').trim();
  if (DN_ICON_COLORS[key]) {
    return DN_ICON_COLORS[key];
  }
  let hash = 0;
  for (let i = 0; i < key.length; i += 1) {
    hash = (hash << 5) - hash + key.charCodeAt(i);
    hash |= 0;
  }
  return DN_ICON_FALLBACK_PALETTE[Math.abs(hash) % DN_ICON_FALLBACK_PALETTE.length];
}

/** Colors every mat-icon in the app (menu, dashboard, lists) like other Aplose AppNg. */
@Injectable({ providedIn: 'root' })
export class DnIconColorizerService {
  private observer: MutationObserver | null = null;
  private initialized = false;

  init(): void {
    if (this.initialized || typeof window === 'undefined' || !document?.body) {
      return;
    }
    this.initialized = true;
    this.colorizeAllIcons(document.body);
    this.observer = new MutationObserver((mutations) => {
      for (const mutation of mutations) {
        mutation.addedNodes.forEach((node) => {
          if (node instanceof HTMLElement) {
            this.colorizeAllIcons(node);
          }
        });
      }
    });
    this.observer.observe(document.body, { childList: true, subtree: true });
  }

  private colorizeAllIcons(root: HTMLElement): void {
    const icons: HTMLElement[] = [];
    if (root.matches?.('mat-icon')) {
      icons.push(root);
    }
    root.querySelectorAll('mat-icon').forEach((el) => icons.push(el as HTMLElement));

    for (const iconEl of icons) {
      if (this.hasExplicitColor(iconEl)) {
        continue;
      }
      const iconName = this.resolveIconName(iconEl);
      if (!iconName) {
        continue;
      }
      iconEl.style.color = dnIconColor(iconName);
      iconEl.dataset['dnColorized'] = '1';
    }
  }

  private hasExplicitColor(iconEl: HTMLElement): boolean {
    if (iconEl.hasAttribute('color')) {
      return true;
    }
    if (iconEl.dataset['dnColorized'] === '1') {
      return false; // allow refresh of our own colors when icon text changes
    }
    if (iconEl.style.color) {
      return true;
    }
    const klass = iconEl.className || '';
    return klass.includes('mat-primary') || klass.includes('mat-accent') || klass.includes('mat-warn');
  }

  private resolveIconName(iconEl: HTMLElement): string {
    return (
      iconEl.getAttribute('fontIcon')?.trim() ||
      iconEl.getAttribute('data-mat-icon-name')?.trim() ||
      (iconEl.textContent || '').trim()
    );
  }
}
