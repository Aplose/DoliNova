import { describe, expect, it } from 'vitest';
import { backoffMs, isLocalId, makeLocalId, makeTempRef, replaceDeep, uuidv7 } from './util';
import { parseInvitation } from '../pages/pair.component';

describe('util', () => {
  it('generates RFC 9562 UUID v7', () => {
    const id = uuidv7();
    expect(id).toMatch(/^[0-9a-f]{8}-[0-9a-f]{4}-7[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/);
    expect(uuidv7()).not.toBe(id);
  });

  it('builds temporary ids and references', () => {
    expect(makeLocalId('dev_7F3A', 'societe', 17)).toBe('tmp:dev_7F3A:societe:17');
    expect(isLocalId('tmp:dev_7F3A:societe:17')).toBe(true);
    expect(isLocalId(42)).toBe(false);
    expect(makeTempRef('7F3A', 'societe', 17)).toBe('~TI-7F3A-0017');
  });

  it('replaces ids deeply', () => {
    const out = replaceDeep({ id: 'tmp:a', values: { fk_soc: 'tmp:a', list: ['tmp:a', 'x'] } }, 'tmp:a', 42);
    expect(out).toEqual({ id: 42, values: { fk_soc: 42, list: [42, 'x'] } });
  });

  it('caps the back-off at 60 s', () => {
    expect(backoffMs(1)).toBe(1000);
    expect(backoffMs(3)).toBe(4000);
    expect(backoffMs(20)).toBe(60000);
  });

  it('parses pairing invitations', () => {
    expect(parseInvitation('482913')).toEqual({ code: '482913' });
    const token = 'a'.repeat(32);
    expect(parseInvitation(token)).toEqual({ inviteToken: token });
    expect(parseInvitation(`https://x.test/custom/dolinova/public/activate.php?k=${token}`)).toEqual({ inviteToken: token });
    expect(parseInvitation(`https://x.test/custom/dolinova/public/app.php#/pair?k=${token}`)).toEqual({ inviteToken: token });
    expect(parseInvitation('nope')).toEqual({});
  });
});
