import { LinkOptionsService } from './link-options.service';

/** Angular router commands for an object card (`['/', 'societe', '12']`). */
export type ObjectCardCommands = (string | number)[];

export interface ObjectRefLink {
  label: string;
  commands: ObjectCardCommands;
}

/** Dictionaries / non-card targets — never open as a DoliNova fiche. */
const NON_NAVIGABLE = new Set(['categorie', 'adherent_type']);

/**
 * meta.dict / linkElement aliases → route segment.
 * Most elements match their descriptor key (`societe` → `/societe/:id`).
 */
const ROUTE_SEGMENT: Record<string, string> = {
  user: 'users',
  usergroup: 'groups',
  entrepot: 'stock',
};

/** True when `linkElement` points at a DoliNova card (not a c_* dictionary). */
export function isNavigableLinkElement(linkElement: string | null | undefined): boolean {
  if (!linkElement || typeof linkElement !== 'string') {
    return false;
  }
  if (linkElement.startsWith('c_')) {
    return false;
  }
  if (NON_NAVIGABLE.has(linkElement)) {
    return false;
  }
  return /^[a-z][a-z0-9_]*$/.test(linkElement);
}

/**
 * Router commands to open the card for a linked object, or `null` if not navigable.
 */
export function objectCardCommands(
  linkElement: string | null | undefined,
  id: unknown,
): ObjectCardCommands | null {
  if (!isNavigableLinkElement(linkElement)) {
    return null;
  }
  if (id === null || id === undefined || id === '' || id === 0 || id === '0') {
    return null;
  }
  const idStr = String(id).trim();
  if (idStr === '' || idStr === '0') {
    return null;
  }
  const segment = ROUTE_SEGMENT[linkElement!] ?? linkElement!;
  return ['/', segment, idStr];
}

/**
 * Resolve display label(s) and optional deep-links for a FK / link field value.
 */
export async function resolveObjectRefs(
  links: LinkOptionsService,
  linkElement: string,
  raw: unknown,
  linkFilter?: string | null,
): Promise<{ value: string; refs: ObjectRefLink[] }> {
  const values = Array.isArray(raw) ? raw : [raw];
  const parts: string[] = [];
  const refs: ObjectRefLink[] = [];
  for (const v of values) {
    if (v === null || v === undefined || v === '') {
      continue;
    }
    const label = await links.label(linkElement, v, linkFilter);
    if (!label) {
      continue;
    }
    parts.push(label);
    const commands = objectCardCommands(linkElement, v);
    if (commands) {
      refs.push({ label, commands });
    }
  }
  return { value: parts.join(', '), refs };
}
