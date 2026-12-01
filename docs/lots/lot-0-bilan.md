# Lot 0 — Bilan go/no-go

Date: 2026-12-01  
Environnement: `dolinovadev` (Dolibarr 24.0.4, FrankenPHP :8008, BDD `dolinova` utf8mb4)

## Décision

**GO conditionnel** sur l’architecture (gateway AJAX same-origin, outbox/oplog, session+device, metadata societe), sous réserve de finaliser la batterie Playwright hors ligne et la démo téléphone.

## Critères

| Zone | Statut |
|---|---|
| Gateway session (whoami, catalog, schema, list/read/create, idempotence) | OK (smoke PHP) |
| Pas d’API REST | OK (aucun appel `/api/`) |
| Tables invite/device/oplog/idmap/tombstone | OK |
| Trigger tombstone COMPANY_DELETE | Implémenté |
| Redirection legacy via JS (ADR-0005) | Implémenté |
| Appareils / invite / SW network-first | Implémenté côté PHP |
| Angular PWA (liste/fiche/outbox/sync/pair) | En cours de build |
| Playwright offline CA-20…26 | À compléter |
| Démo avion téléphone | Manuel restant |

## Difficultés Dolibarr

- Symlink `custom/dolinova` → arbre produit : `require` relatifs vers `main.inc.php` cassent ; bootstrap via `DOCUMENT_ROOT`.
- CSRF Dolibarr sur POST : `NOCSRFCHECK` sur le gateway, validation applicative du token pour les écritures.
- `$fields` Societe trop bruyant sans descripteur : filtrage aux clés du descripteur.

## Performances

Sync initiale 200 tiers : à mesurer avec Playwright profil Fast 4G (CA-26).

## Ajustements cahier des charges

- Vue classique intégrée (iframe) hors Lot 0 — smoke classique seulement.
