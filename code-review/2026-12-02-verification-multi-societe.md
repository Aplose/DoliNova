# Vérification des corrections — Multi-société

| | |
|---|---|
| **Date** | 2026-12-02 |
| **Commit vérifié** | `3ad4e8b` (« Ship Lots 4–7 foundations… strict multi-entity isolation… (1.4.5) ») |
| **Revue d'origine** | [2026-12-01-multi-societe.md](2026-12-01-multi-societe.md) (commit `f242657`) |
| **Périmètre** | Les 9 points de la revue du 1er décembre, plus le code modifié pour les corriger. Les autres nouveautés du commit (lots 4 à 7, SDK) n'ont pas été relues. |
| **Référence Dolibarr** | 24.0.4 |

Vérifications faites : `php -l` sans erreur sur tous les fichiers PHP du module ; lecture du code. Les tests n'ont pas été exécutés (pas d'instance Dolibarr dans l'environnement de revue) ; le seul test PHP (`test/phpunit/GatewaySmokeTest.php`) ne couvre ni `sync.push` ni la multi-société.

## Synthèse

### Suivi des 9 points du 1er décembre

| # | Sujet | Statut |
|---|---|---|
| 1 | Base locale non changée au changement de société | ⚠️ **Partiellement corrigé** — blocage si outbox non vide et rechargement : OK. Mais la protection `ENTITY_MISMATCH` a introduit une régression bloquante (N1) et laisse une faille multi-onglets (N2). |
| 2 | Droits retirés recréés à chaque changement | ✅ Corrigé — copie unique marquée par `DOLINOVA_ENTITY_INITIALIZED`, périmètre réduit au créateur et aux utilisateurs globaux. |
| 3 | Table `llx_entity` partagée avec MultiCompany | ⚠️ **Partiellement corrigé** — table renommée `llx_dolinova_entity`, plus aucun accès quand MultiCompany est actif. Mais la migration peut supprimer une table MultiCompany (N3). |
| 4 | Écritures en base à chaque `whoami` | ⚠️ Largement corrigé — plus de DDL ni de réécriture du libellé. Reste la migration et plusieurs lectures de structure sur ce chemin (N4). |
| 5 | SQL propre à MySQL | ✅ Corrigé — plus de `SHOW TABLES`, `INSERT IGNORE`, `ALTER … AUTO_INCREMENT` à l'exécution (`DDLDescTable`, `NOT EXISTS`). |
| 6 | Initialisation incomplète d'une filiale | ✅ Corrigé dans le code — `activateModule()` des modules de la source + liste blanche de constantes. Non couvert par un test d'intégration. |
| 7 | MultiCompany : une seule société visible | ✅ Corrigé — la liste de `$mc` n'est plus refiltrée. |
| 8 | Une société par appareil | ✅ Documenté — ADR-0007 §7 et cahier des charges §6.2 point 5. |
| 9 | Fonctionnalité hors cahier des charges | ✅ ADR-0007 « Multi-société sans MultiCompany » acceptée. |

### Nouveaux constats

| # | Gravité | Sujet |
|---|---|---|
| N1 | 🔴 Bloquant | Toutes les opérations envoyées par `sync.push` sont refusées en `ENTITY_MISMATCH` : la synchronisation de l'outbox ne fonctionne plus |
| N2 | 🔴 Bloquant | La société envoyée dans l'enveloppe vient de `whoami` et non de la page : un onglet resté sur l'ancienne société passe le contrôle |
| N3 | 🟠 Important | La migration de `llx_entity` peut supprimer la table de MultiCompany (module installé mais désactivé) |
| N4 | 🟡 Mineur | Chemin de lecture `whoami` : migration et 3 à 4 lectures de structure de table à chaque appel |
| N5 | 🟡 Mineur | Le contrôle d'entité est désactivé en CLI : les tests ne peuvent pas détecter N1 |

---

## N1. 🔴 `sync.push` : toutes les opérations rejetées

**Où**

- `dolinovadolibarr/class/actions/SyncPushAction.class.php:125-132` : chaque opération est transmise à `runOperation()` avec `v`, `action`, `element`, `params`, `opId`, `_seq` — **sans `entity`**.
- `dolinovadolibarr/class/gateway.class.php:372` : `runOperation()` appelle `assertEntityMatch($op, true)`.
- `dolinovadolibarr/class/gateway.class.php:462-466` : pour une écriture sans `entity`, hors CLI, l'exception `ENTITY_MISMATCH` est levée.
- `dolinovaangular/src/app/core/sync.service.ts:184-193` : les opérations envoyées ne portent pas non plus `entity`.

**Conséquence**

En mode session comme en mode appareil, chaque opération de l'outbox revient en `ENTITY_MISMATCH`. Côté client, `applyContractCodes()` ne s'applique qu'aux erreurs de l'enveloppe globale ; les opérations restent donc en erreur dans le centre de synchronisation. **Aucune création ou modification faite hors ligne n'atteint Dolibarr.** Les critères d'acceptation CA-22 à CA-25 du lot 0 sont cassés.

L'enveloppe globale de `sync.push` porte bien `entity` (ajouté par `buildBody`), ce qui explique que l'appel lui-même passe.

**Correctif attendu**

- Côté serveur, dans `SyncPushAction` : transmettre à chaque opération l'entité de l'enveloppe déjà validée (`'entity' => $req['entity']`).
- Mieux, côté client : enregistrer l'entité **dans chaque opération de l'outbox au moment où elle est créée** (champ `entity` dans `OutboxOp`, migration Dexie), et l'envoyer opération par opération. Une opération créée dans la société 1 reste alors attachée à la société 1, même si quelque chose a changé entre-temps.
- Mettre à jour `docs/specifications/01-contrat-gateway.md` §4.10 (structure d'une opération).

**Tests à ajouter**

- PHPUnit hors exemption CLI (voir N5) : `sync.push` avec deux opérations portant la bonne entité → `done` ; une opération portant une autre entité → `ENTITY_MISMATCH` pour celle-ci seulement.
- Playwright : scénario CA-22 (création hors ligne puis retour du réseau).

---

## N2. 🔴 Société de l'enveloppe lue dans `whoami`

**Où**

- `dolinovaangular/src/app/core/gateway.service.ts:178-182` : `body['entity'] = this.whoamiData()?.entity?.id`.
- `dolinovadolibarr/class/angularloader.class.php:249` : la base locale est choisie au chargement de la page (`scope = 'u<user>e<entity>'`), mais l'entité de chargement n'est pas transmise à l'app.

**Scénario**

1. Onglet A et onglet B ouverts sur la société 1 (base locale `dolinova-u3e1`).
2. Dans l'onglet A, passage à la société 2 : la session passe à 2, A se recharge correctement.
3. L'onglet B appelle `session.whoami` (démarrage, retour au premier plan, keepalive) : la réponse indique la société 2, `whoamiData` est mis à jour.
4. B envoie ensuite son outbox (société 1) avec `entity = 2` : le serveur accepte, **les créations de la société 1 sont faites dans la société 2**.

La faille du point 1 de la revue d'origine reste donc ouverte pour le cas multi-onglets, que le contrôle `ENTITY_MISMATCH` devait justement couvrir.

**Correctif attendu**

- Le chargeur ajoute l'entité de chargement à la configuration (`$cfg['entity'] = (int) $conf->entity`), en mode session comme en mode appareil.
- `buildBody()` utilise **cette valeur fixe** (`runtimeConfig().entity`), jamais `whoamiData`.
- Après chaque `whoami`, si `whoami.entity.id !== runtimeConfig().entity` : suspendre l'outbox et recharger la page.
- Combiné avec N1 (entité stockée dans chaque opération), ce cas devient impossible.

**Test à ajouter** : Playwright à deux onglets décrit dans la revue d'origine (point 1).

---

## N3. 🟠 La migration peut supprimer la table de MultiCompany

**Où** : `dolinovadolibarr/class/entityservice.class.php:159-191` (`migrateLegacyEntityTable`, `isDoliNovaLegacyEntityTable`), appelée depuis `ensureMainEntityRow()`, donc à chaque `session.whoami`.

**Constat**

- La migration ne s'exécute que si MultiCompany n'est **pas actif** (`usesMultiCompany()`). Si MultiCompany est **installé mais désactivé**, sa table `llx_entity` existe toujours.
- La table est reconnue comme « ancienne table DoliNova » par une heuristique : colonnes `active` et `options` présentes, `visible` absente. Si la version de MultiCompany installée n'a pas de colonne `visible`, la table est copiée puis **supprimée** (`DDLDropTable`, ligne 175).
- La suppression est irréversible et se déclenche sur un simple appel de lecture.

**Correctif attendu**

- Ne jamais supprimer automatiquement `llx_entity`. Copier les lignes dans `llx_dolinova_entity` (idempotent), puis laisser l'ancienne table en place et signaler sa présence dans l'écran de contrôle du module (`dolinova_check_module.lib.php`), avec une suppression manuelle par l'administrateur.
- Si une suppression automatique est conservée : exiger que la liste des colonnes soit **exactement** celle de l'ancienne table DoliNova (`rowid, label, description, datec, tms, active, options`), et ne l'exécuter qu'une fois, dans le script de mise à jour du module (`init()`), jamais dans `whoami`.

---

## N4. 🟡 Coût du chemin `whoami`

**Où** : `SessionWhoamiAction.class.php:106-107` → `listEntities()` → `ensureMainEntityRow()` → `migrateLegacyEntityTable()`.

**Constat** : à chaque `whoami`, jusqu'à quatre appels `tableExists()` / `tableColumns()` (chacun un `DDLDescTable`), plus la tentative de migration. Plus de DDL, mais un coût inutile sur l'appel le plus fréquent de l'app (démarrage, retour au premier plan, keepalive).

**Correctif attendu** : déplacer la migration et l'insertion de la ligne de la société 1 dans `init()` du descripteur (exécuté à l'activation et à la mise à jour du module) ; dans `listEntities()`, ne faire qu'un `SELECT`.

---

## N5. 🟡 Contrôle d'entité désactivé en CLI

**Où** : `gateway.class.php:461` : `$harness = (PHP_SAPI === 'cli' || defined('NOSESSION'))` ; en CLI, une écriture sans `entity` est acceptée.

**Constat** : c'est précisément la condition qui masque N1 dans les tests PHP. Un comportement de sécurité ne devrait pas dépendre du mode d'exécution.

**Correctif attendu** : supprimer l'exemption, et faire envoyer `entity` par les tests (comme le fait le client). Ajouter au minimum ces tests PHPUnit :

- écriture sans `entity` → `ENTITY_MISMATCH` ;
- écriture avec une autre entité → `ENTITY_MISMATCH`, aucune ligne créée ;
- `sync.push` nominal (cf. N1) ;
- retrait d'un droit dans la société 2, puis plusieurs changements de société → le droit reste absent (non-régression du point 2).

---

## Ordre de correction proposé

1. **N1 et N2 ensemble** (entité fixée au chargement de la page + entité stockée dans chaque opération de l'outbox), avec **N5** pour que les tests puissent les vérifier. Tant que N1 n'est pas corrigé, la version 1.4.5 ne doit pas être utilisée : la synchronisation hors ligne est inopérante.
2. **N3** avant toute installation chez un client ayant (eu) MultiCompany.
3. **N4**.
