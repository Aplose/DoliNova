# ADR-0005 — Redirection des pages classiques via `module_parts['js']`

- Status: accepted
- Date: 2026-12-01
- Lot: 0

## Contexte

MOD-21 / D15 : lorsque `DOLINOVA_REDIRECT_LEGACY = 1` et que l'utilisateur n'a pas le droit `dolinova.legacy`, les pages `societe/list.php` et `societe/card.php` doivent ouvrir l'équivalent DoliNova.

Deux mécanismes étaient envisageables : un hook PHP (`main` / `doActions`) ou un script injecté via `module_parts['js']`.

## Décision

Utiliser **`module_parts['js']` → `/dolinova/js/dolinova-redirect.js.php`**.

## Conséquences

- Injection automatique sur les pages Dolibarr sans modifier le core.
- Le script PHP peut lire la session / les droits et n'émettre la redirection que si nécessaire.
- Moins fragile que des hooks dispersés sur chaque contexte de page tiers.
