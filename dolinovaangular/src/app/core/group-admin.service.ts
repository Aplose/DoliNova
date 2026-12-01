import { Injectable, inject } from '@angular/core';
import { AdminGroup } from './models';
import { GatewayService } from './gateway.service';

@Injectable({ providedIn: 'root' })
export class GroupAdminService {
  private readonly gateway = inject(GatewayService);

  list(params: { search?: string } = {}) {
    return this.gateway.call<{ items: AdminGroup[] }>({ action: 'group.list', params });
  }

  get(id: number) {
    return this.gateway.call<{ group: AdminGroup }>({ action: 'group.get', params: { id } });
  }

  create(fields: Record<string, unknown>) {
    return this.gateway.call<{ group: AdminGroup }>({ action: 'group.create', params: fields });
  }

  update(id: number, fields: Record<string, unknown>) {
    return this.gateway.call<{ group: AdminGroup }>({ action: 'group.update', params: { id, ...fields } });
  }

  delete(id: number) {
    return this.gateway.call<{ id: number }>({ action: 'group.delete', params: { id } });
  }

  setMembers(id: number, userIds: number[]) {
    return this.gateway.call<{ group: AdminGroup }>({ action: 'group.setMembers', params: { id, userIds } });
  }
}
