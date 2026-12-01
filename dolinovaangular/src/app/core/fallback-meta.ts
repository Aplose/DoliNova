import { Catalog, Schema, SchemaContext } from './models';

/**
 * Minimal built-in metadata for `societe`, used ONLY when the server never delivered the real
 * catalog/schema and cannot be reached (first launch offline, or gateway not deployed yet).
 * Labels are not translated by Dolibarr here, hence the English defaults.
 */
export function fallbackCatalog(): Catalog {
  return {
    hash: 'fallback',
    objects: [
      {
        element: 'societe',
        module: 'societe',
        label: 'ThirdParties',
        icon: 'business',
        class: 'Societe',
        rights: { read: 'societe.lire', write: 'societe.creer', delete: 'societe.supprimer' },
        offline: true,
      },
    ],
    menus: [{ id: 'thirdparties', label: 'ThirdParties', route: '/societe', icon: 'business', position: 10 }],
  };
}

export function fallbackSchema(element: string, context: SchemaContext): Schema {
  const f = (key: string, label: string, extra: Record<string, unknown> = {}) => ({
    key,
    type: 'varchar',
    label,
    section: 'main',
    widget: 'text',
    visible: true,
    source: 'core',
    ...extra,
  });
  return {
    element,
    context,
    hash: 'fallback',
    sections: [
      { key: 'main', label: 'General', position: 10 },
      { key: 'address', label: 'Address', position: 20 },
    ],
    fields: [
      f('nom', 'Name', { required: true, position: 10 }),
      f('code_client', 'Customer code', { position: 20, default: 'auto' }),
      f('client', 'Customer', {
        type: 'select',
        widget: 'select',
        position: 30,
        options: [
          { value: 0, label: '—' },
          { value: 1, label: 'Customer' },
          { value: 2, label: 'Prospect' },
          { value: 3, label: 'Prospect / Customer' },
        ],
      }),
      f('email', 'Email', { widget: 'email', position: 40 }),
      f('phone', 'Phone', { widget: 'phone', position: 50 }),
      f('url', 'Web', { widget: 'url', position: 60 }),
      f('address', 'Address', { widget: 'textarea', section: 'address', position: 70 }),
      f('zip', 'Zip', { section: 'address', position: 80 }),
      f('town', 'Town', { section: 'address', position: 90 }),
      f('fk_pays', 'Country', { type: 'link', linkElement: 'c_country', widget: 'autocomplete', section: 'address', position: 95 }),
    ],
  };
}
