# Guide utilisateur DoliNova

Interface moderne de Dolibarr : listes, fiches, hors ligne, synchronisation.  
English: [en/README.md](en/README.md)

## Premiers pas

1. Ouvrez DoliNova (menu Dolibarr ou URL `/custom/dolinova/`).
2. Connectez-vous avec votre compte Dolibarr si la session a expiré.
3. Le **tableau de bord** affiche les indicateurs choisis par l’administrateur.

## Navigation

- **Menu latéral** : objets métier (tiers, factures…) groupés comme dans Dolibarr.
- **Recherche** : `Ctrl`/`Cmd`+`K`.
- **Centre de synchronisation** : opérations en attente, erreurs, conflits.
- **Paramétrage** : réservé aux administrateurs.

## Listes et fiches

- En ligne : données serveur, pagination.
- Hors ligne : données déjà synchronisées ; créations avec référence temporaire `~…` jusqu’à la synchro.
- Les actions de workflow (valider, PDF, mail…) apparaissent selon vos droits et le statut de l’objet.

## Mode hors ligne

1. Travaillez normalement ; l’indicateur passe à « Hors ligne ».
2. Les écritures vont dans la file d’attente (outbox).
3. Au retour réseau, synchronisez (bouton ou ouverture de l’app).
4. En cas de conflit : choisir la version serveur ou la vôtre dans le centre de sync.

## Appareil mobile (PWA)

1. L’administrateur crée une **invitation** (Paramétrage → Appareils).
2. Ouvrez le lien sur le téléphone, saisissez le code à 6 chiffres.
3. Installez l’app (partage iOS / bannière Android).
4. L’appareil reste lié à **une société** ; la révocation se fait uniquement côté admin.

## Écran classique

Certaines pages Dolibarr non encore modernisées s’ouvrent dans un cadre « Écran classique » à l’intérieur de DoliNova. Ce n’est pas l’ancienne interface plein écran.

## FAQ

| Question | Réponse |
|---|---|
| Je vois encore l’ancienne interface | Demandez à l’admin d’activer la redirection legacy, ou d’enlever le droit « interface classique ». |
| Ma création a une ref `~TI-…` | Normale hors ligne ; elle sera remplacée à la synchronisation. |
| Puis-je changer de société sur le téléphone ? | Non en mode appareil ; une invitation = une société. |
