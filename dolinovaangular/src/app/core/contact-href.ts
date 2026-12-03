/** Build safe clickable hrefs for Dolibarr contact widgets (url / phone / email). */

export type ContactHrefKind = 'url' | 'phone' | 'email';

/**
 * Return an href for the given widget kind, or `null` if the value cannot be linked safely.
 * - url → http(s) only (adds https:// when the scheme is missing); blocks javascript: etc.
 * - phone → tel: with digits / leading +
 * - email → mailto:
 */
export function contactHref(kind: ContactHrefKind, raw: unknown): string | null {
  if (raw === null || raw === undefined) {
    return null;
  }
  const value = String(raw).trim();
  if (value === '') {
    return null;
  }

  if (kind === 'email') {
    const addr = value.toLowerCase().startsWith('mailto:') ? value.slice(7).trim() : value;
    if (addr === '' || /\s/.test(addr) || !addr.includes('@')) {
      return null;
    }
    return `mailto:${addr}`;
  }

  if (kind === 'phone') {
    // Keep leading +, strip spaces / punctuation for the dialer.
    const tel = value.replace(/[^\d+]/g, '');
    if (tel === '' || tel === '+') {
      return null;
    }
    return `tel:${tel}`;
  }

  // url
  let candidate = value;
  if (!/^[a-z][a-z0-9+.-]*:/i.test(candidate)) {
    candidate = `https://${candidate}`;
  }
  try {
    const u = new URL(candidate);
    if (u.protocol !== 'http:' && u.protocol !== 'https:') {
      return null;
    }
    return u.toString();
  } catch {
    return null;
  }
}

/** Map schema widget/type/key to a contact href kind when applicable. */
export function contactHrefKindOf(widget: string, type?: string, key?: string): ContactHrefKind | null {
  const w = (widget || '').toLowerCase();
  const t = (type || '').toLowerCase();
  const k = (key || '').toLowerCase();
  if (w === 'email' || w === 'mail' || t === 'email' || t === 'mail' || k === 'email' || k.endsWith('_email')) {
    return 'email';
  }
  if (w === 'phone' || t === 'phone' || /^(phone|fax)/.test(k)) {
    return 'phone';
  }
  if (w === 'url' || t === 'url' || k === 'url' || k === 'website' || k.endsWith('_url')) {
    return 'url';
  }
  return null;
}
