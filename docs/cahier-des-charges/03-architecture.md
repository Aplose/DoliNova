# 3. Architecture technique

## 3.1 Vue d'ensemble

```
 Navigateur / PWA installée (même origine que Dolibarr)
 ┌──────────────────────────────────────────────────────────┐
 │ Angular (standalone, signals, zoneless)                  │
 │  ├─ Shell, routes dynamiques, moteur de rendu métadonnées│
 │  ├─ Store local IndexedDB (Dexie) : réplique + outbox    │
 │  ├─ Sync engine (Web Worker)                             │
 │  └─ Service Worker : cache app shell, assets, aide       │
 └───────────────▲──────────────────────────────────────────┘
                 │ fetch() same-origin, cookie de session
                 │ Dolibarr + jeton CSRF, JSON
 ┌───────────────┴──────────────────────────────────────────┐
 │ Module Dolibarr « dolinova » (PHP, /custom/dolinova)     │
 │  ├─ ajax/gateway.php   mode session (cookie + CSRF)      │
 │  ├─ public/gateway.php mode appareil (X-DoliNova-Token)  │
 │  │     → même registre d'actions versionné              │
 │  ├─ Handlers : meta, list, read, write, workflow, file,  │
 │  │            sync, admin, i18n, help, device            │
 │  ├─ Compat layer (compat/v24, compat/v25…)               │
 │  └─ Tables llx_dolinova_* (layouts, devices, oplog…)     │
 └───────────────▲──────────────────────────────────────────┘
                 │ appels PHP directs
 ┌───────────────┴──────────────────────────────────────────┐
 │ Dolibarr 24+ : classes métier (CommonObject), triggers,  │
 │ hooks, droits, numérotation, modèles PDF, autres modules │
 └──────────────────────────────────────────────────────────┘
```

## 3.2 Principes

| ID | Exigence |
|---|---|
| ARC-01 | DoliNova NE DOIT JAMAIS appeler l'API REST de Dolibarr (`/api/index.php`) ni exiger l'activation du module API. |
| ARC-02 | Tous les échanges DOIVENT passer par des endpoints du module, sur la même origine que Dolibarr, qui incluent `main.inc.php` : en **mode session** (`ajax/`), la session, l'entité, la langue, les droits `$user->hasRight()` et la protection CSRF de Dolibarr s'appliquent nativement ; en **mode appareil** (`public/`), l'utilisateur est chargé à partir du jeton d'appareil (chapitre 6) puis les mêmes contrôles s'appliquent. Les deux points d'entrée partagent un registre d'actions unique. |
| ARC-03 | Toute écriture DOIT passer par les méthodes des classes Dolibarr (`create`, `update`, `validate`, `addline`…) afin de déclencher triggers et hooks. Aucun SQL d'écriture sur les tables du cœur. |
| ARC-04 | Quand une logique métier n'existe que dans une page contrôleur (`card.php`, `actions_*.inc.php`), le gateway DEVRAIT la réutiliser par un **proxy d'action** (appel interne de l'action de la page, ou inclusion des fichiers `core/actions_*.inc.php`) plutôt que de la recopier. Chaque cas est documenté dans un registre `docs/registre-proxys.md`. |
| ARC-05 | Les hooks Dolibarr (`executeHooks`) DOIVENT être appelés avec les contextes habituels des pages équivalentes (`thirdpartycard`, `invoicecard`…) pour que les modules tiers qui s'y accrochent continuent de fonctionner. |
| ARC-06 | Le front Angular est compilé et livré **dans** le module (`/custom/dolinova/app/browser/`), servi par le serveur web de Dolibarr : aucun serveur Node en production. Comme pour les modules Angular d'Aplose (chargeur type `DoliPhotosAngularLoader`), une page PHP du module lit l'`index.html` du build, injecte styles, `modulepreload` et scripts avec des URLs relatives à la racine (`DOL_URL_ROOT`, jamais l'hôte), pose `<base href>` et masque les menus Dolibarr (`dol_hide_topmenu`, `dol_hide_leftmenu`). En mode appareil, `public/app.php` sert la même app en plein écran avec son manifeste et son service worker. |
| ARC-07 | Le module DOIT fonctionner sur un Dolibarr hébergé dans un sous-répertoire et en multi-entité (module Multicompany). |

## 3.3 Gateway AJAX

- **Deux points d'entrée** `ajax/gateway.php` (mode session) et `public/gateway.php` (mode appareil), branchés sur le même registre d'actions (plus quelques endpoints spécialisés : téléchargement de fichiers, flux SSE éventuel).
- Requête : `POST` JSON `{ "v": 1, "action": "object.list", "element": "facture", "params": {...}, "token": "<csrf>" }`.
- Réponse normalisée : `{ ok, data, errors[], warnings[], meta: { serverTime, contractVersion, dolibarrVersion } }`.
- Les erreurs Dolibarr (`$object->error`, `$object->errors`, `setEventMessages`) sont capturées et renvoyées traduites.
- **Contrat versionné** (`v`) : le serveur accepte la version courante et la précédente ; un client trop ancien reçoit un code `CLIENT_OUTDATED` qui déclenche la mise à jour de la PWA.
- Les actions sont déclarées dans un registre PHP extensible : un module tiers PEUT ajouter ses propres actions sans toucher au module DoliNova.

Familles d'actions :

| Famille | Exemples |
|---|---|
| `session.*` | login, logout, keepalive, whoami (utilisateur, droits, entité, langue, devise) |
| `meta.*` | liste des objets exposés, schéma d'un objet, layouts, menus, onglets |
| `object.*` | list, read, create, update, delete, clone |
| `workflow.*` | validate, setStatus, convert, builddoc, sendmail, addPayment |
| `line.*` | add, update, delete, reorder (lignes de documents) |
| `file.*` | list, upload (par morceaux), delete, preview |
| `sync.*` | pull (delta), push (lot d'opérations outbox), reconcile |
| `admin.*` | modules, constantes, extrafields, layouts, thèmes, appareils |
| `i18n.*`, `help.*`, `device.*` | traductions, aide contextuelle, appairage |

## 3.4 Front Angular

| ID | Exigence |
|---|---|
| ARC-20 | Angular, dernière version majeure stable au démarrage, composants standalone, signals, détection de changement zoneless. |
| ARC-21 | Bibliothèque UI (décidé le 01/12/2026) : Angular Material 3 + CDK, comme DoliPhotos (même cadence de version qu'Angular, migrations `ng update` officielles). Toute personnalisation passe par des design tokens (chapitre 7). |
| ARC-22 | Routage dynamique : les routes `/:module/:element/list|:id|new` sont générées à partir des métadonnées ; les écrans spécifiques (natifs ou fournis par une extension) surchargent les écrans génériques. |
| ARC-23 | Stockage local : Dexie (IndexedDB) ; le moteur de synchronisation tourne dans un Web Worker pour ne jamais bloquer l'interface. |
| ARC-24 | Service Worker Angular (`@angular/service-worker`) ou Workbox : cache de l'app shell, des traductions, de l'aide, stratégie *stale-while-revalidate* pour les métadonnées. |
| ARC-25 | Internationalisation : les traductions viennent des fichiers `.lang` de Dolibarr et des modules (endpoint `i18n.load`), mises en cache par langue et version ; aucun fichier de traduction dupliqué côté Angular hormis les libellés propres à DoliNova. |
| ARC-26 | Formats nombres/dates/devises : selon la langue et les paramètres Dolibarr de l'utilisateur et de l'entité. |

## 3.5 Données propres au module (tables `llx_dolinova_*`)

| Table | Rôle |
|---|---|
| `dolinova_layout` | Paramétrage des écrans (JSON) par objet, contexte, portée (entité / groupe / utilisateur) |
| `dolinova_view` | Vues de liste enregistrées (filtres, colonnes, tri), personnelles ou partagées |
| `dolinova_device` | Appareils appairés (utilisateur, nom, empreinte du jeton, dernière synchro, révoqué) |
| `dolinova_invite` | Invitations d'appairage (hash du jeton de lien et du code à 6 chiffres, utilisateur cible, expiration, statut) |
| `dolinova_oplog` | Journal d'idempotence des opérations hors ligne (UUID opération → résultat) |
| `dolinova_idmap` | Correspondances identifiants temporaires ↔ définitifs, par appareil |
| `dolinova_theme` | Thèmes personnalisés |
| `dolinova_tombstone` | Suppressions récentes, pour la synchronisation différentielle |

Toutes les tables portent `entity` et suivent les conventions SQL Dolibarr (fichiers `sql/*.sql` et `*.key.sql`, migrations par version).
