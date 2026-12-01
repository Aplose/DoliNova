# ADR-0003 — Interface pilotée par les métadonnées, extensions en Web Components

- **Statut** : proposé
- **Date** : 2026-12-01

## Contexte

DoliNova doit couvrir tous les modules standard et custom, présents et futurs, et intégrer les modules Aplose sans les modifier, tout en survivant aux montées de version d'Angular.

## Décision

1. Les écrans sont générés à partir de `$fields`, des extrafields, de descripteurs complémentaires pour les objets historiques et de layouts paramétrés.
2. Les écrans sur mesure fournis par des modules tiers sont des **Web Components** autonomes chargés dynamiquement, qui dialoguent avec le shell via un SDK versionné.

## Conséquences

- ➕ Couverture automatique de tout module ModuleBuilder (niveau 0).
- ➕ Pas de couplage de version Angular entre DoliNova et les extensions.
- ➖ Les objets historiques du cœur nécessitent des descripteurs maintenus par version Dolibarr.
- ➖ Les Web Components embarquent leur propre runtime (poids) : à surveiller, budget de taille par extension.
