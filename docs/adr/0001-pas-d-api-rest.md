# ADR-0001 — Ne jamais utiliser l'API REST de Dolibarr

- **Statut** : accepté
- **Date** : 2026-12-01

## Contexte

Le prototype NewDoli consommait l'API REST de Dolibarr (`/api/index.php`) avec une clé d'API. Cela impose d'activer le module API, de gérer des clés par utilisateur, et l'API ne couvre qu'une partie des objets, des actions et des hooks ; elle ne connaît pas les extrafields de façon homogène ni les modules custom sans développement spécifique.

## Décision

DoliNova n'appelle jamais l'API REST. L'application, servie depuis le module sur la même origine que Dolibarr, communique uniquement avec des endpoints AJAX du module qui incluent `main.inc.php` et appellent directement les classes métier Dolibarr.

## Conséquences

- ➕ Session, droits, entité, langue et CSRF Dolibarr natifs ; aucune clé d'API à distribuer.
- ➕ Accès à toute la logique PHP (classes, triggers, hooks, actions de pages), donc à tous les modules installés.
- ➕ Fonctionne même si le module API est désactivé (cas fréquent pour des raisons de sécurité).
- ➖ DoliNova dépend des API PHP internes de Dolibarr, moins stables que l'API REST → couche de compatibilité obligatoire et CI sur `develop` (chapitre 10).
- ➖ L'app ne peut pas être hébergée sur un autre domaine que Dolibarr (assumé : c'est un module).
