# ADR-0002 — Toutes les écritures passent par l'outbox

- **Statut** : accepté
- **Date** : 2026-12-01

## Contexte

L'application doit fonctionner hors ligne avec numérotation temporaire. Maintenir deux chemins d'écriture (en ligne direct / hors ligne différé) double les cas de test et produit des comportements divergents.

## Décision

Toute écriture est d'abord enregistrée comme opération dans la file locale (UUID, dépendances, version de base), puis envoyée immédiatement si le réseau est disponible. Le serveur applique chaque opération de façon idempotente (journal `dolinova_oplog`).

## Conséquences

- ➕ Un seul chemin de code, testable en coupant le réseau.
- ➕ Interface optimiste, pas de perte de saisie en cas de coupure.
- ➕ Pas de doublon en cas de renvoi.
- ➖ Les erreurs de validation serveur arrivent de façon asynchrone : l'interface doit savoir les présenter après coup (centre de synchronisation).
