/** Types of the gateway contract v1 (docs/specifications/01-contrat-gateway.md). */

export type AccessMode = 'session' | 'device';

export type ErrorCode =
  | 'CLIENT_OUTDATED'
  | 'UNKNOWN_ACTION'
  | 'BAD_REQUEST'
  | 'SESSION_EXPIRED'
  | 'CSRF_INVALID'
  | 'DEVICE_UNKNOWN'
  | 'DEVICE_REVOKED'
  | 'FORBIDDEN'
  | 'MODULE_DISABLED'
  | 'NOT_FOUND'
  | 'VALIDATION_FAILED'
  | 'CONFLICT'
  | 'STATUS_FORBIDS'
  | 'DEPENDENCY_PENDING'
  | 'DUPLICATE'
  | 'RATE_LIMITED'
  | 'DOLIBARR_ERROR'
  | 'INTERNAL_ERROR'
  // client-side only
  | 'NETWORK'
  | 'HTTP';

export interface GatewayErrorItem {
  code: ErrorCode | string;
  message: string;
  field?: string | null;
  dolibarrError?: string | null;
}

export interface GatewayMeta {
  contractVersion: number;
  dolibarrVersion?: string;
  dolinovaVersion?: string;
  serverTime?: string;
  entity?: number;
}

export interface Envelope<T = unknown> {
  ok: boolean;
  data: T | null;
  errors: GatewayErrorItem[];
  warnings: string[];
  meta?: GatewayMeta;
}

export interface RequestEnvelope {
  v: number;
  action: string;
  element?: string;
  params?: Record<string, unknown>;
  opId?: string;
  token?: string;
}

export interface EntityInfo {
  id: number;
  label: string;
  description?: string;
  url?: string;
  active?: boolean;
  visible?: number;
  rang?: number;
  isCurrent?: boolean;
}

export interface WhoAmI {
  user: {
    id: number;
    login: string;
    firstname: string;
    lastname: string;
    admin: boolean;
    entity?: number;
    lang: string;
  };
  entity: { id: number; label: string; currency: string; country: string };
  entities?: EntityInfo[];
  superAdmin?: boolean;
  entityAdmin?: boolean;
  canManageEntities?: boolean;
  canImportEntities?: boolean;
  canManageModules?: boolean;
  canManageUsers?: boolean;
  canManageGroups?: boolean;
  canUseClassic?: boolean;
  advancedPermsEnabled?: boolean;
  rights: Record<string, any>;
  csrfToken: string | null;
  mode: AccessMode;
  device: { deviceId?: string; id?: string; label?: string; platform?: string } | null;
}

export interface AdminUser {
  id: number;
  login: string;
  lastname?: string;
  firstname?: string;
  label: string;
  email?: string;
  gender?: string;
  job?: string;
  office_phone?: string;
  user_mobile?: string;
  address?: string;
  zip?: string;
  town?: string;
  note_public?: string;
  note_private?: string;
  admin?: boolean;
  employee?: boolean;
  status: number;
  entity?: number;
  groups?: Array<{ id: number; label: string }>;
}

export interface AdminGroup {
  id: number;
  label: string;
  note?: string;
  entity?: number;
  memberCount?: number;
  members?: Array<{ id: number; login: string; label: string; email?: string; status?: number; admin?: boolean }>;
}

export interface PermRightDef {
  id: number;
  perms: string;
  subperms: string;
  label: string;
  bydefault?: boolean;
  advanced?: boolean;
}

export interface PermModule {
  module: string;
  label: string;
  family?: string;
  position?: number;
  rights: PermRightDef[];
}

export type PermState = 'none' | 'direct' | 'group' | 'admin';

export interface PermMatrixRow {
  id: number;
  module: string;
  state: PermState;
  editable: boolean;
}

export interface CatalogObject {
  element: string;
  module: string;
  label: string;
  icon: string;
  class: string;
  document?: boolean;
  rights: { read: string; write: string; delete: string };
  offline: boolean;
}

export interface CatalogMenu {
  id: string;
  label: string;
  route: string;
  icon: string;
  position: number;
  group?: string;
}

export interface CatalogMenuGroup {
  id: string;
  label: string;
  labelKey?: string;
  icon: string;
  position: number;
  items: CatalogMenu[];
}

export interface CatalogExtension {
  module: string;
  status: 'active' | 'disabled' | 'module_disabled' | string;
  reason?: string | null;
  source: 'module' | 'module-php' | 'bridge' | string;
  level: number;
  manifest?: Record<string, unknown> | null;
}

export interface CatalogWebComponent {
  module: string;
  tag: string;
  script: string;
  route: string;
  sdk?: string;
}

export interface Catalog {
  hash: string;
  objects: CatalogObject[];
  menus: CatalogMenu[];
  menuGroups?: CatalogMenuGroup[];
  extensions?: CatalogExtension[];
  webComponents?: CatalogWebComponent[];
}

export type SchemaContext = 'list' | 'card' | 'create' | 'edit' | 'mobile-list' | 'mobile-card';

export interface SchemaOption {
  value: string | number;
  label: string;
}

export interface SchemaField {
  key: string;
  type: string;
  label: string;
  length?: number;
  required?: boolean;
  readonly?: boolean;
  visible?: boolean;
  position?: number;
  section?: string;
  widget?: string;
  default?: unknown;
  help?: string | null;
  source?: string;
  options?: SchemaOption[];
  linkElement?: string;
  /** Category type / subtype for meta.dict (e.g. customer). */
  linkFilter?: string;
  multiple?: boolean;
  icon?: string;
  width?: number;
}

export interface SchemaSection {
  key: string;
  label: string;
  position?: number;
  icon?: string;
  color?: string;
}

export interface SchemaObjectMeta {
  label?: string;
  labelPlural?: string;
  refField?: string | null;
  titleFields?: string[];
  searchFields?: string[];
  listDefaults?: { columns?: string[]; sort?: [string, string] | string[] } | null;
  offline?: { allowed?: boolean; defaultScope?: string } | null;
}

export interface Schema {
  element: string;
  context: SchemaContext;
  hash?: string;
  fields: SchemaField[];
  sections: SchemaSection[];
  object?: SchemaObjectMeta;
}

/** A business object as returned by the gateway (columns of the Dolibarr object). */
export type DolibarrObject = Record<string, any> & { rowid?: number | string; id?: number | string; tms?: string };

export interface ListResult {
  items: DolibarrObject[];
  total: number;
  page: number;
  limit: number;
}

export interface SyncPullResult {
  changes: { element: string; id: number; object: DolibarrObject }[];
  deleted: { element: string; id: number }[];
  nextCursor: string | null;
  syncToken: string;
}

export interface SyncPushOperation {
  opId: string;
  seq: number;
  action: string;
  element: string;
  localId?: string;
  params: Record<string, unknown>;
  dependsOn: string[];
}

export interface SyncPushResultItem {
  opId: string;
  status: 'done' | 'rejected' | 'conflict' | 'pending';
  data?: Record<string, any> | null;
  errors?: GatewayErrorItem[];
}

export interface SyncPushResult {
  results: SyncPushResultItem[];
  idmap: { localId: string; id: number; ref?: string }[];
}

export interface PairResult {
  deviceToken: string;
  deviceId: string;
  deviceLabel: string;
  user: { id: number; login: string };
}
