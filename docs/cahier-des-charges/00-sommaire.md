# Cahier des charges — DoliNova

| | |
|---|---|
| **Projet** | DoliNova — nouvelle expérience utilisateur pour Dolibarr |
| **Maître d'ouvrage** | Aplose (Olivier Andrade Sanchez) |
| **Licence** | GPL-3.0-or-later, dépôt public `github.com/Aplose/DoliNova` |
| **Version du document** | 0.3 — spécifications détaillées du lot 0 ajoutées (1er décembre 2026) |
| **Dolibarr de référence** | 24.0.x (dernière stable : 24.0.4 du 25/11/2026), compatibilité anticipée 25.0 |

## Sommaire

1. [Contexte et objectifs](01-contexte-objectifs.md)
2. [Périmètre fonctionnel](02-perimetre-fonctionnel.md)
3. [Architecture technique](03-architecture.md)
4. [Moteur de métadonnées, champs et écrans](04-metadonnees-champs-ecrans.md)
5. [Hors ligne, file d'attente et synchronisation](05-hors-ligne-synchronisation.md)
6. [Authentification, appairage et sécurité](06-authentification-appairage-securite.md)
7. [Thèmes, responsive et accessibilité](07-themes-ux-accessibilite.md)
8. [Gestion des modules et intégration des modules Aplose](08-modules-et-extensions.md)
9. [Documentation et aide en ligne](09-documentation-aide.md)
10. [Mises à jour et compatibilité](10-mises-a-jour-compatibilite.md)
11. [Qualité, tests et livraison](11-qualite-tests-livraison.md)
12. [Découpage en lots](12-lots-roadmap.md)
13. [Idées complémentaires](13-idees-complementaires.md)
14. [Questions ouvertes](14-questions-ouvertes.md)

Décisions d'architecture : [../adr/](../adr/)

## Spécifications détaillées (normatives pour le développement)

1. [Contrat du gateway](../specifications/01-contrat-gateway.md)
2. [Modèle de données](../specifications/02-modele-donnees.md)
3. [Descripteur du module](../specifications/03-descripteur-module.md)
4. [Descripteurs des objets du cœur](../specifications/04-descripteurs-coeur.md)
5. [Lot 0 — tâches et critères d'acceptation](../specifications/05-lot-0.md)

Annexes : [registre des logiques reprises des pages Dolibarr](../registre-proxys.md), [schéma JSON du manifeste](../../schemas/manifest-v1.json).

En cas de divergence, les spécifications détaillées priment sur le cahier des charges.

## Conventions

- **DOIT** : exigence obligatoire. **DEVRAIT** : recommandé. **PEUT** : optionnel.
- Chaque exigence porte un identifiant (`ARC-01`, `OFF-03`…) pour être reprise dans les issues GitHub.
- « Gateway » désigne les points d'entrée AJAX du module (`/custom/dolinova/ajax/…`), à distinguer de l'API REST de Dolibarr que DoliNova n'utilise jamais.
