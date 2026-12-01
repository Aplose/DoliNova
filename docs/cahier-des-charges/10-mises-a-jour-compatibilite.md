# 10. Mises à jour et compatibilité

DoliNova vit entre trois cycles de version indépendants : **Dolibarr** (2 versions majeures par an), **Angular** (une majeure tous les 6 mois) et **les modules** installés. La stratégie de compatibilité est une exigence de premier rang.

## 10.1 Dolibarr

| ID | Exigence |
|---|---|
| UPD-01 | Version minimale supportée au lancement : **Dolibarr 24.0 et supérieures uniquement** (dernière stable : 24.0.4 du 25/11/2026 ; décision du 01/12/2026), déclarée dans `$this->need_dolibarr_version`. Aucune version antérieure à 24 ne sera prise en charge. Par la suite : la version stable courante et la précédente (N et N-1), sans jamais redescendre sous 24. |
| UPD-02 | Toute dépendance à une API PHP interne de Dolibarr passe par une **couche de compatibilité** (`dolinovadolibarr/compat/`) : une interface, une implémentation par version majeure quand le comportement diffère (signatures de méthodes, noms de champs, renommages de classes). Le reste du code ne connaît que l'interface. |
| UPD-03 | Les descripteurs complémentaires des objets du cœur (§4.1) sont versionnés par version Dolibarr. |
| UPD-04 | La CI DOIT exécuter la suite de tests d'intégration contre Dolibarr 24 (puis N-1 et N dès la sortie de la 25) et la branche `develop` (actuellement la future 25.0), chaque semaine et à chaque modification. Une casse sur `develop` ouvre automatiquement une issue : on corrige **avant** la sortie officielle. |
| UPD-05 | Après une mise à jour de Dolibarr, DoliNova DOIT détecter le changement de version, invalider les caches de métadonnées et signaler les champs nouveaux/disparus dans le concepteur d'écrans. |
| UPD-06 | Si la version de Dolibarr est hors de la plage supportée, DoliNova DOIT basculer en mode dégradé (vue classique) avec un message à l'administrateur, plutôt que de risquer des écritures incorrectes. |

## 10.2 Module DoliNova lui-même

| ID | Exigence |
|---|---|
| UPD-10 | Versionnement sémantique (`MAJEUR.MINEUR.CORRECTIF`), `CHANGELOG.md` tenu à jour, notes de version en français et en anglais. |
| UPD-11 | Migrations SQL via les mécanismes standard des modules Dolibarr (scripts par version, exécutés à la réactivation / mise à jour). |
| UPD-12 | Migrations des données JSON (layouts, thèmes, manifestes) avec numéro de schéma et migrateurs successifs. |
| UPD-13 | Compatible avec la mise à jour automatique des modules sur Ma Gestion Cloud (pour un déploiement MGC ultérieur). |

## 10.3 Application (PWA)

| ID | Exigence |
|---|---|
| UPD-20 | Le Service Worker DOIT détecter une nouvelle version et proposer « Nouvelle version disponible — recharger » ; jamais de rechargement forcé pendant une saisie. |
| UPD-21 | Les bases IndexedDB ont un schéma versionné avec migrations Dexie ; l'outbox est migrée avant toute autre chose (OFF-15). |
| UPD-22 | Le client annonce sa version de contrat ; le serveur supporte au moins la version N-1 du contrat pour laisser le temps aux appareils restés hors ligne de se mettre à jour. |
| UPD-23 | Montée de version Angular tous les 6 mois via `ng update` dans une branche dédiée, avec tests e2e complets avant fusion. |
| UPD-24 | Dépendances front limitées et maintenues (Angular, Angular Material/CDK, Dexie, une bibliothèque PDF, une bibliothèque de scan) ; Renovate/Dependabot activé. |

## 10.4 Modules tiers

- Le manifeste porte `minDoliNova` / `maxDoliNova` ; le SDK d'extension est versionné et rétrocompatible sur une majeure.
- Les extensions de niveau 3 étant des Web Components autonomes, une montée d'Angular dans DoliNova ne les casse pas.
