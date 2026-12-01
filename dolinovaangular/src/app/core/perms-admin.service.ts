import { Injectable, inject } from '@angular/core';
import { PermMatrixRow, PermModule } from './models';
import { GatewayService } from './gateway.service';

export interface PermMatrixPayload {
  userId?: number;
  groupId?: number;
  advancedEnabled: boolean;
  modules: PermModule[];
  rights: PermMatrixRow[];
  canWrite: boolean;
}

@Injectable({ providedIn: 'root' })
export class PermsAdminService {
  private readonly gateway = inject(GatewayService);

  catalog() {
    return this.gateway.call<{ advancedEnabled: boolean; modules: PermModule[] }>({ action: 'perms.catalog' });
  }

  userGet(id: number) {
    return this.gateway.call<PermMatrixPayload>({ action: 'perms.userGet', params: { id } });
  }

  userSet(id: number, opts: { grant: boolean; rightId?: number; module?: string }) {
    return this.gateway.call<PermMatrixPayload>({
      action: 'perms.userSet',
      params: { id, grant: opts.grant, rightId: opts.rightId, module: opts.module },
    });
  }

  groupGet(id: number) {
    return this.gateway.call<PermMatrixPayload>({ action: 'perms.groupGet', params: { id } });
  }

  groupSet(id: number, opts: { grant: boolean; rightId?: number; module?: string }) {
    return this.gateway.call<PermMatrixPayload>({
      action: 'perms.groupSet',
      params: { id, grant: opts.grant, rightId: opts.rightId, module: opts.module },
    });
  }

  getAdvanced() {
    return this.gateway.call<{ enabled: boolean }>({ action: 'perms.getAdvanced' });
  }

  setAdvanced(enabled: boolean) {
    return this.gateway.call<{ enabled: boolean }>({ action: 'perms.setAdvanced', params: { enabled } });
  }
}
