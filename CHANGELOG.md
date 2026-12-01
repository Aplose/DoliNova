# Changelog

## [Unreleased]
- docs: initial specification (cahier des charges v0.1) and first ADRs
- docs: split repository into dolibarr/, angular/ and docs/; device mode and pairing aligned on DoliPhotos (ADR-0004)
- docs: decisions of 2026-12-01 (Dolibarr 24+, Angular Material 3, GPL-3.0-or-later, GitHub first then paid Dolistore, legacy page redirection, full offline calculations, own pairing, no public demo)
- docs: detailed lot 0 specifications (gateway contract, SQL model, module descriptor, core descriptors, proxy register, manifest JSON schema, lot 0 tasks and acceptance criteria)
- chore: rename dolibarr/ to dolinovadolibarr/ and angular/ to dolinovaangular/

## [0.1.0] - 2026-12-01
- feat: Lot 0 MVP — Dolibarr module gateway (session/device), societe CRUD/sync, devices/PWA loaders, Angular zoneless app
- chore: local env `dolinovadev` (Dolibarr 24.0.4, port 8008, DB dolinova utf8mb4)
- docs: ADR-0005 legacy redirect via module_parts js; lot-0 bilan
