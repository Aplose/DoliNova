/** UUID v7 (time-ordered) — idempotency key `opId`. */
export function uuidv7(): string {
  const bytes = new Uint8Array(16);
  crypto.getRandomValues(bytes);
  const ts = BigInt(Date.now());
  bytes[0] = Number((ts >> 40n) & 0xffn);
  bytes[1] = Number((ts >> 32n) & 0xffn);
  bytes[2] = Number((ts >> 24n) & 0xffn);
  bytes[3] = Number((ts >> 16n) & 0xffn);
  bytes[4] = Number((ts >> 8n) & 0xffn);
  bytes[5] = Number(ts & 0xffn);
  bytes[6] = (bytes[6] & 0x0f) | 0x70;
  bytes[8] = (bytes[8] & 0x3f) | 0x80;
  const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
  return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/** Random 4-hex-digit device uid, e.g. `7F3A`. */
export function randomDeviceUid(): string {
  const b = new Uint8Array(2);
  crypto.getRandomValues(b);
  return Array.from(b, (x) => x.toString(16).padStart(2, '0')).join('').toUpperCase();
}

export const TMP_PREFIX = 'tmp:';

export function isLocalId(id: unknown): id is string {
  return typeof id === 'string' && id.startsWith(TMP_PREFIX);
}

export function makeLocalId(deviceId: string, element: string, seq: number): string {
  return `${TMP_PREFIX}${deviceId}:${element}:${seq}`;
}

/** Element → prefix used in temporary references (registre: TI = tiers). */
const REF_PREFIX: Record<string, string> = { societe: 'TI' };

export function makeTempRef(deviceUid: string, element: string, seq: number): string {
  const prefix = REF_PREFIX[element] ?? element.slice(0, 2).toUpperCase();
  return `~${prefix}-${deviceUid}-${String(seq).padStart(4, '0')}`;
}

/** Recursively replaces every string equal to `from` by `to`. */
export function replaceDeep<T>(value: T, from: string, to: unknown): T {
  if (value === from) {
    return to as T;
  }
  if (Array.isArray(value)) {
    return value.map((v) => replaceDeep(v, from, to)) as unknown as T;
  }
  if (value && typeof value === 'object') {
    const out: Record<string, unknown> = {};
    for (const [k, v] of Object.entries(value as Record<string, unknown>)) {
      out[k] = replaceDeep(v, from, to);
    }
    return out as T;
  }
  return value;
}

/** Back-off delay in ms for the given attempt count (1s, 2s, 4s … max 60s). */
export function backoffMs(attempts: number): number {
  return Math.min(60_000, 1000 * 2 ** Math.max(0, attempts - 1));
}
