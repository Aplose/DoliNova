# 14. Questions ouvertes

À trancher pendant la rédaction ; chaque réponse devient une ADR ou une mise à jour du chapitre concerné.

| # | Question | Pistes | Statut |
|---|---|---|---|
| Q1 | Nom définitif du projet | DoliNova (proposé) / DoliAir / DoliOne | À valider |
| Q2 | Versions Dolibarr supportées au lancement : 24 seule, ou 23 + 24 ? | Base MGC actuelle à vérifier | Ouvert |
| Q3 | Réutilisation du code de NewDoli (Angular 20, Dexie) ? | Reprendre les briques non liées à l'API (connectivité, Dexie, PWA), archiver le dépôt | Ouvert |
| Q4 | Mécanisme exact d'appairage de DoliPhotos : à documenter pour le factoriser (SEC-14) | Extraire une bibliothèque commune | Ouvert |
| Q5 | Bibliothèque UI : Angular Material 3 (proposé) ou alternative (PrimeNG, Spartan + Tailwind) | Critère n° 1 : facilité des mises à jour | Ouvert |
| Q6 | Licence du SDK d'extension : GPL (comme le module) ou LGPL (pour permettre des extensions propriétaires) | Impact sur les modules Aplose vendus | Ouvert |
| Q7 | Licence du contenu du wiki Dolibarr pour la base de connaissances embarquée (DOC-05) | Vérifier auprès de l'association Dolibarr | Ouvert |
| Q8 | Usage du préfixe « Doli » : vérifier la politique de marque de l'association Dolibarr | Préfixe courant dans l'écosystème | Ouvert |
| Q9 | Activation par défaut sur Ma Gestion Cloud (Essentiel, offres métier, Premium) ? | Bêta sur instances volontaires d'abord | Ouvert |
| Q10 | Modèle de diffusion : module gratuit et libre ; valeur commerciale via les modules Aplose, les profils métier et l'hébergement MGC ? | | Ouvert |
| Q11 | Mécanisme de redirection des pages classiques (MOD-21) : hook PHP vs script injecté | Décidé au lot 0 | Ouvert |
| Q12 | Périmètre exact des calculs locaux hors ligne (OFF-24) : taxes simples seulement, ou aussi remises, multi-devises, unités ? | | Ouvert |
