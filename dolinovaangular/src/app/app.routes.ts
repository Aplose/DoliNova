import { inject } from '@angular/core';
import { CanActivateFn, Router, Routes } from '@angular/router';
import { adminGuard } from './core/admin.guard';
import { DeviceService } from './core/device.service';
import { GatewayService } from './core/gateway.service';
import { ClassicEmbedComponent } from './pages/classic-embed.component';
import { DocumentDetailComponent } from './pages/document-detail.component';
import { EntityDetailComponent } from './pages/entity-detail.component';
import { EntityListComponent } from './pages/entity-list.component';
import { GroupDetailComponent } from './pages/groups/group-detail.component';
import { GroupListComponent } from './pages/groups/group-list.component';
import { HomeComponent } from './pages/home.component';
import { PairComponent } from './pages/pair.component';
import { SyncCenterComponent } from './pages/sync-center.component';
import { UserDetailComponent } from './pages/users/user-detail.component';
import { UserListComponent } from './pages/users/user-list.component';
import { WhatsNewComponent } from './pages/whats-new.component';
import { PARAMETRAGE_ROUTES } from './pages/parametrage/param.routes';

const DOCUMENT_ELEMENTS = ['propal', 'commande', 'facture', 'order_supplier', 'invoice_supplier', 'shipping'] as const;

function documentRoutes(): Routes {
  const out: Routes = [];
  for (const element of DOCUMENT_ELEMENTS) {
    out.push({
      path: `${element}/new`,
      component: DocumentDetailComponent,
      data: { element, mode: 'new' },
      canActivate: [pairedGuard],
    });
    out.push({
      path: `${element}/:id`,
      component: DocumentDetailComponent,
      data: { element, mode: 'view' },
      canActivate: [pairedGuard],
    });
  }
  return out;
}

/** In device mode (public/app.php) an unpaired app only shows the pairing screen. */
const pairedGuard: CanActivateFn = () => {
  const gateway = inject(GatewayService);
  const device = inject(DeviceService);
  return gateway.mode() === 'device' && !device.token() ? inject(Router).createUrlTree(['/pair']) : true;
};

/**
 * Hash routes: `#/home`, `#/product`, `#/:element`, `#/parametrage/*`, …
 * Static admin routes stay ahead of the dynamic `/:element` catch-all.
 * Primary nav pages are eager (no blank flash / layout jump while a chunk loads).
 */
export const routes: Routes = [
  { path: '', pathMatch: 'full', redirectTo: 'home' },
  { path: 'users', component: UserListComponent, canActivate: [pairedGuard] },
  { path: 'users/new', component: UserDetailComponent, data: { mode: 'new' }, canActivate: [pairedGuard] },
  { path: 'users/:id', component: UserDetailComponent, data: { mode: 'view' }, canActivate: [pairedGuard] },
  { path: 'groups', component: GroupListComponent, canActivate: [pairedGuard] },
  { path: 'groups/new', component: GroupDetailComponent, data: { mode: 'new' }, canActivate: [pairedGuard] },
  { path: 'groups/:id', component: GroupDetailComponent, data: { mode: 'view' }, canActivate: [pairedGuard] },
  { path: 'sync', component: SyncCenterComponent, canActivate: [pairedGuard] },
  { path: 'whats-new', component: WhatsNewComponent, canActivate: [pairedGuard] },
  { path: 'pair', component: PairComponent },
  {
    path: 'parametrage',
    canActivate: [adminGuard],
    // One lazy boundary for the whole settings area; children are eager (no tab flash).
    loadChildren: () => Promise.resolve(PARAMETRAGE_ROUTES),
  },
  { path: 'home', component: HomeComponent, canActivate: [pairedGuard] },
  { path: 'classic', component: ClassicEmbedComponent, canActivate: [pairedGuard] },
  // Commercial documents (header + lines) before the generic detail catch-all
  ...documentRoutes(),
  // Dynamic object routes (descriptor-driven): product, societe, contact, …
  { path: ':element', component: EntityListComponent, canActivate: [pairedGuard] },
  {
    path: ':element/new',
    component: EntityDetailComponent,
    data: { mode: 'new' },
    canActivate: [pairedGuard],
  },
  {
    path: ':element/:id',
    component: EntityDetailComponent,
    data: { mode: 'view' },
    canActivate: [pairedGuard],
  },
  { path: '**', redirectTo: 'home' },
];
