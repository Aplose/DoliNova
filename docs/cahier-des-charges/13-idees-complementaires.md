# 13. Idées complémentaires

Propositions à arbitrer, classées par valeur perçue pour l'utilisateur.

## Productivité

1. **Palette de commandes** (`Ctrl+K`) : chercher un objet ET lancer une action (« nouvelle facture pour Dupont », « mes tickets ouverts »).
2. **Création depuis n'importe quoi** : partager une photo, un PDF ou un texte depuis une autre app du téléphone vers DoliNova (Web Share Target API) → rattachement à un tiers, création de note de frais, de ticket…
3. **Dictée vocale** dans les champs texte (notes d'intervention, comptes rendus).
4. **Vues enregistrées partagées** et **actions de masse** sur listes filtrées.
5. **Duplication intelligente** : « refaire la facture du mois dernier pour ce client ».
6. **Chronologie unifiée** par tiers : devis, factures, mails, appels, tickets, interventions, sur une seule frise.

## Terrain

7. **Scan** code-barres/QR natif (BarcodeDetector API, repli bibliothèque JS) pour produits, lots/séries, inventaire tournant.
8. **Carte des tiers** et tournée du jour (géolocalisation des fiches, itinéraire).
9. **Signature à l'écran** et remise immédiate du PDF signé.
10. **Mode kiosque** (tablette en atelier, salle de formation, accueil) limité à quelques écrans.

## Notifications

11. **Notifications push Web** (protocole Web Push, clés VAPID auto-générées, envoi depuis les triggers Dolibarr) : ticket assigné, facture payée, rappel d'agenda, devis signé.
12. **Résumé du matin** dans l'app : agenda, relances à faire, impayés, tâches du jour.

## Écosystème Aplose

13. **Pont DoliPhotos** : bouton photo sur toute fiche, galerie dans l'onglet Documents (sans appairage commun, cf. Q13).
14. **Pont DoliPocket** (scan de tickets → notes de frais / factures fournisseurs) comme action de création rapide.
15. **Profils métier prêts à l'emploi** (layouts + profils hors ligne + thème) importables en un clic : Formation, BTP, Véto, Ferme… alignés sur les offres métier MGC.
16. **Marque blanche** pour les partenaires (réseau Aplose).

## Administration et confiance

17. **Mode démo** : bascule sur une entité de démonstration pour former les utilisateurs sans toucher aux vraies données.
18. **Tableau de santé** : version Dolibarr, compatibilité, écrans encore en vue classique (MOD-31), appareils, opérations en échec.
19. **Statistiques d'usage locales** (jamais envoyées à l'extérieur) pour savoir quels écrans moderniser en priorité.
20. **Assistant d'aide** optionnel basé sur la documentation (§9.3).

## Technique

21. **Rafraîchissement temps réel** (Server-Sent Events) quand un autre utilisateur modifie l'objet ouvert.
22. **Empaquetage Capacitor** ultérieur pour publication sur les stores si un client l'exige (même code).
23. **Kit de tests de compatibilité** offert aux éditeurs de modules : « mon module est-il prêt pour DoliNova ? ».
