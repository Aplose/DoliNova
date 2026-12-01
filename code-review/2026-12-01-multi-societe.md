# Revue de code — Multi-société

| | |
|---|---|
| **Date** | 2026-12-01 |
| **Commit relu** | `f242657` (« Ship Lots 2–3: commercial sales cycle and full offline stack (1.1.0) ») |
| **Périmètre** | Gestion multi-société uniquement. Le reste du code (environ 39 000 lignes) n'a pas été relu. |
| **Référence Dolibarr** | 24.0.4 |
| **Relecteur** | Claude (pour Aplose) |

Fichiers relus :

- `dolinovadolibarr/class/entityservice.class.php`
- `dolinovadolibarr/class/actions/EntityCreateAction.class.php`, `EntityListAction`, `EntitySwitchAction`, `EntityUpdateAction`
- `dolinovadolibarr/sql/llx_entity.sql`
- `dolinovadolibarr/public/gateway.php` (choix de la société en mode appareil)
- `dolinovadolibarr/class/angularloader.class.php` (choix de la base locale)
- `dolinovaangular/src/app/app.ts` (`switchEntity`), `core/db.ts`, `core/tokens.ts`, `core/boot.service.ts`

Vérifications faites : `php -l` sans erreur sur les 5 fichiers PHP ; aucun test (PHPUnit ou spec Angular) ne couvre la partie multi-société.

## Synthèse

| # | Gravité | Sujet |
|---|---|---|
| 1 | 🔴 Bloquant | La base locale n'est pas changée lors d'un changement de société : données et opérations en attente mélangées entre sociétés |
| 2 | 🔴 Bloquant | Les droits retirés dans une filiale sont recréés à chaque changement de société |
| 3 | 🟠 Important | Table `llx_entity` : même nom que la table du module MultiCompany, et modifiée même quand MultiCompany est actif |
| 4 | 🟠 Important | Écritures en base (DDL + UPDATE) à chaque `session.whoami` |
| 5 | 🟠 Important | SQL propre à MySQL exécuté à l'exécution : incompatible PostgreSQL |
| 6 | 🟠 Important | Une nouvelle société n'est que partiellement initialisée (modules, numérotation, menus) |
| 7 | 🟡 Mineur | Avec MultiCompany, un utilisateur ne voit que sa société de rattachement |
| 8 | 🟡 Mineur | Un appareil appairé est lié à une seule société : à documenter |
| 9 | 🟡 Mineur | Fonctionnalité absente du cahier des charges : ADR à écrire |

Les points 1 et 2 corrompent des données ou des droits **sans aucun message d'erreur**. Ils doivent être corrigés avant toute utilisation sur des données réelles.

---

## 1. 🔴 Base locale non changée lors d'un changement de société

**Où**

- `dolinovadolibarr/class/angularloader.class.php:249` : `$cfg['scope'] = 'u'.$user->id.'e'.$conf->entity;` — la portée de la base locale est fixée **au chargement de la page**.
- `dolinovaangular/src/app/core/db.ts:137-139` (`createDb()`) et `core/tokens.ts:6` : la base Dexie `dolinova-<scope>` est créée **une seule fois** (jeton d'injection, singleton).
- `dolinovaangular/src/app/app.ts:378-397` (`switchEntity`) : après `entity.switch`, l'app appelle `meta.invalidateSchemas()` puis `boot.start()` **sans recharger la page**.

**Conséquence**

Après un passage de la société 1 à la société 2 :

1. le `sync.pull` de la société 2 écrit dans la base `dolinova-u3e1` (celle de la société 1) ;
2. les opérations encore en attente dans l'outbox, saisies dans la société 1, sont envoyées alors que la session est sur la société 2 : une **création** (tiers, devis…) est faite dans la mauvaise filiale ; une **modification** échoue en `NOT_FOUND` (`Societe::fetch` filtre sur `getEntity()`) ;
3. même scénario avec **un deuxième onglet** : la société active est stockée dans `$_SESSION['dol_entity']`, partagée par tous les onglets de la session. Un onglet resté sur la société 1 pousse son outbox dans la société 2.

**Correctif attendu**

- Côté client, dans `switchEntity` :
  - refuser le changement si l'outbox contient des opérations `pending`, `sending` ou `error` (message : « Synchronisez ou abandonnez les opérations en attente avant de changer de société ») ;
  - après un `entity.switch` réussi, **recharger complètement la page** (`location.reload()`) pour que le chargeur recalcule `scope` et qu'une nouvelle base `dolinova-u<id>e<entité>` soit ouverte.
- Côté contrat (défense en profondeur, couvre le cas multi-onglets) :
  - ajouter un champ `entity` dans l'enveloppe de requête (société pour laquelle la requête a été préparée) ;
  - dans `DoliNovaGateway`, si `entity` est fourni et différent de `$conf->entity`, refuser avec un nouveau code `ENTITY_MISMATCH` sans exécuter l'action ;
  - côté client, sur `ENTITY_MISMATCH` : suspendre l'outbox et recharger l'app.
  - Mettre à jour `docs/specifications/01-contrat-gateway.md` (§2 et §3).

**Tests à ajouter**

- Spec Angular : avec une opération en attente, `switchEntity` ne lance pas `entity.switch`.
- PHPUnit : une requête avec `entity = 1` alors que la session est sur l'entité 2 renvoie `ENTITY_MISMATCH` et ne crée rien.
- Playwright : deux onglets, changement de société dans l'un, création hors ligne dans l'autre → aucune création dans la mauvaise société.

---

## 2. 🔴 Les droits retirés dans une filiale reviennent

**Où**

- `entityservice.class.php:344-346` : `switchTo()` appelle `ensureAccessForEntity()` à **chaque** changement de société (hors MultiCompany).
- `entityservice.class.php:502` : `ensureAccessForEntity()` appelle `copyAccess()` sans condition.
- `entityservice.class.php:513-555` (`copyAccess`) : `INSERT IGNORE` de tous les droits de la société source pour les utilisateurs globaux (`entity = 0`), tous les admins (`admin = 1`), l'utilisateur courant et **tous les groupes**.

**Conséquence**

Un administrateur retire un droit à un utilisateur ou à un groupe dans la société 2. Au prochain changement de société de n'importe quel utilisateur, `copyAccess()` le réinsère depuis la société 1. Le retrait de droit ne tient jamais. C'est aussi une élévation de privilèges discrète : tout droit accordé dans la société 1 finit par exister dans les autres.

**Correctif attendu**

- Ne copier les droits (`rights_def` et droits utilisateurs/groupes) **qu'une fois**, dans `create()`.
- Dans `switchTo()`, ne garder qu'un contrôle non destructif : si `rights_def` est vide pour la société cible (société créée avant la version qui fait la copie), lancer la copie initiale **une seule fois** et la marquer (constante `DOLINOVA_ENTITY_INITIALIZED` dans la société cible).
- Revoir le périmètre de la copie initiale : copier les droits de l'utilisateur créateur et des utilisateurs globaux suffit ; ne pas copier automatiquement les droits de tous les admins de la société source ni de tous les groupes (les groupes n'ont pas forcément de membres dans la société cible, cf. `llx_usergroup_user.entity`).

**Tests à ajouter**

- PHPUnit : retirer un droit dans la société 2, appeler `switchTo(2)` puis `switchTo(1)` puis `switchTo(2)` → le droit est toujours absent.

---

## 3. 🟠 Table `llx_entity` partagée avec MultiCompany

**Où**

- `dolinovadolibarr/sql/llx_entity.sql` et `entityservice.class.php:84-119` (`ensureRegistry`).
- `entityservice.class.php:140` : `listEntities()` appelle `ensureRegistry()` **avant** de tester si MultiCompany est actif (ligne 142).

**Constat**

Dolibarr 24.0.4 ne définit pas de table `llx_entity` (aucun fichier `install/mysql/tables/llx_entity*.sql`) : ce nom est celui utilisé par le module MultiCompany, avec ses propres colonnes. Conséquences :

- si MultiCompany est installé **après** DoliNova, son `CREATE TABLE` trouve une table au schéma différent ;
- si MultiCompany est **déjà** actif, `ensureRegistry()` peut insérer une ligne et réécrire le libellé de la société 1 dans sa table (lignes 101-117).

**Correctif attendu**

- Renommer la table en `llx_dolinova_entity` (fichier SQL + script de migration `update_x-y.sql` qui copie puis supprime l'ancienne table **uniquement si elle a été créée par DoliNova**, par exemple en testant l'absence d'une colonne propre à MultiCompany).
- Quand MultiCompany est actif : ne jamais lire ni écrire cette table ; tout passe par l'objet `$mc`.

---

## 4. 🟠 Écritures en base à chaque `session.whoami`

**Où**

- `SessionWhoamiAction.class.php:103-106` → `listEntities()` → `ensureRegistry()` : `SHOW TABLES`, éventuel `CREATE TABLE`, éventuel `INSERT`, et `UPDATE … SET label` sur la société 1 **à chaque appel** (ligne 116).

**Conséquence**

Une action de lecture appelée à chaque démarrage et à chaque « keepalive » fait du DDL et des écritures. Coût inutile, verrous, et modification silencieuse du libellé de la société 1.

**Correctif attendu**

- Créer la table à l'installation du module (fichier SQL chargé par `_load_tables`), comme les autres tables `llx_dolinova_*`.
- Insérer la ligne de la société 1 dans `init()` du descripteur.
- Synchroniser le libellé de la société 1 uniquement lors d'une modification explicite (`entity.update`, ou trigger sur la constante `MAIN_INFO_SOCIETE_NOM`), jamais dans une lecture.

---

## 5. 🟠 SQL propre à MySQL

**Où** (requêtes exécutées à l'exécution, non converties par Dolibarr)

| Fichier:ligne | Instruction |
|---|---|
| `entityservice.class.php:97` | `ENGINE=innodb` dans un `CREATE TABLE` |
| `entityservice.class.php:111` | `ALTER TABLE … AUTO_INCREMENT = 2` |
| `entityservice.class.php:126`, `547` | `SHOW TABLES LIKE …` |
| `entityservice.class.php:522`, `529`, `539`, `549` | `INSERT IGNORE INTO …` |
| `lib/dolinova_check_module.lib.php:25` | `SHOW TABLES LIKE …` (contrôle de présence des tables) |

**Conséquence** : le module ne fonctionne pas sur un Dolibarr PostgreSQL, ce qui contredit `docs/specifications/02-modele-donnees.md`.

**Correctif attendu**

- Supprimer le DDL à l'exécution (point 4).
- Tester l'existence d'une table avec `$this->db->DDLDescTable()` ou une requête sur `information_schema` portable.
- Remplacer `INSERT IGNORE … SELECT` par `INSERT … SELECT … WHERE NOT EXISTS (…)`.

---

## 6. 🟠 Initialisation incomplète d'une nouvelle société

**Où** : `entityservice.class.php:409-451` (`copyConstants`).

**Constat**

La méthode copie l'identité de la société et les constantes `MAIN_MODULE_*`, mais **n'active pas** réellement les modules dans la nouvelle société. Il manque donc :

- les menus de la société (`llx_menu` est par société) et les boîtes ;
- les modèles de numérotation et de documents : `SOCIETE_CODECLIENT_ADDON`, `PROPALE_ADDON`, `COMMANDE_ADDON`, `FACTURE_ADDON`, `*_ADDON_PDF`… ;
- les extrafields et tâches planifiées propres à chaque société.

**Conséquence probable** : la première création de devis ou de facture dans la filiale échoue ou est mal numérotée.

**Correctif attendu**

- Pour chaque module actif dans la source : passer temporairement `$conf->entity` sur la cible et appeler `activateModule()` (`core/lib/admin.lib.php`), qui exécute `init()` du module (constantes, droits, menus, boîtes, cron) — puis revenir sur l'entité d'origine.
- Copier ensuite les constantes de paramétrage (numérotation, modèles PDF, options) depuis la source, avec une liste blanche documentée.
- Test d'intégration : créer une société, s'y placer, créer un tiers avec code client automatique, un devis et une facture validée.

---

## 7. 🟡 MultiCompany : visibilité limitée à la société de rattachement

**Où** : `entityservice.class.php:195-206` (`userCanAccess`), utilisé aussi dans la branche MultiCompany de `listEntities()` (ligne 148).

**Constat** : un utilisateur rattaché à la société 2 ne voit que la société 2, même si MultiCompany lui donne accès à plusieurs sociétés.

**Correctif** : quand MultiCompany est actif, s'en remettre à la liste renvoyée par `$mc` (déjà filtrée par MultiCompany selon l'utilisateur) sans refiltrer.

---

## 8. 🟡 Mode appareil : une seule société par appareil

**Où** : `public/gateway.php:102-106` — la société de travail est celle de l'appareil (`$device->entity`), fixée à l'appairage.

**Constat** : comportement acceptable, mais non documenté. Un utilisateur qui travaille sur deux filiales doit appairer son téléphone deux fois (une invitation par société).

**Action** : l'écrire dans le chapitre 6 du cahier des charges (§6.2) et l'afficher dans l'écran d'appairage.

---

## 9. 🟡 Fonctionnalité hors cahier des charges

Le cahier des charges prévoit seulement le changement de société quand le module MultiCompany est présent (SEC-04). La création et la gestion de filiales par DoliNova, sans MultiCompany, est un choix produit important (recouvrement avec un module commercial, cohérence des données, droits).

**Action** : écrire une ADR (`docs/adr/0005-multi-societe-sans-multicompany.md`) qui fixe le périmètre (création, modification, désactivation, partage ou non des tiers et produits entre sociétés), la cohabitation avec MultiCompany et la règle « une base locale par utilisateur et par société ».

---

## Ordre de correction proposé

1. Points 1 et 2, avec leurs tests.
2. Points 3, 4 et 5 ensemble : ils touchent tous `ensureRegistry()` et la table.
3. Point 6, avec le test d'intégration bout en bout.
4. Points 7 à 9.
