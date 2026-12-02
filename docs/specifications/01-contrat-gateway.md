# Contrat du gateway — version 1

Contrat d'échange entre l'app Angular (`dolinovaangular/`) et le module (`dolinovadolibarr/`). Il est **normatif** : toute évolution incrémente `contractVersion` et met à jour ce fichier. Périmètre détaillé ici : actions nécessaires au **lot 0** (objet Tiers, `element = societe`). Les autres actions suivront le même modèle.

## 1. Transport

| | Mode session | Mode appareil |
|---|---|---|
| URL | `{DOL_URL_ROOT}/custom/dolinova/ajax/gateway.php` | `{DOL_URL_ROOT}/custom/dolinova/public/gateway.php` |
| Authentification | Cookie de session Dolibarr | En-tête `X-DoliNova-Token: <jeton d'appareil>` |
| Anti-CSRF | Champ `token` du corps = jeton CSRF Dolibarr (obtenu par `session.whoami`) | Non applicable (pas de cookie) ; en-tête `X-DoliNova: 1` obligatoire |
| Méthode | `POST`, `Content-Type: application/json; charset=utf-8` (sauf `file.upload` : `multipart/form-data`) | idem |
| Taille max du corps | 2 Mo (hors fichiers) | idem |

Côté PHP, `ajax/gateway.php` définit `NOTOKENRENEWAL`, `NOREQUIREMENU`, `NOREQUIREHTML`, `NOREQUIREAJAX` puis inclut `main.inc.php`. `public/gateway.php` définit en plus `NOLOGIN`, `NOCSRFCHECK`, `NOIPCHECK`, charge l'utilisateur à partir du jeton d'appareil (`DoliNovaDevice::fetchUserByToken()`), positionne `$user`, `$conf->entity`, `$langs` selon l'utilisateur, puis appelle le même routeur.

## 2. Enveloppe

### Requête

```json
{
  "v": 1,
  "action": "object.list",
  "element": "societe",
  "params": { },
  "opId": "0193a6f2-6c1e-7c3a-9d5e-2b8f1c4e7a10",
  "token": "csrf-dolibarr-en-mode-session"
}
```

| Champ | Type | Obligatoire | Règle |
|---|---|---|---|
| `v` | entier | oui | Version de contrat du client. Acceptées : version courante et précédente. Sinon `CLIENT_OUTDATED`. |
| `action` | chaîne | oui | `famille.verbe` en minuscules, déclarée dans le registre d'actions. |
| `element` | chaîne | selon action | `element` Dolibarr de l'objet (`societe`, `contact`, `facture`…). |
| `params` | objet | non | Paramètres propres à l'action (voir §4). |
| `entity` | entier | **obligatoire pour les écritures** (recommandé en lecture) | Société pour laquelle la requête a été préparée (`session.whoami` → `entity.id`). Absent ou différent de `$conf->entity` → `ENTITY_MISMATCH` (sauf `entity.switch` et `device.pair`). |
| `opId` | UUID v7 | pour toute écriture | Clé d'idempotence (table `dolinova_oplog`). Une même `opId` rejouée renvoie le résultat enregistré sans ré-exécuter. |
| `token` | chaîne | mode session, écritures | Jeton CSRF Dolibarr. |

### Réponse

Toujours HTTP 200 pour une réponse applicative (succès ou erreur métier). HTTP 401/403/500 réservés aux erreurs d'infrastructure.

```json
{
  "ok": true,
  "data": { },
  "errors": [],
  "warnings": [],
  "meta": {
    "contractVersion": 1,
    "dolibarrVersion": "24.0.4",
    "dolinovaVersion": "0.1.0",
    "serverTime": "2026-12-01T10:42:11Z",
    "entity": 1
  }
}
```

Erreur :

```json
{
  "ok": false,
  "data": null,
  "errors": [
    { "code": "VALIDATION_FAILED", "message": "Le nom du tiers est obligatoire", "field": "nom", "dolibarrError": "ErrorFieldRequired" }
  ],
  "warnings": [],
  "meta": { "contractVersion": 1, "serverTime": "2026-12-01T10:42:11Z" }
}
```

- `message` est traduit dans la langue de l'utilisateur (`$langs`).
- `dolibarrError` reprend le code brut de `$object->error` / `$object->errors` quand il existe.
- `warnings` reprend les messages `setEventMessages(..., 'warnings')` émis pendant l'action.

## 3. Codes d'erreur

| Code | Cas | Réaction attendue du client |
|---|---|---|
| `CLIENT_OUTDATED` | `v` non supportée | Forcer la mise à jour de la PWA, garder l'outbox |
| `UNKNOWN_ACTION` | Action absente du registre | Bug : journaliser |
| `BAD_REQUEST` | JSON invalide, paramètre manquant ou mal typé | Bug : journaliser |
| `SESSION_EXPIRED` | Mode session sans session valide | Garder l'outbox, rediriger vers la connexion Dolibarr |
| `ENTITY_MISMATCH` | Champ `entity` ≠ société active de la session/appareil | Suspendre l'outbox, recharger l'app (base Dexie `dolinova-u…e…`) |
| `CSRF_INVALID` | Jeton CSRF absent ou invalide | Rappeler `session.whoami`, rejouer une fois |
| `DEVICE_UNKNOWN` | Jeton d'appareil inconnu | Retour à l'écran d'appairage |
| `DEVICE_REVOKED` | Appareil révoqué | Proposer l'export des opérations en attente puis effacer les données locales |
| `FORBIDDEN` | Droit Dolibarr manquant | Message, opération marquée `rejected` |
| `MODULE_DISABLED` | Module Dolibarr de l'objet désactivé | Recharger le catalogue |
| `NOT_FOUND` | Objet inexistant ou hors entité | Opération `rejected` ; proposer la recréation si création hors ligne (OFF-33) |
| `VALIDATION_FAILED` | Contrôle Dolibarr ou DoliNova refusé (`field` renseigné si possible) | Afficher sur le champ, opération à corriger |
| `CONFLICT` | `baseTms` différent du `tms` serveur | Écran de résolution (OFF-31) ; `data.server` contient la version serveur |
| `STATUS_FORBIDS` | Statut de l'objet interdisant l'action (ex. facture validée) | Opération `rejected` (OFF-34) |
| `DEPENDENCY_PENDING` | Une opération `dependsOn` n'est pas encore appliquée | Renvoyer plus tard dans l'ordre |
| `DUPLICATE` | Doublon détecté par Dolibarr (code client, email unique…) | Opération à corriger |
| `RATE_LIMITED` | Trop de tentatives (appairage) | Attendre `data.retryAfter` secondes |
| `DOLIBARR_ERROR` | Erreur Dolibarr non classée | Afficher `message`, journaliser `dolibarrError` |
| `INTERNAL_ERROR` | Exception PHP | Journaliser, réessai avec back-off |

## 4. Actions du lot 0

### 4.1 `session.whoami`
Paramètres : aucun. Lecture seule, accepte `GET` en mode session.

```json
"data": {
  "user": { "id": 3, "login": "claude", "firstname": "", "lastname": "Claude", "admin": false, "lang": "fr_FR" },
  "entity": { "id": 1, "label": "Aplose", "currency": "EUR", "country": "FR" },
  "rights": { "societe": { "lire": true, "creer": true, "supprimer": false } },
  "csrfToken": "…",
  "mode": "session",
  "device": null
}
```
`rights` ne contient que les modules exposés dans le catalogue ; structure identique à `$user->rights`.

### 4.2 `meta.catalog`
Liste des objets exposés et menus. Lot 0 : uniquement `societe`.

```json
"data": {
  "hash": "sha1-du-catalogue",
  "objects": [
    { "element": "societe", "module": "societe", "label": "ThirdParties", "icon": "business",
      "class": "Societe", "rights": { "read": "societe.lire", "write": "societe.creer", "delete": "societe.supprimer" },
      "offline": true }
  ],
  "menus": [ { "id": "thirdparties", "label": "ThirdParties", "route": "/societe", "icon": "business", "position": 10 } ]
}
```

### 4.3 `meta.schema`
Paramètres : `{ "context": "list" | "card" | "create" | "edit" }`. Retourne le schéma d'écran fusionné (chapitre 4 du cahier des charges). Les champs FK / dictionnaires portent `options` (petits dicts), `linkElement` + `widget: autocomplete` (gros liens), et éventuellement `multiple` / `linkFilter` (catégories).

### 4.3b `meta.dict`
Recherche légère de dictionnaires / listes de liens **sans** descripteur CommonObject (pays, typent, catégories, users, comptes bancaires…).

Paramètres : `{ "dict"|"linkElement": "c_country", "search"?: string, "limit"?: 30, "linkFilter"|"categoryType"?: "customer" }`.

Réponse : `{ "options": [ { "value": 1, "label": "France" }, … ] }`.

```json
"data": {
  "element": "societe",
  "context": "create",
  "hash": "sha1-des-couches",
  "fields": [
    { "key": "nom", "type": "varchar", "length": 128, "label": "Nom",
      "required": true, "readonly": false, "visible": true, "position": 35,
      "section": "main", "widget": "text", "default": null, "help": null,
      "source": "core" },
    { "key": "client", "type": "select", "label": "Customer", "required": true,
      "options": [ { "value": 0, "label": "NorProspectNorCustomer" }, { "value": 1, "label": "Customer" },
                   { "value": 2, "label": "Prospect" }, { "value": 3, "label": "ProspectCustomer" } ],
      "position": 240, "section": "main", "widget": "select", "source": "descriptor" },
    { "key": "fk_pays", "type": "link", "linkElement": "c_country", "label": "Country", "position": 95,
      "widget": "autocomplete", "source": "core" },
    { "key": "options_secteur", "type": "select", "label": "Secteur", "source": "extrafield", "position": 1000 }
  ],
  "sections": [ { "key": "main", "label": "General", "position": 10 }, { "key": "address", "label": "Address", "position": 20 } ]
}
```
- `source` : `core` (`$fields`), `descriptor` (complément DoliNova), `extrafield`, `layout`.
- Les extrafields sont préfixés `options_` comme dans Dolibarr.
- Libellés renvoyés **traduits**.

### 4.4 `object.list`
Paramètres :

```json
{ "page": 0, "limit": 50, "sort": [{ "field": "nom", "dir": "asc" }],
  "search": "dupont", "filters": [{ "field": "client", "op": "in", "value": [1, 3] }],
  "fields": ["rowid", "nom", "code_client", "town", "client", "status", "tms"] }
```
Opérateurs de filtre : `eq`, `neq`, `in`, `like`, `gt`, `gte`, `lt`, `lte`, `null`, `notnull`. `limit` ≤ 500.

Réponse : `{ "items": [ {…} ], "total": 1234, "page": 0, "limit": 50 }`.

Implémentation : requête SQL de **lecture** construite avec les noms de colonnes issus de `$fields` (jamais de nom de colonne venant du client sans contrôle), filtres d'entité (`getEntity('societe')`) et de droits identiques à `societe/list.php` (restriction commerciaux si l'utilisateur n'a pas `societe.client.voir`).

### 4.5 `object.read`
Paramètres : `{ "id": 12 }` ou `{ "ref": "CU2612-0001" }`. Charge via `$object->fetch()` puis `fetch_optionals()`. Réponse : `{ "object": { …champs…, "tms": "2026-12-01T09:12:00Z", "array_options": { "options_secteur": "btp" } } }`.

### 4.6 `object.create`
Paramètres : `{ "localId": "tmp:dev_7F3A:societe:17", "values": { "nom": "Dupont SARL", "client": 1, "code_client": "auto", "options_secteur": "btp" } }`.

Séquence serveur : contrôle des droits → contrôles DoliNova (champs rendus obligatoires par layout) → affectation des propriétés → `setOptionalsFromPost` équivalent (`array_options`) → `$object->create($user)` (déclenche `COMPANY_CREATE`) → enregistrement `dolinova_idmap` si `localId` → enregistrement `dolinova_oplog`.

`code_client` : `"auto"` (ou `-1`) = numérotation automatique par le module de code client configuré (comportement natif de `Societe::create`).

Réponse : `{ "id": 42, "ref": "Dupont SARL", "code_client": "CU2612-0042", "tms": "…", "localId": "tmp:dev_7F3A:societe:17" }`.

### 4.7 `object.update`
Paramètres : `{ "id": 42, "baseTms": "2026-12-01T09:12:00Z", "values": { "phone": "0411939014" } }`. `id` PEUT être un `localId` déjà résolu par `dolinova_idmap`. Si `baseTms` ≠ `tms` courant → `CONFLICT` avec `data.server` = objet actuel et `data.changedFields` = champs modifiés côté serveur depuis `baseTms` quand Dolibarr permet de le savoir (sinon liste vide). Mise à jour par `$object->update($id, $user)` puis `insertExtraFields()`.

### 4.8 `object.delete`
Paramètres : `{ "id": 42 }`. `$object->delete($id, $user)` ; alimente `dolinova_tombstone` via le trigger `COMPANY_DELETE`.

### 4.9 `sync.pull`
Paramètres : `{ "profile": "default", "since": "2026-11-30T18:00:00Z" | null, "cursor": null, "limit": 200 }`.
Réponse : `{ "changes": [ { "element": "societe", "id": 42, "object": {…} } ], "deleted": [ { "element": "societe", "id": 40 } ], "nextCursor": "…" | null, "syncToken": "2026-12-01T10:42:11Z" }`.
Règles : objets dont `tms > since`, filtrés par le profil et les droits ; `deleted` lu dans `dolinova_tombstone` (`date_delete > since`). `since = null` = synchronisation initiale complète par pages.

### 4.10 `sync.push`
Paramètres : `{ "operations": [ { "opId", "seq", "action", "element", "entity", "localId", "params", "dependsOn": [] } ] }` (≤ 50 opérations).

Chaque opération DOIT porter `entity` (entité au moment de la mise en outbox). À défaut, le serveur reprend `entity` de l'enveloppe `sync.push`. Une opération dont `entity` ≠ `$conf->entity` est refusée (`ENTITY_MISMATCH`) sans bloquer les autres.
Réponse : `{ "results": [ { "opId", "status": "done" | "rejected" | "conflict" | "pending", "data": {…}, "errors": [] } ], "idmap": [ { "localId": "tmp:…", "id": 42, "ref": "…" } ] }`.
Chaque opération est exécutée dans **sa propre transaction** via la même fonction que l'action directe ; un échec bloque les opérations qui en dépendent (`DEPENDENCY_PENDING`), pas les autres.

### 4.11 `device.pair` (mode appareil uniquement, sans jeton)
Paramètres : `{ "code": "482913" }` ou `{ "inviteToken": "…32 car…" }`, plus `{ "label": "iPhone Olivier", "platform": "…", "userAgent": "…" }`.
Réponse : `{ "deviceToken": "…64 car…", "deviceId": "dev_7F3A", "deviceLabel": "iPhone Olivier", "user": { "id": 3, "login": "…" } }`. Erreurs : `NOT_FOUND` (code inconnu/expiré/utilisé), `RATE_LIMITED`.

### 4.12 `device.ping`
Vérifie le jeton ; met à jour `date_last_seen`, `last_ip`, `app_version`. Réponse : `{ "ok": true }` ou `DEVICE_REVOKED`.

## 5. Registre d'actions (PHP)

Chaque action est une classe `dolinovadolibarr/class/actions/<Famille><Verbe>Action.class.php` implémentant :

```php
interface DoliNovaActionInterface
{
    /** @return string ex. 'object.create' */
    public static function name();
    /** @return bool true si l'action écrit (opId obligatoire, transaction, oplog) */
    public static function isWrite();
    /** @return string[] modes autorisés : 'session', 'device' */
    public static function modes();
    /** @param array $req enveloppe décodée @return array data */
    public function execute(DoliDB $db, User $user, Translate $langs, array $req);
}
```

Le routeur (`class/gateway.class.php`) : valide l'enveloppe → trouve l'action → vérifie le mode → si écriture : contrôle `opId` dans `dolinova_oplog` (rejoue la réponse stockée si déjà `done`) → `$db->begin()` → `execute()` → `commit`/`rollback` → enregistre l'oplog → renvoie l'enveloppe. Les exceptions métier (`DoliNovaException($code, $message, $field)`) sont converties en erreurs normalisées. Un module tiers enregistre ses actions via le hook `dolinovaRegisterActions` (contexte `dolinovagateway`).
