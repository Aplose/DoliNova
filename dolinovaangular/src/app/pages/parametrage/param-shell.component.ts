import { ChangeDetectionStrategy, Component, computed, inject } from '@angular/core';
import { MatIconModule } from '@angular/material/icon';
import { RouterLink, RouterLinkActive, RouterOutlet } from '@angular/router';
import { GatewayService } from '../../core/gateway.service';
import { I18nService, TranslatePipe } from '../../i18n/i18n.service';

@Component({
  selector: 'dn-param-shell',
  changeDetection: ChangeDetectionStrategy.OnPush,
  imports: [RouterOutlet, RouterLink, RouterLinkActive, MatIconModule, TranslatePipe],
  template: `
    <header class="dn-param-head">
      <h1><mat-icon>settings</mat-icon> {{ 'param.title' | t }}</h1>
      <p>{{ 'param.subtitle' | t }}</p>
      @if (adminKind()) {
        <p class="dn-admin-kind">{{ adminKind() }}</p>
      }
      <nav class="dn-param-nav" aria-label="Paramétrage">
        <a routerLink="/parametrage/general" routerLinkActive="active">{{ 'param.general' | t }}</a>
        <a routerLink="/parametrage/modules" routerLinkActive="active">{{ 'param.modules' | t }}</a>
        <a routerLink="/users" routerLinkActive="active">{{ 'users.title' | t }}</a>
        <a routerLink="/groups" routerLinkActive="active">{{ 'groups.title' | t }}</a>
        <a routerLink="/parametrage/dashboard" routerLinkActive="active">{{ 'param.dashboard' | t }}</a>
        @if (canManageEntities() || canImportEntities()) {
          <a routerLink="/parametrage/entities" routerLinkActive="active">{{ 'param.entities' | t }}</a>
        }
        @if (canImportEntities()) {
          <a routerLink="/parametrage/entities/import" routerLinkActive="active">{{ 'param.entities.import' | t }}</a>
        }
        <a routerLink="/parametrage/ecrans" routerLinkActive="active">{{ 'param.ecrans' | t }}</a>
        <a routerLink="/parametrage/extrafields" routerLinkActive="active">{{ 'param.extrafields' | t }}</a>
        <a routerLink="/parametrage/devices" routerLinkActive="active">{{ 'param.devices' | t }}</a>
        <a routerLink="/parametrage/sync" routerLinkActive="active">{{ 'param.sync' | t }}</a>
        <a routerLink="/parametrage/ia" routerLinkActive="active">{{ 'param.ia' | t }}</a>
        <a routerLink="/parametrage/check-module" routerLinkActive="active">{{ 'param.check' | t }}</a>
      </nav>
    </header>
    <div class="dn-param-body">
      <router-outlet />
    </div>
  `,
  styles: `
    :host {
      display: block;
    }
    .dn-param-head {
      position: sticky;
      top: 0;
      z-index: 2;
      margin: -16px -16px 16px;
      padding: 16px 16px 12px;
      background: color-mix(in srgb, var(--mat-sys-surface) 92%, transparent);
      backdrop-filter: blur(8px);
      h1 {
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0 0 4px;
        font: var(--mat-sys-headline-small);
      }
      p {
        margin: 0 0 8px;
        color: var(--mat-sys-on-surface-variant);
      }
      .dn-admin-kind {
        font: var(--mat-sys-label-large);
        color: var(--mat-sys-primary);
      }
    }
    .dn-param-nav {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      a {
        text-decoration: none;
        padding: 8px 14px;
        border-radius: 999px;
        color: var(--mat-sys-on-surface);
        background: color-mix(in srgb, var(--mat-sys-primary) 8%, transparent);
        &.active {
          background: var(--mat-sys-primary);
          color: var(--mat-sys-on-primary);
        }
      }
    }
    .dn-param-body {
      min-height: 420px;
    }
  `,
})
export class ParamShellComponent {
  private readonly gateway = inject(GatewayService);
  private readonly i18n = inject(I18nService);

  readonly canManageEntities = computed(() => !!this.gateway.whoamiData()?.canManageEntities);
  readonly canImportEntities = computed(() => !!this.gateway.whoamiData()?.canImportEntities);

  readonly adminKind = computed(() => {
    const w = this.gateway.whoamiData();
    if (w?.superAdmin) {
      return this.i18n.t('param.admin.super');
    }
    if (w?.entityAdmin) {
      return this.i18n.t('param.admin.entity', { label: w.entity?.label || `#${w.entity?.id ?? ''}` });
    }
    return '';
  });
}
