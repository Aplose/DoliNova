# Changelog

## [Unreleased]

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
