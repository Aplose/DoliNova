# Lot 5 — Bilan Administration / OBJ-02

Date: 2026-12-01  
Version module: 1.4.5  
Environnement: `dolinovadev`

## Décision

**Lot 5 clos** pour le critère de sortie **OBJ-02** (utilisateur standard sans `dolinova.legacy` : pages mappées → routes Nova ; pages non mappées → `#/classic` in-shell). Reportés volontairement : concepteur drag-and-drop, icônes PWA upload, e2e Playwright OBJ-02 (→ Lot 7 / CI).

## Critères

| ID | Statut |
|---|---|
| CA-50 Redirect listes / admin modules | OK (map centralisée) |
| CA-51 Filet `#/classic` | OK |
| CA-52 Droit `dolinova.legacy` | OK |
| CA-53 Compteurs MOD-31 | OK |
| CA-54 Nav Users / Groups | OK |
| CA-55 Désactivation module | OK (aucune modif cœur) |

## Isolation multi-société (enseignement MultiCompany)

Appliqué sans complexité partage : filtre strict `entity = $conf->entity`, FK visibles, docs `DOL_DATA_ROOT/<entity>/`, `entity` obligatoire en écriture, switch `$mc` vérifié, invitations bornées.

## Suite

Lot 7 — Diffusion (guides, site docs, zip GitHub / Dolistore).
