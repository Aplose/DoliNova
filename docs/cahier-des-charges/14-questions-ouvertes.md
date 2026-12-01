# 14. Questions ouvertes

À trancher pendant la rédaction ; chaque réponse devient une ADR ou une mise à jour du chapitre concerné.

| # | Question | Pistes | Statut |
|---|---|---|---|
| Q1 | Nom définitif du projet | DoliNova | Décidé (01/12/2026) |
| Q2 | Versions Dolibarr supportées au lancement | Dolibarr 24 et versions supérieures uniquement | Décidé (01/12/2026) |
| Q3 | Réutilisation du code de NewDoli ? | Rien n'est repris ; dépôt archivé | Décidé (01/12/2026) |
| Q4 | Mécanisme exact d'appairage de DoliPhotos | Documenté au §6.2 ; factorisation en bibliothèque commune à planifier (SEC-15) | Décidé (01/12/2026) |
| Q5 | Bibliothèque UI | Angular Material 3 + CDK (comme DoliPhotos) | Décidé (01/12/2026) |
| Q6 | Licence du SDK d'extension | **GPL-3.0-or-later**, comme le module. Règles Dolibarr : un module est une œuvre dérivée de Dolibarr (GPL v3+) et doit être sous GPL ou une licence OSI compatible GPL v3+ ; Dolistore applique la même règle et distribue sous GPL v3+ un module sans licence indiquée. Une licence plus permissive pour le SDK n'apporterait donc rien aux modules (y compris les modules Aplose vendus, eux aussi GPL-compatibles). | Décidé (01/12/2026) |
| Q7 | Reprise du wiki Dolibarr dans l'aide embarquée | **Non** : aucune page du wiki n'est reprise ; l'aide embarquée est mise en attente | Décidé (01/12/2026) |
| Q8 | Usage du préfixe « Doli » | Autorisé : les règles de marque Dolibarr acceptent un nom où « Dolibarr » n'est utilisé que partiellement et complété d'autres syllabes dans le même mot (exemples officiels : DoliDroid, DoliSale, DoliCloud). Mention « Dolibarr is a trademark of the Dolibarr association » conservée dans le README. | Décidé (01/12/2026) |
| Q9 | Déploiement sur Ma Gestion Cloud | Pas de déploiement MGC au démarrage : le module est disponible **uniquement sur GitHub** pour commencer | Décidé (01/12/2026) |
| Q10 | Modèle de diffusion | **Libre (code public GPL sur GitHub) mais payant sur Dolistore** (zip prêt à installer). Dolistore : publication quand la validation des modules par l'association aura repris. | Décidé (01/12/2026) |
| Q11 | Pages classiques quand DoliNova est actif | **Redirection vers DoliNova** de toute page qui a un équivalent ; les autres s'ouvrent dans la vue classique intégrée. Mécanisme technique (hook PHP ou script injecté) choisi au lot 0. | Décidé (01/12/2026) |
| Q12 | Périmètre des calculs locaux hors ligne (OFF-24) | **Complet** : taxes, remises ligne et globales, multi-devises, unités | Décidé (01/12/2026) |
| Q13 | Appairage commun avec DoliPhotos / DoliPocket ? | **Non** : appairage propre à DoliNova (DoliPhotos reste inchangé) | Décidé (01/12/2026) |
| Q14 | Instance de démonstration publique ? | **Non** | Décidé (01/12/2026) |
