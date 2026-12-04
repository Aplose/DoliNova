# Changelog

## [Unreleased]

## [1.5.0] - 2026-12-03
- feat(multi-entity): schéma `llx_dolinova_entity` enrichi (`url`, `visible`, `rang`, `fk_user_creat`) + tables `llx_dolinova_entity_element_sharing` / `llx_dolinova_entity_thirdparty`
- feat(multi-entity): import MC → Nova conserve options JSON (sharings/referents), métadonnées entité et cartes de partage pour activation future

## [1.4.15] - 2026-12-03
- feat(multi-entity): écran Paramétrage « Import entités » — preview + import `llx_entity` → `llx_dolinova_entity` (mêmes rowid, descriptions, skip templates MC)

## [1.4.14] - 2026-12-03
- feat(nav): liens cliquables vers la fiche de tout objet référencé (tiers, contact, user, produit…) sur fiches et documents
- feat(nav): champs `url` → nouvel onglet, `phone` → `tel:`, `email` → `mailto:` sur les fiches
- feat(i18n): libellés de champs via clés langs Dolibarr (`$fields[].label`), sans « Fk … » techniques
- fix(theme): thème Nuit — `color-scheme: dark` + tokens Material M3 complets (plus de zones claires / texte illisible)
- fix(multi-entity): `ENTITY_MISMATCH` — enveloppe `sync.push` toujours tamponnée, restamp outbox (sans boucle reload/retry)
- fix(multi-entity): switch/reload toujours via `index.php` ; `<base href>` = loader PHP (plus de rewrite vers `/app/browser/` qui cassait l’entity au reload)
- fix(shell): redirect hors `/app/browser/` → `/dolinova/index.php` (plus `app/index.php` 500)
- fix(ui): icône marque en URL absolue `app/browser/icons/…` (base `index.php` ne casse plus les assets)
- fix(multi-entity): `entity.switch` force un vrai reload de `index.php` (un simple change de hash gardait l’ancienne société)

## [1.4.13] - 2026-12-03
- security(R1): `meta.dict` exige les droits de lecture et réutilise `visibilityWhere` (CA-03/CA-04)
- security(R2): endpoints `ajax/` d’écriture = POST JSON + jeton CSRF (comme le gateway)
- security(R3): rendu HTML fiche sans `bypassSecurityTrustHtml` (assainissement Angular)
- fix(R4): helpers portables `dolinova_table_exists` / `dolinova_table_columns` + garde CI
- security(R5): seed démo derrière `DOLINOVA_DEMO_SEED_ALLOWED` (off par défaut) ; factures restent brouillon

## [1.4.12] - 2026-12-02
- fix(écrans): champs obligatoires Dolibarr non masquables (UI + save serveur + apply create/edit)

## [1.4.11] - 2026-12-02
- feat(ui): titre d’écran partout — barre d’outils + `document.title` au format `DoliNova — Shipping`

## [1.4.10] - 2026-12-02
- fix(lines): `line.add/update/delete/list` pour shipping (addlinefree), commandes/factures fournisseurs
- fix(serialize): ignore les colonnes fantômes de `$fields` absentes de la table (ex. `accountancy_journal`)
- fix(dicts): options TVA (`c_tva.note`), `type_code` ticket → `c_ticket_type`
- test: `ObjectCrudSmokeTest` CRUD + lignes sur tous les éléments gérés

## [1.4.9] - 2026-12-02
- feat(admin): seed / purge données de démo (tous objets gérés) depuis Paramétrage → Général

## [1.4.8] - 2026-12-02
- feat(forms): FK/dicts en select ou autocomplete (`meta.dict`), multi-select catégories/commerciaux, éditeur TipTap pour champs html, formulaires organisés par blocs avec icônes

## [1.4.7] - 2026-12-02
- fix(nav): listes/détails réagissent au changement de `:element` (tiers → produits/contacts ne restaient plus bloqués)

## [1.4.6] - 2026-12-02
- fix(multi-entity): N1–N5 — entity stamp on outbox/`sync.push`, boot entity (not whoami), no DROP `llx_entity`, migrate/seed in `init()`, CLI no longer exempt from `ENTITY_MISMATCH`

## [1.4.5] - 2026-12-01
- feat(Lot 7): guides utilisateur / administrateur (FR+EN), site VitePress (`docs/`), fiche Dolistore, zip `module_dolinova-*.zip`, écran Nouveautés

## [1.4.4] - 2026-12-01
- security(multi-entity): isolation stricte (`entity = session`, FK visibles, docs par entity, `entity` obligatoire en écriture, switch `$mc` vérifié)

## [1.4.3] - 2026-12-01
- feat(Lot 5): map redirect centralisée, filet `#/classic`, MOD-31 compteurs, nav Users/Groups, mode classique in-shell

## [1.4.2] - 2026-12-01
- fix(check-module): `setValues` entre disable/enable pour que `activateModule` ne saute pas (const stale)

## [1.4.1] - 2026-12-01
- fix(check-module): `unActivateModule` success = chaîne vide

## [1.4.0] - 2026-12-01
- fix(multi-entity): review multi-société — Dexie reload on switch, `ENTITY_MISMATCH`, rights seed once, `llx_dolinova_entity`, no DDL on whoami, activateModule on create, ADR-0007

## [1.3.0] - 2026-12-01
- feat(Lot 6): manifeste v1 (`ManifestService`), ponts DoliPhotos / DoliPocket / TrainingManagement, SDK `@aplose/dolinova-sdk`, guide développeur, `meta.catalog.extensions`

## [1.2.1] - 2026-12-01
- fix(Lot 4): creates ticket (ref), project_task (`fk_projet`), contrat (commerciaux)

## [1.2.0] - 2026-12-01
- feat(Lot 4): opérations (projets/tâches/temps, tickets, interventions, stocks, achats, GED, contrats…)

## [Unreleased — docs]
- docs: initial specification (cahier des charges v0.1) and first ADRs
- docs: split repository into dolibarr/, angular/ and docs/; device mode and pairing aligned on DoliPhotos (ADR-0004)
- docs: decisions of 2026-12-01 (Dolibarr 24+, Angular Material 3, GPL-3.0-or-later, GitHub first then paid Dolistore, legacy page redirection, full offline calculations, own pairing, no public demo)
- docs: detailed lot 0 specifications (gateway contract, SQL model, module descriptor, core descriptors, proxy register, manifest JSON schema, lot 0 tasks and acceptance criteria)
- chore: rename dolibarr/ to dolinovadolibarr/ and angular/ to dolinovaangular/

## [0.1.0] - 2026-12-01
- feat: Lot 0 MVP — Dolibarr module gateway (session/device), societe CRUD/sync, devices/PWA loaders, Angular zoneless app
- chore: local env `dolinovadev` (Dolibarr 24.0.4, port 8008, DB dolinova utf8mb4)
- docs: ADR-0005 legacy redirect via module_parts js; lot-0 bilan
