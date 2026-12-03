import { Routes } from '@angular/router';
import { ParamCheckModuleComponent } from './param-check-module.component';
import { ParamDashboardComponent } from './param-dashboard.component';
import { ParamDevicesComponent } from './param-devices.component';
import { ParamEcransComponent } from './param-ecrans.component';
import { ParamEntitiesComponent } from './param-entities.component';
import { ParamEntityImportComponent } from './param-entity-import.component';
import { ParamExtrafieldsComponent } from './param-extrafields.component';
import { ParamGeneralComponent } from './param-general.component';
import { ParamIaComponent } from './param-ia.component';
import { ParamModuleConfigComponent } from './param-module-config.component';
import { ParamModulesComponent } from './param-modules.component';
import { ParamShellComponent } from './param-shell.component';
import { ParamSyncComponent } from './param-sync.component';

/**
 * Eager routes (no loadComponent): switching tabs must not blank the outlet while a chunk downloads.
 */
export const PARAMETRAGE_ROUTES: Routes = [
  {
    path: '',
    component: ParamShellComponent,
    children: [
      { path: '', pathMatch: 'full', redirectTo: 'general' },
      { path: 'general', component: ParamGeneralComponent },
      { path: 'modules', component: ParamModulesComponent },
      { path: 'modules/:id', component: ParamModuleConfigComponent },
      { path: 'dashboard', component: ParamDashboardComponent },
      { path: 'entities/import', component: ParamEntityImportComponent },
      { path: 'entities', component: ParamEntitiesComponent },
      { path: 'ecrans', component: ParamEcransComponent },
      { path: 'extrafields', component: ParamExtrafieldsComponent },
      { path: 'devices', component: ParamDevicesComponent },
      { path: 'sync', component: ParamSyncComponent },
      { path: 'ia', component: ParamIaComponent },
      { path: 'check-module', component: ParamCheckModuleComponent },
    ],
  },
];
