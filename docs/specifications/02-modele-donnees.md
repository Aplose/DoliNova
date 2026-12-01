# Modèle de données — tables `llx_dolinova_*`

Conventions Dolibarr : un fichier `dolinovadolibarr/sql/llx_dolinova_<table>.sql` (création) et un fichier `llx_dolinova_<table>.key.sql` (index et clés) par table, chargés par `_load_tables('/dolinova/sql/')` dans `init()` du descripteur. Le préfixe `llx_` est remplacé à l'installation. Types compatibles MariaDB/MySQL **et** PostgreSQL (le script de conversion de Dolibarr gère `integer AUTO_INCREMENT PRIMARY KEY`, `datetime`, `timestamp`). Toutes les tables portent `entity`.

Tables du **lot 0** : `invite`, `device`, `oplog`, `idmap`, `tombstone`. Tables des lots suivants (structure indicative) : `layout`, `view`, `theme`.

## dolinova_invite

```sql
CREATE TABLE llx_dolinova_invite (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  fk_user             integer NOT NULL,            -- utilisateur à qui l'appareil sera rattaché
  token_hash          varchar(128) NOT NULL,       -- hash du jeton de lien (32 car.)
  pairing_code_hash   varchar(128) NOT NULL,       -- hash du code à 6 chiffres
  date_expire         datetime NOT NULL,
  date_used           datetime NULL,
  status              varchar(16) DEFAULT 'active' NOT NULL,  -- active | used | revoked
  fk_user_creat       integer NOT NULL,
  date_creation       datetime NOT NULL,
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
```
```sql
ALTER TABLE llx_dolinova_invite ADD UNIQUE INDEX uk_dolinova_invite_token (token_hash);
ALTER TABLE llx_dolinova_invite ADD INDEX idx_dolinova_invite_code (pairing_code_hash, status);
ALTER TABLE llx_dolinova_invite ADD INDEX idx_dolinova_invite_user (entity, fk_user);
```
Différence voulue avec DoliPhotos : **pas de colonne `pairing_code_plain`** (SEC-14) ; le code n'est affiché qu'une fois, à la création.

## dolinova_device

```sql
CREATE TABLE llx_dolinova_device (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  device_uid          varchar(16) NOT NULL,        -- identifiant court public, ex. dev_7F3A (utilisé dans les identifiants temporaires)
  fk_user             integer NOT NULL,
  fk_invite           integer NULL,
  label               varchar(128) NOT NULL,
  platform            varchar(64) NULL,
  user_agent          varchar(255) NULL,
  token_hash          varchar(128) NOT NULL,       -- hash du jeton d'appareil (64 car.)
  app_version         varchar(32) NULL,
  last_ip             varchar(64) NULL,
  date_pairing        datetime NOT NULL,
  date_last_seen      datetime NULL,
  date_last_sync      datetime NULL,
  status              varchar(16) DEFAULT 'active' NOT NULL,  -- active | revoked
  date_revoked        datetime NULL,
  fk_user_revoke      integer NULL,
  wipe_pending        smallint DEFAULT 0 NOT NULL, -- 1 = effacer les données locales au prochain contact
  tms                 timestamp DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=innodb;
```
```sql
ALTER TABLE llx_dolinova_device ADD UNIQUE INDEX uk_dolinova_device_token (token_hash);
ALTER TABLE llx_dolinova_device ADD UNIQUE INDEX uk_dolinova_device_uid (entity, device_uid);
ALTER TABLE llx_dolinova_device ADD INDEX idx_dolinova_device_user (entity, fk_user, status);
```

## dolinova_oplog — idempotence

```sql
CREATE TABLE llx_dolinova_oplog (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  op_uuid             varchar(36) NOT NULL,
  fk_device           integer NULL,                -- NULL en mode session
  fk_user             integer NOT NULL,
  seq                 integer NULL,                -- numéro d'ordre côté appareil
  action              varchar(64) NOT NULL,
  element             varchar(64) NULL,
  fk_object           integer NULL,                -- id Dolibarr résultant
  status              varchar(16) NOT NULL,        -- done | rejected | conflict
  response            text NULL,                   -- enveloppe JSON renvoyée (rejouée à l'identique)
  date_creation       datetime NOT NULL
) ENGINE=innodb;
```
```sql
ALTER TABLE llx_dolinova_oplog ADD UNIQUE INDEX uk_dolinova_oplog_uuid (entity, op_uuid);
ALTER TABLE llx_dolinova_oplog ADD INDEX idx_dolinova_oplog_date (date_creation);
```
Purge : lignes de plus de 90 jours (tâche planifiée Dolibarr, §03).

## dolinova_idmap — identifiants temporaires

```sql
CREATE TABLE llx_dolinova_idmap (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  local_id            varchar(128) NOT NULL,       -- tmp:<device_uid>:<element>:<seq>
  element             varchar(64) NOT NULL,
  fk_object           integer NOT NULL,
  fk_device           integer NULL,
  date_creation       datetime NOT NULL
) ENGINE=innodb;
```
```sql
ALTER TABLE llx_dolinova_idmap ADD UNIQUE INDEX uk_dolinova_idmap_local (entity, local_id);
ALTER TABLE llx_dolinova_idmap ADD INDEX idx_dolinova_idmap_obj (element, fk_object);
```

## dolinova_tombstone — suppressions

```sql
CREATE TABLE llx_dolinova_tombstone (
  rowid               integer AUTO_INCREMENT PRIMARY KEY NOT NULL,
  entity              integer DEFAULT 1 NOT NULL,
  element             varchar(64) NOT NULL,
  fk_object           integer NOT NULL,
  date_delete         datetime NOT NULL,
  fk_user             integer NULL
) ENGINE=innodb;
```
```sql
ALTER TABLE llx_dolinova_tombstone ADD INDEX idx_dolinova_tombstone_date (entity, element, date_delete);
```
Alimentée par le trigger du module sur `*_DELETE` (lot 0 : `COMPANY_DELETE`). Purge après 180 jours ; un appareil dont la dernière synchro est plus ancienne que la purge refait une synchronisation initiale.

## Tables des lots suivants (indicatif)

| Table | Colonnes principales |
|---|---|
| `dolinova_layout` | `element`, `context`, `scope` (entity/group/user), `fk_scope`, `version`, `content` (JSON), `fk_user_modif`, `tms` |
| `dolinova_view` | `element`, `label`, `fk_user`, `shared`, `content` (JSON : filtres, colonnes, tri) |
| `dolinova_theme` | `code`, `label`, `content` (JSON tokens), `is_default` |

## Stockage local (IndexedDB, Dexie) — lot 0

Base `dolinova-<entity>-<userId>` :

```ts
db.version(1).stores({
  objects:   '[element+key], element, id, localId, tms, dirty',   // key = id ou localId
  outbox:    '++seq, &opId, status, element, localId, createdAt',
  idmap:     '&localId, [element+id]',
  meta:      '&key'                                                // syncToken, catalogHash, schemaHash:<element>:<context>, deviceUid…
});
```
