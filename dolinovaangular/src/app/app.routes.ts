import { inject } from '@angular/core';
import { CanActivateFn, Router, Routes } from '@angular/router';
import { adminGuard } from './core/admin.guard';
import { DeviceService } from './core/device.service';
import { GatewayService } from './core/gateway.service';
import { ClassicEmbedComponent } from './pages/classic-embed.component';
import { EntityDetailComponent } from './pages/entity-detail.component';
import { EntityListComponent } from './pages/entity-list.component';
import { GroupDetailComponent } from './pages/groups/group-detail.component';
import { GroupListComponent } from './pages/groups/group-list.component';
import { HomeComponent } from './pages/home.component';
import { PairComponent } from './pages/pair.component';
import { SyncCenterComponent } from './pages/sync-center.component';
import { UserDetailComponent } from './pages/users/user-detail.component';
import { UserListComponent } from './pages/users/user-list.component';
import { PARAMETRAGE_ROUTES } from './pages/parametrage/param.routes';

/** In device mode (public/app.php) an unpaired app only shows the pairing screen. */
const pairedGuard: CanActivateFn = () => {
  const gateway = inject(GatewayService);
  const device = inject(DeviceService);
  return gateway.mode() === 'device' && !device.token() ? inject(Router).createUrlTree(['/pair']) : true;
};

/**
 * Hash routes: `#/societe`, `#/contact`, `#/home`, `#/parametrage/*`, …
 * Primary nav pages are eager (no blank flash / layout jump while a chunk loads).
 */
export const routes: Routes = [
  { path: '', pathMatch: 'full', redirectTo: 'home' },
  { path: 'societe', component: EntityListComponent, data: { element: 'societe' }, canActivate: [pairedGuard] },
  {
    path: 'societe/new',
    component: EntityDetailComponent,
    data: { element: 'societe', mode: 'new' },
    canActivate: [pairedGuard],
  },
  {
    path: 'societe/:id',
    component: EntityDetailComponent,
    data: { element: 'societe', mode: 'view' },
    canActivate: [pairedGuard],
  },
  { path: 'contact', component: EntityListComponent, data: { element: 'contact' }, canActivate: [pairedGuard] },
  {
    path: 'contact/new',
    component: EntityDetailComponent,
    data: { element: 'contact', mode: 'new' },
    canActivate: [pairedGuard],
  },
  {
    path: 'contact/:id',
    component: EntityDetailComponent,
    data: { element: 'contact', mode: 'view' },
    canActivate: [pairedGuard],
  },
  { path: 'users', component: UserListComponent, canActivate: [pairedGuard] },
  { path: 'users/new', component: UserDetailComponent, data: { mode: 'new' }, canActivate: [pairedGuard] },
  { path: 'users/:id', component: UserDetailComponent, data: { mode: 'view' }, canActivate: [pairedGuard] },
  { path: 'groups', component: GroupListComponent, canActivate: [pairedGuard] },
  { path: 'groups/new', component: GroupDetailComponent, data: { mode: 'new' }, canActivate: [pairedGuard] },
  { path: 'groups/:id', component: GroupDetailComponent, data: { mode: 'view' }, canActivate: [pairedGuard] },
  { path: 'sync', component: SyncCenterComponent, canActivate: [pairedGuard] },
  { path: 'pair', component: PairComponent },
  {
    path: 'parametrage',
    canActivate: [adminGuard],
    // One lazy boundary for the whole settings area; children are eager (no tab flash).
    loadChildren: () => Promise.resolve(PARAMETRAGE_ROUTES),
  },
  { path: 'home', component: HomeComponent, canActivate: [pairedGuard] },
  { path: 'classic', component: ClassicEmbedComponent, canActivate: [pairedGuard] },
  { path: '**', redirectTo: 'home' },
];
