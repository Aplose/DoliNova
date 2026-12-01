# Descripteur du module — `core/modules/modDoliNova.class.php`

Classe `modDoliNova extends DolibarrModules`, générée à partir du squelette ModuleBuilder de Dolibarr 24 puis complétée.

## Identité

| Propriété | Valeur |
|---|---|
| `numero` | **109100** — premier numéro libre après la plage déjà utilisée par les modules Aplose (109000–109099, relevé du dépôt `dolibarr_modules` le 01/12/2026). À vérifier aussi dans la liste des identifiants de modules du wiki Dolibarr avant publication Dolistore. |
| `rights_class` | `dolinova` |
| `family` | `interface` |
| `module_position` | `90` |
| `name` | `DoliNova` |
| `description` | `DoliNovaDescription` (clé de traduction) |
| `editor_name` / `editor_url` | `Aplose` / `https://www.aplose.fr` |
| `version` | Version sémantique du module, identique au `package.json` de l'app (ex. `0.1.0`) |
| `need_dolibarr_version` | `array(24, 0)` |
| `phpmin` | Celui de Dolibarr 24 |
| `picto` | `dolinova@dolinova` (`img/object_dolinova.svg`) |
| `config_page_url` | `array('setup.php@dolinova')` |
| `depends` | `array()` — aucun module obligatoire ; les objets exposés dépendent des modules Dolibarr actifs |
| `langfiles` | `array('dolinova@dolinova')` |

## `module_parts`

```php
$this->module_parts = array(
    'triggers' => 1,                       // tombstones, oplog
    'hooks'    => array('data' => array('main', 'login', 'dolinovagateway'), 'entity' => '0'),
    'js'       => array('/dolinova/js/dolinova-redirect.js.php'),   // redirection des pages classiques (MOD-21), mécanisme confirmé au lot 0
    'css'      => array(),
    'moduleforexternal' => 0,
);
```

## Constantes (`$this->const`)

| Constante | Type | Défaut | Rôle |
|---|---|---|---|
| `DOLINOVA_DEFAULT_UI` | yesno | `0` | « Interface DoliNova par défaut » (MOD-20) |
| `DOLINOVA_REDIRECT_LEGACY` | yesno | `0` | Redirection des pages classiques (MOD-21) |
| `DOLINOVA_INVITE_VALIDITY_DAYS` | int | `7` | Validité d'une invitation d'appairage (comme DoliPhotos) |
| `DOLINOVA_DEVICE_INACTIVITY_DAYS` | int | `90` | Révocation automatique d'un appareil inactif (SEC-12) |
| `DOLINOVA_PAIRING_MAX_ATTEMPTS` | int | `10` | Tentatives de code par IP et par période (SEC-16) |
| `DOLINOVA_PAIRING_ATTEMPT_WINDOW` | int | `900` | Période de comptage des tentatives, en secondes |
| `DOLINOVA_OPLOG_RETENTION_DAYS` | int | `90` | Purge du journal d'idempotence |
| `DOLINOVA_TOMBSTONE_RETENTION_DAYS` | int | `180` | Purge des suppressions |
| `DOLINOVA_DEVICE_MODE_GROUPS` | chaîne | vide | Groupes autorisés à appairer (vide = tous) |

## Droits (`$this->rights`)

| Id | Code (`$user->hasRight('dolinova', …)`) | Libellé | Par défaut |
|---|---|---|---|
| 10910001 | `use` | Utiliser l'interface DoliNova | oui |
| 10910002 | `device`, `pair` | Appairer ses propres appareils | oui |
| 10910003 | `device`, `manage` | Gérer les appareils et invitations de tous les utilisateurs (révocation) | non |
| 10910004 | `legacy` | Accéder à l'interface classique (MOD-22) | non |
| 10910005 | `admin` | Paramétrer DoliNova (layouts, thèmes, profils hors ligne) | non |

Les droits métier (lire/créer/supprimer un tiers…) restent ceux de Dolibarr.

## Menus

- Une entrée de menu haut `DoliNova` (`fk_menu => ''`, `url => '/dolinova/index.php'`, `perms => '$user->hasRight("dolinova", "use")'`) qui ouvre l'app.
- Sous-menus d'administration : Appareils (`/dolinova/devices.php`), Paramétrage (`/dolinova/admin/setup.php`).

## Tâches planifiées (`$this->cronjobs`)

| Libellé | Classe / méthode | Fréquence |
|---|---|---|
| Purge oplog et tombstones | `DoliNovaMaintenance::purge` | quotidienne |
| Révocation des appareils inactifs, purge des invitations expirées | `DoliNovaMaintenance::devices` | quotidienne |

## `init()` / `remove()`

- `init()` : `_load_tables('/dolinova/sql/')`, création des constantes, puis `_init($sql, $options)`.
- `remove()` : supprime les constantes et menus, **conserve les tables** (désactivation non destructive, MOD-23).

## Fichiers du module (lot 0)

```
dolinovadolibarr/
  core/modules/modDoliNova.class.php
  core/triggers/interface_99_modDoliNova_DoliNovaTriggers.class.php
  class/gateway.class.php
  class/actions/*.class.php                 (une classe par action, cf. contrat)
  class/doliNovaException.class.php
  class/device.class.php  class/invite.class.php
  class/angularloader.class.php             (repris du modèle DoliPhotosAngularLoader)
  class/maintenance.class.php
  compat/CompatInterface.php  compat/v24/Compat.php
  descriptors/core/societe.php
  ajax/gateway.php
  public/gateway.php  public/app.php  public/activate.php  public/manifest.php  public/sw.php
  index.php  devices.php  admin/setup.php
  sql/*.sql
  langs/fr_FR/dolinova.lang  langs/en_US/dolinova.lang
  js/dolinova-redirect.js.php
  img/object_dolinova.svg
  app/browser/                              (build Angular, non versionné)
```
