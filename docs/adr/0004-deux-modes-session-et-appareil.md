# ADR-0004 — Deux modes d'accès : session et appareil

- **Statut** : accepté
- **Date** : 2026-12-01

## Contexte

Sur ordinateur, l'utilisateur est déjà connecté à Dolibarr. Sur téléphone, une PWA installée qui dépend d'une session Dolibarr expire, demande des ressaisies de mot de passe et bloque la synchronisation hors ligne. DoliPhotos a déjà résolu ce problème avec des invitations et un jeton d'appareil, sans passer par l'API REST.

## Décision

- **Mode session** : app chargée dans une page Dolibarr du module, appels `ajax/gateway.php` avec cookie de session et jeton CSRF.
- **Mode appareil** : PWA servie par `public/app.php`, appairée par invitation (lien `activate.php?k=` / QR code ou code à 6 chiffres), appels `public/gateway.php` avec l'en-tête `X-DoliNova-Token`.
- Les deux points d'entrée partagent le même registre d'actions et les mêmes contrôles de droits.

## Conséquences

- ➕ Continuité avec DoliPhotos ; un appairage commun aux apps Aplose devient possible.
- ➕ Synchronisation en arrière-plan sans session à maintenir.
- ➖ Le jeton d'appareil est un secret longue durée : révocation administrateur, expiration par inactivité et limitation des tentatives d'appairage sont obligatoires.
