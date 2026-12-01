# Manifeste v1 et SDK d’extension

## Niveaux

| Niveau | Fichier additif | Effet |
|---|---|---|
| 0 | — | Descripteurs `$fields` / menus Dolibarr |
| 1 | `dolinova.manifest.json` à la racine du module | Icônes, vues, offline, attachTo, aide |
| 2 | Actions PHP `DoliNovaActionInterface` | Nouvelles actions gateway |
| 3 | Web Component + entrée `webComponents` dans le manifeste | Écran custom dans le shell |

Schéma JSON : [`schemas/manifest-v1.json`](../../schemas/manifest-v1.json).

## Découverte

DoliNova charge, dans l’ordre (premier gagne par module) :

1. `htdocs/custom/<module>/dolinova.manifest.json`
2. `htdocs/custom/<module>/class/dolinova/Manifest.php`
3. Ponts livrés avec DoliNova : `htdocs/custom/dolinova/integrations/<module>/dolinova.manifest.json`

Un manifeste hors plage `minDoliNova`/`maxDoliNova` est **désactivé** (`status: disabled`) sans casser l’app. Si le module Dolibarr n’est pas activé : `status: module_disabled`.

## SDK npm

Package : `@aplose/dolinova-sdk` (dépôt `packages/dolinova-sdk`, GPL-3.0-or-later).

Le shell publie `window.DoliNova` (session, data, ui, theme, i18n) avant d’injecter les scripts déclarés dans `webComponents`.

## Intégrations Aplose livrées (Lot 6)

Ponts niveau 1 sans toucher au code existant des modules :

- `integrations/doliphotos/`
- `integrations/dolipocket/`
- `integrations/trainingmanagement/`

Les éditeurs peuvent aussi déposer le même fichier à la racine de leur module pour une source `module` prioritaire.
