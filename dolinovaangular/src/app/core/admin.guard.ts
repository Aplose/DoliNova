import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AdminAjaxService } from './admin-ajax.service';
import { GatewayService } from './gateway.service';

/** Cached after first successful check so tab switches stay sync (no await flash). */
let adminAccessCache: boolean | null = null;

/** Paramétrage is session + admin only (no device self-config). */
export const adminGuard: CanActivateFn = async () => {
  const gateway = inject(GatewayService);
  const ajax = inject(AdminAjaxService);
  const router = inject(Router);

  if (gateway.mode() === 'device') {
    return router.createUrlTree(['/home']);
  }

  if (adminAccessCache === true) {
    return true;
  }

  const who = gateway.whoamiData();
  if (who?.user?.admin || who?.rights?.['dolinova']?.['admin']) {
    adminAccessCache = true;
    return true;
  }

  try {
    const res = await ajax.get<{ success?: boolean; is_admin?: boolean }>('parametrage', 'access');
    if (res?.is_admin) {
      adminAccessCache = true;
      return true;
    }
  } catch {
    /* PHP enforces admin on save */
  }
  return router.createUrlTree(['/home']);
};
