import { Schema, SchemaField, SchemaSection } from '../core/models';

export interface SectionGroup {
  key: string;
  label: string;
  fields: SchemaField[];
}

export function widgetOf(f: SchemaField): string {
  if (f.widget) {
    return f.widget;
  }
  switch (f.type) {
    case 'text':
    case 'html':
      return 'textarea';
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
    default:
      return 'text';
  }
}

/** Visible fields grouped by section, ordered by `position`. */
export function groupFields(schema: Schema, includeHidden = false): SectionGroup[] {
  const sections = new Map<string, SectionGroup>();
  const ordered = [...(schema.sections ?? [])].sort((a: SchemaSection, b: SchemaSection) => (a.position ?? 0) - (b.position ?? 0));
  for (const s of ordered) {
    sections.set(s.key, { key: s.key, label: s.label, fields: [] });
  }
  const fields = [...schema.fields]
    .filter((f) => includeHidden || f.visible !== false)
    .sort((a, b) => (a.position ?? 0) - (b.position ?? 0));
  for (const f of fields) {
    const key = f.section && sections.has(f.section) ? f.section : (sections.keys().next().value ?? 'main');
    if (!sections.has(key)) {
      sections.set(key, { key, label: '', fields: [] });
    }
    sections.get(key)!.fields.push(f);
  }
  return [...sections.values()].filter((s) => s.fields.length > 0);
}

/** `code_client` = "auto" / -1 means "numbered by the server at sync time". */
export function isAutoCode(key: string, value: unknown): boolean {
  return (key === 'code_client' || key === 'code_fournisseur') && (value === 'auto' || value === -1 || value === '-1');
}
