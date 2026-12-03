import { Injectable, inject } from '@angular/core';
import { moduleUrl } from './config';
import { GatewayService } from './gateway.service';

export type AdminEndpoint = 'parametrage' | 'check-module' | 'session_auth';

/** Session-cookie AJAX bridge to module PHP admin/auth endpoints (never REST). */
@Injectable({ providedIn: 'root' })
export class AdminAjaxService {
  private readonly gateway = inject(GatewayService);

  private url(endpoint: AdminEndpoint, action: string, extra?: Record<string, string | number | boolean>): string {
    const base = new URL(`ajax/${endpoint}.php`, moduleUrl()).toString();
    const u = new URL(base);
    u.searchParams.set('action', action);
    for (const [k, v] of Object.entries(extra ?? {})) {
      if (v !== null && v !== undefined && v !== '') {
        u.searchParams.set(k, String(v));
      }
    }
    return u.toString();
  }

  async get<T = any>(
    endpoint: AdminEndpoint,
    action: string,
    extra?: Record<string, string | number | boolean>,
  ): Promise<T> {
    const res = await fetch(this.url(endpoint, action, extra), {
      method: 'GET',
      credentials: 'include',
      cache: 'no-store',
      headers: { Accept: 'application/json' },
    });
    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }
    return (await res.json()) as T;
  }

  async post<T = any>(
    endpoint: AdminEndpoint,
    action: string,
    body: unknown = {},
    extra?: Record<string, string | number | boolean>,
  ): Promise<T> {
    const base =
      body && typeof body === 'object' && !Array.isArray(body)
        ? { ...(body as Record<string, unknown>) }
        : { value: body };
    // Same CSRF token as gateway writes (session.whoami → csrfToken).
    const token = this.gateway.csrfToken();
    const payload = { ...base, ...(token ? { token } : {}) };
    const res = await fetch(this.url(endpoint, action, extra), {
      method: 'POST',
      credentials: 'include',
      cache: 'no-store',
      headers: { Accept: 'application/json', 'Content-Type': 'application/json; charset=utf-8' },
      body: JSON.stringify(payload),
    });
    if (!res.ok) {
      throw new Error(`HTTP ${res.status}`);
    }
    return (await res.json()) as T;
  }
}
