import { Schema, SchemaField, SchemaSection } from '../core/models';

export interface SectionGroup {
  key: string;
  label: string;
  icon: string;
  fields: SchemaField[];
}

const SECTION_ICONS: Record<string, string> = {
  main: 'badge',
  address: 'place',
  contact: 'call',
  legal: 'gavel',
  commercial: 'handshake',
  tiers: 'groups',
  price: 'sell',
  notes: 'notes',
  extrafields: 'playlist_add',
};

export function sectionIcon(s: SchemaSection | SectionGroup | { key: string; icon?: string }): string {
  return s.icon || SECTION_ICONS[s.key] || 'tune';
}

export function fieldIcon(f: SchemaField): string | null {
  if (f.icon) {
    return f.icon;
  }
  switch (widgetOf(f)) {
    case 'phone':
      return 'call';
    case 'email':
      return 'mail';
    case 'url':
      return 'link';
    case 'autocomplete':
    case 'multiselect':
      return 'search';
    case 'html':
      return 'notes';
    case 'date':
    case 'datetime':
      return 'event';
    default:
      return null;
  }
}

export function widgetOf(f: SchemaField): string {
  const w = f.widget;
  // Options present → always a select (status / radio included), unless multi-link.
  if (f.multiple && (f.linkElement || w === 'autocomplete' || f.type === 'link')) {
    return 'multiselect';
  }
  if (f.multiple && (w === 'select' || f.type === 'select' || (f.options?.length ?? 0) > 0)) {
    return 'select'; // mat-select multiple
  }
  if (w === 'status' && (f.options?.length ?? 0) > 0) {
    return 'select';
  }
  if (w === 'html' || f.type === 'html') {
    return 'html';
  }
  if (w) {
    return w;
  }
  if ((f.options?.length ?? 0) > 0) {
    return 'select';
  }
  switch (f.type) {
    case 'text':
      return 'textarea';
    case 'html':
      return 'html';
    case 'select':
      return 'select';
    case 'boolean':
      return 'checkbox';
    case 'integer':
    case 'double':
    case 'price':
      return 'number';
    case 'date':
      return 'date';
    case 'link':
      return 'autocomplete';
    case 'email':
    case 'mail':
      return 'email';
    case 'url':
      return 'url';
    case 'phone':
      return 'phone';
    default:
      break;
  }
  // Heuristic when Dolibarr leaves type as varchar but the key is contact-like.
  const key = (f.key || '').toLowerCase();
  if (key === 'email' || key.endsWith('_email')) {
    return 'email';
  }
  if (/^(phone|fax)/.test(key)) {
    return 'phone';
  }
  if (key === 'url' || key === 'website' || key.endsWith('_url')) {
    return 'url';
  }
  return 'text';
}

/** Visible fields grouped by section, ordered by `position`. */
export function groupFields(schema: Schema, includeHidden = false): SectionGroup[] {
  const sections = new Map<string, SectionGroup>();
  const ordered = [...(schema.sections ?? [])].sort((a: SchemaSection, b: SchemaSection) => (a.position ?? 0) - (b.position ?? 0));
  for (const s of ordered) {
    sections.set(s.key, { key: s.key, label: s.label, icon: sectionIcon(s), fields: [] });
  }
  const fields = [...schema.fields]
    .filter((f) => includeHidden || f.visible !== false)
    .sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
  for (const f of fields) {
    const key = f.section && sections.has(f.section) ? f.section : (sections.keys().next().value ?? 'main');
    if (!sections.has(key)) {
      sections.set(key, { key, label: '', icon: SECTION_ICONS[key] || 'tune', fields: [] });
    }
    sections.get(key)!.fields.push(f);
  }
  return [...sections.values()].filter((s) => s.fields.length > 0);
}

/** `code_client` = "auto" / -1 means "numbered by the server at sync time". */
export function isAutoCode(key: string, value: unknown): boolean {
  return (key === 'code_client' || key === 'code_fournisseur') && (value === 'auto' || value === -1 || value === '-1');
}
