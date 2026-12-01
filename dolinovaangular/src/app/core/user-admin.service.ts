import { Injectable, inject } from '@angular/core';
import { AdminUser } from './models';
import { GatewayService } from './gateway.service';

@Injectable({ providedIn: 'root' })
export class UserAdminService {
  private readonly gateway = inject(GatewayService);

  list(params: { search?: string; page?: number; limit?: number; status?: number | null } = {}) {
    return this.gateway.call<{ items: AdminUser[]; total: number; page: number; limit: number }>({
      action: 'user.list',
      params,
    });
  }

  get(id: number) {
    return this.gateway.call<{ user: AdminUser }>({ action: 'user.get', params: { id } });
  }

  create(fields: Record<string, unknown>) {
    return this.gateway.call<{ user: AdminUser }>({ action: 'user.create', params: fields });
  }

  update(id: number, fields: Record<string, unknown>) {
    return this.gateway.call<{ user: AdminUser }>({ action: 'user.update', params: { id, ...fields } });
  }

  setStatus(id: number, status: number) {
    return this.gateway.call<{ user: AdminUser }>({ action: 'user.setStatus', params: { id, status } });
  }

  delete(id: number) {
    return this.gateway.call<{ id: number }>({ action: 'user.delete', params: { id } });
  }

  setPassword(id: number, password: string) {
    return this.gateway.call<{ id: number; ok: boolean }>({
      action: 'user.setPassword',
      params: { id, password },
    });
  }

  setGroups(id: number, groupIds: number[]) {
    return this.gateway.call<{ user: AdminUser }>({ action: 'user.setGroups', params: { id, groupIds } });
  }
}
