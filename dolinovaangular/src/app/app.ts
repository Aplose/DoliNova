import { BreakpointObserver } from '@angular/cdk/layout';
import {
  afterNextRender,
  ChangeDetectionStrategy,
  Component,
  computed,
  effect,
  inject,
  Injector,
  signal,
  untracked,
} from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { MatBadgeModule } from '@angular/material/badge';
import { MatButtonModule } from '@angular/material/button';
import { MatDialog, MatDialogModule } from '@angular/material/dialog';
import { MatExpansionModule } from '@angular/material/expansion';
import { MatIconModule } from '@angular/material/icon';
import { MatListModule } from '@angular/material/list';
import { MatMenuModule } from '@angular/material/menu';
import { MatSidenavModule } from '@angular/material/sidenav';
import { MatSnackBar, MatSnackBarModule } from '@angular/material/snack-bar';
import { MatToolbarModule } from '@angular/material/toolbar';
import { MatTooltipModule } from '@angular/material/tooltip';
import { NavigationEnd, Router, RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { filter, firstValueFrom, map } from 'rxjs';
import { CatalogMenuGroup } from './core/models';
import { AdminAjaxService } from './core/admin-ajax.service';
import { BootService } from './core/boot.service';
import { appAssetUrl, reloadSessionShell } from './core/config';
import { ConnectivityService } from './core/connectivity.service';
import { GatewayService } from './core/gateway.service';
import { DnIconColorizerService } from './core/icon-colorizer.service';
import { MetaService } from './core/meta.service';
import { OutboxService } from './core/outbox.service';
import { PwaService } from './core/pwa.service';
import { SyncService } from './core/sync.service';
import { ThemeService } from './core/theme.service';
import { I18nService, TranslatePipe } from './i18n/i18n.service';
import { LoginDialogComponent } from './shell/login-dialog.component';
import { RevokedComponent } from './shell/revoked.component';
import { SearchDialogComponent } from './shell/search-dialog.component';
import { APP_VERSION } from './version';

@Component({
  selector: 'app-root',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [
    RouterOutlet,
    RouterLink,
    RouterLinkActive,
    MatToolbarModule,
    MatSidenavModule,
    MatListModule,
    MatExpansionModule,
    MatIconModule,
    MatButtonModule,
    MatBadgeModule,
    MatTooltipModule,
    MatMenuModule,
    MatDialogModule,
    MatSnackBarModule,
    TranslatePipe,
    RevokedComponent,
  ],
  templateUrl: './app.html',
  styleUrl: './app.scss',
})
export class App {
  private readonly breakpoints = inject(BreakpointObserver);
  private readonly boot = inject(BootService);
  private readonly dialog = inject(MatDialog);
  private readonly snack = inject(MatSnackBar);
  private readonly ajax = inject(AdminAjaxService);
  private readonly router = inject(Router);
  private readonly injector = inject(Injector);
  private readonly iconColorizer = inject(DnIconColorizerService);
  readonly i18n = inject(I18nService);
  readonly connectivity = inject(ConnectivityService);
  readonly gateway = inject(GatewayService);
  readonly outbox = inject(OutboxService);
  readonly sync = inject(SyncService);
  readonly meta = inject(MetaService);
  readonly pwa = inject(PwaService);
  readonly theme = inject(ThemeService);

  readonly version = APP_VERSION;
  readonly brandIconUrl = appAssetUrl('icons/icon48.png');
  readonly brandTitle = this.theme.brandTitle;
  readonly drawerOpen = signal(false);
  /** Accordion: only one category open at a time (null = all collapsed). */
  readonly expandedGroup = signal<string | null>(null);
  /** Current hash route path without query (e.g. `/shipping/12`). */
  readonly currentPath = signal(this.router.url.split('?')[0] || '/home');
  /** Full router URL including query (classic embed title, etc.). */
  readonly currentUrl = signal(this.router.url || '/home');
  private loginOpen = false;
  private userToggledGroup = false;

  readonly narrow = toSignal(this.breakpoints.observe('(max-width: 899.98px)').pipe(map((s) => s.matches)), {
    initialValue: false,
  });

  readonly menus = computed(() =>
    [...(this.meta.catalog()?.menus ?? [])].sort((a, b) => (a.position ?? 0) - (b.position ?? 0)),
  );

  /** Nested catalogue groups (CRM, Billing, …) + Paramétrage accordion when admin. */
  readonly menuGroups = computed((): CatalogMenuGroup[] => {
    void this.i18n.lang(); // recompute labels on language switch
    const fromApi = this.meta.catalog()?.menuGroups;
    let groups: CatalogMenuGroup[] = fromApi?.length
      ? [...fromApi]
      : this.menus().length
        ? [
            {
              id: 'other',
              label: 'Menu',
              icon: 'folder',
              position: 100,
              items: this.menus(),
            },
          ]
        : [];

    // Drop any gateway "settings" stub; we inject the real screens client-side (rights-aware).
    groups = groups.filter((g) => g.id !== 'settings');
    if (this.showParamMenu()) {
      const items = [
        {
          id: 'param-general',
          label: this.i18n.t('param.general'),
          route: '/parametrage/general',
          icon: 'tune',
          position: 10,
          group: 'settings',
        },
        {
          id: 'param-modules',
          label: this.i18n.t('param.modules'),
          route: '/parametrage/modules',
          icon: 'extension',
          position: 20,
          group: 'settings',
        },
        {
          id: 'param-users',
          label: this.i18n.t('users.title'),
          route: '/users',
          icon: 'people',
          position: 24,
          group: 'settings',
        },
        {
          id: 'param-groups',
          label: this.i18n.t('groups.title'),
          route: '/groups',
          icon: 'groups',
          position: 26,
          group: 'settings',
        },
        {
          id: 'param-dashboard',
          label: this.i18n.t('param.dashboard'),
          route: '/parametrage/dashboard',
          icon: 'dashboard_customize',
          position: 30,
          group: 'settings',
        },
      ];
      if (this.who()?.canManageEntities || this.who()?.canImportEntities) {
        items.push({
          id: 'param-entities',
          label: this.i18n.t('param.entities'),
          route: '/parametrage/entities',
          icon: 'apartment',
          position: 40,
          group: 'settings',
        });
      }
      if (this.who()?.canImportEntities) {
        items.push({
          id: 'param-entities-import',
          label: this.i18n.t('param.entities.import'),
          route: '/parametrage/entities/import',
          icon: 'file_download',
          position: 41,
          group: 'settings',
        });
      }
      items.push(
        {
          id: 'param-ecrans',
          label: this.i18n.t('param.ecrans'),
          route: '/parametrage/ecrans',
          icon: 'view_quilt',
          position: 50,
          group: 'settings',
        },
        {
          id: 'param-extrafields',
          label: this.i18n.t('param.extrafields'),
          route: '/parametrage/extrafields',
          icon: 'playlist_add',
          position: 55,
          group: 'settings',
        },
        {
          id: 'param-devices',
          label: this.i18n.t('param.devices'),
          route: '/parametrage/devices',
          icon: 'phonelink_setup',
          position: 56,
          group: 'settings',
        },
        {
          id: 'param-sync',
          label: this.i18n.t('param.sync'),
          route: '/parametrage/sync',
          icon: 'cloud_sync',
          position: 57,
          group: 'settings',
        },
        {
          id: 'param-ia',
          label: this.i18n.t('param.ia'),
          route: '/parametrage/ia',
          icon: 'smart_toy',
          position: 60,
          group: 'settings',
        },
        {
          id: 'param-check',
          label: this.i18n.t('param.check'),
          route: '/parametrage/check-module',
          icon: 'health_and_safety',
          position: 70,
          group: 'settings',
        },
      );
      groups.push({
        id: 'settings',
        label: this.i18n.t('nav.parametrage'),
        icon: 'settings',
        position: 95,
        items,
      });
    }

    return groups.sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
  });

  /** Bottom nav: home + up to 3 catalogue shortcuts + sync. */
  readonly bottomItems = computed(() => {
    const items: Array<{ route: string; icon: string; labelKey: string; label?: string }> = [
      { route: '/home', icon: 'dashboard', labelKey: 'nav.home' },
    ];
    for (const m of this.menus().slice(0, 3)) {
      items.push({ route: m.route, icon: m.icon || 'folder', labelKey: '', label: m.label });
    }
    items.push({ route: '/sync', icon: 'sync', labelKey: 'nav.syncCenter' });
    return items;
  });

  readonly problemCount = computed(
    () => this.outbox.ops().filter((o) => o.status === 'error' || o.status === 'conflict').length,
  );

  readonly busy = computed(() => this.sync.pulling() || this.outbox.flushing());
  readonly who = computed(() => this.gateway.whoamiData());

  readonly userLabel = computed(() => {
    const u = this.who()?.user;
    if (!u) {
      return '';
    }
    const name = [u.firstname, u.lastname].filter(Boolean).join(' ').trim();
    return name || u.login || '';
  });

  readonly entityLabel = computed(() => this.who()?.entity?.label ?? '');
  readonly deviceLabel = computed(() => this.who()?.device?.label ?? null);
  readonly userTooltip = computed(() => [this.userLabel(), this.entityLabel()].filter(Boolean).join(' — '));

  readonly showParamMenu = computed(() => {
    if (this.gateway.mode() !== 'session') {
      return false;
    }
    const w = this.who();
    return !!(w?.user?.admin || w?.rights?.['dolinova']?.['admin']);
  });

  readonly canLogout = computed(() => this.gateway.mode() === 'session');

  readonly entities = computed(() => this.who()?.entities ?? []);
  readonly canSwitchEntity = computed(
    () => this.gateway.mode() === 'session' && this.entities().filter((e) => e.active !== false).length > 1,
  );

  readonly canUseClassic = computed(() => {
    if (this.gateway.mode() !== 'session') {
      return false;
    }
    const w = this.who();
    return !!(w?.canUseClassic || w?.user?.admin || w?.rights?.['dolinova']?.['legacy']);
  });

  readonly classicHomeUrl = computed(() => {
    const base = (window as any).__DOLINOVA__?.loginUrl || '/';
    return String(base).replace(/\/?$/, '/') + 'index.php';
  });

  /** Human label for the current screen (menu / catalog / static route). */
  readonly pageContext = computed(() => {
    void this.i18n.lang();
    void this.meta.catalog();
    return this.resolvePageContext(this.currentPath(), this.currentUrl());
  });

  /** Full chrome + browser title: `DoliNova — Shipping`. */
  readonly windowTitle = computed(() => {
    const brand = this.brandTitle() || 'DoliNova';
    const ctx = this.pageContext();
    return ctx ? `${brand} — ${ctx}` : brand;
  });

  constructor() {
    afterNextRender(() => {
      this.theme.init();
      this.iconColorizer.init();
      const onKey = (ev: KeyboardEvent) => {
        if ((ev.ctrlKey || ev.metaKey) && ev.key.toLowerCase() === 'k') {
          ev.preventDefault();
          this.openSearch();
        }
      };
      window.addEventListener('keydown', onKey);
    }, { injector: this.injector });
    effect(() => {
      const expired = this.gateway.sessionExpired();
      const mode = this.gateway.mode();
      untracked(() => {
        if (expired && mode === 'session' && !this.loginOpen) {
          void this.openLogin();
        }
      });
    });
    // Open the group that owns the current route (unless the user just collapsed it).
    effect(() => {
      const groups = this.menuGroups();
      const url = this.router.url.split('?')[0];
      untracked(() => {
        if (this.userToggledGroup) {
          return;
        }
        const match = groups.find((g) => g.items.some((m) => url === m.route || url.startsWith(m.route + '/')));
        if (match) {
          this.expandedGroup.set(match.id);
        }
      });
    });
    this.router.events.pipe(filter((e): e is NavigationEnd => e instanceof NavigationEnd)).subscribe((e) => {
      this.userToggledGroup = false;
      const full = e.urlAfterRedirects || '/home';
      const url = full.split('?')[0];
      this.currentUrl.set(full);
      this.currentPath.set(url || '/home');
      const match = this.menuGroups().find((g) =>
        g.items.some((m) => url === m.route || url.startsWith(m.route + '/')),
      );
      this.expandedGroup.set(match?.id ?? null);
    });
    effect(() => {
      document.title = this.windowTitle();
    });
  }

  /**
   * Resolve a readable screen name from the URL.
   * Prefer menu labels, then catalog object labels, then known static routes.
   */
  private resolvePageContext(path: string, fullUrl = ''): string {
    const url = (path || '/').split('?')[0];
    const clean = url.startsWith('/') ? url : `/${url}`;

    // Classic embed can pass ?title=…
    if (clean === '/classic' || clean.startsWith('/classic/')) {
      const q = (fullUrl.split('?')[1] || '');
      const params = new URLSearchParams(q);
      const titled = (params.get('title') || '').trim();
      if (titled) {
        return titled;
      }
    }

    // Longest matching menu item first (e.g. /parametrage/general before /parametrage).
    let best: { route: string; label: string } | null = null;
    for (const g of this.menuGroups()) {
      for (const m of g.items) {
        const route = m.route.startsWith('/') ? m.route : `/${m.route}`;
        if (clean === route || clean.startsWith(route + '/')) {
          if (!best || route.length > best.route.length) {
            best = { route, label: m.label };
          }
        }
      }
    }
    if (best) {
      return best.label;
    }

    const segments = clean.split('/').filter(Boolean);
    const head = segments[0] || 'home';

    const staticMap: Record<string, string> = {
      home: this.i18n.t('nav.home'),
      sync: this.i18n.t('nav.syncCenter'),
      'whats-new': this.i18n.t('nav.whatsNew'),
      pair: this.i18n.t('nav.pairing'),
      classic: this.i18n.t('nav.classic'),
      users: this.i18n.t('users.title'),
      groups: this.i18n.t('groups.title'),
      parametrage: this.i18n.t('nav.parametrage'),
    };
    if (staticMap[head]) {
      return staticMap[head];
    }

    const obj = this.meta.catalog()?.objects?.find((o) => o.element === head);
    if (obj?.label) {
      return obj.label;
    }
    const menu = this.menus().find((m) => m.route === `/${head}` || m.route === head);
    if (menu?.label) {
      return menu.label;
    }
    // Fallback: humanize the element key (shipping → Shipping).
    return head.replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase());
  }

  toggleDrawer(): void {
    this.drawerOpen.update((v) => !v);
  }

  onGroupOpened(id: string): void {
    this.userToggledGroup = true;
    this.expandedGroup.set(id);
  }

  onGroupClosed(id: string): void {
    if (this.expandedGroup() === id) {
      this.userToggledGroup = true;
      this.expandedGroup.set(null);
    }
  }

  onNavigate(): void {
    if (this.narrow()) {
      this.drawerOpen.set(false);
    }
  }

  async syncNow(): Promise<void> {
    await this.boot.refresh();
  }

  toggleLang(): void {
    this.i18n.set(this.i18n.lang() === 'fr' ? 'en' : 'fr');
  }

  update(): void {
    void this.pwa.updateAndReload();
  }

  login(): void {
    void this.openLogin();
  }

  async logout(): Promise<void> {
    if (!this.canLogout()) {
      return;
    }
    try {
      await this.gateway.call({ action: 'session.logout', opId: crypto.randomUUID?.() ?? String(Date.now()) });
    } catch {
      /* still clear UI */
    }
    this.gateway.whoamiData.set(null);
    this.gateway.sessionExpired.set(true);
    void this.openLogin();
  }

  async switchEntity(id: number): Promise<void> {
    if (!this.canSwitchEntity() || id === this.who()?.entity?.id) {
      return;
    }
    if (this.outbox.hasBlockingOps()) {
      this.snack.open(this.i18n.t('entity.switchBlockedOutbox'), undefined, { duration: 5500 });
      return;
    }
    const env = await this.gateway.call<{ entity: { id: number; label: string } }>({
      action: 'entity.switch',
      params: { id },
    });
    if (!env.ok) {
      this.snack.open(env.errors?.[0]?.message || this.i18n.t('common.error'), undefined, { duration: 4500 });
      return;
    }
    // Full reload so PHP reinjects entity/scope (hash-only replace would keep the old entity).
    reloadSessionShell('#/home');
  }

  dismissSessionBanner(): void {
    this.gateway.clearSessionExpired();
  }

  openSearch(): void {
    this.dialog.open(SearchDialogComponent, {
      width: '560px',
      autoFocus: 'input',
    });
  }

  private async openLogin(): Promise<void> {
    if (this.loginOpen || this.gateway.mode() !== 'session') {
      return;
    }
    this.loginOpen = true;
    try {
      let captchaRequired = false;
      let captchaImageUrl = '';
      try {
        const status = await this.ajax.get<{
          captcha_required?: boolean;
          captcha_image_url?: string;
          logged_in?: boolean;
        }>('session_auth', 'status');
        if (status?.logged_in) {
          this.gateway.clearSessionExpired();
          await this.boot.start();
          return;
        }
        captchaRequired = !!status?.captcha_required;
        captchaImageUrl = status?.captcha_image_url || '';
      } catch {
        /* open dialog anyway */
      }
      const ref = this.dialog.open(LoginDialogComponent, {
        disableClose: true,
        data: { captchaRequired, captchaImageUrl },
      });
      const ok = await firstValueFrom(ref.afterClosed());
      if (ok) {
        this.gateway.clearSessionExpired();
        await this.boot.start();
      }
    } finally {
      this.loginOpen = false;
    }
  }
}
