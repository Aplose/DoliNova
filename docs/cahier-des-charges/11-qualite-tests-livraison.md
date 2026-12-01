# 11. Qualité, tests et livraison

## 11.1 Tests

| Niveau | Outil | Contenu |
|---|---|---|
| Unitaires front | Vitest (ou Jest) | Moteur de métadonnées, calculs de taxes locaux, outbox, résolution de conflits, migrations IndexedDB |
| Unitaires PHP | PHPUnit (comme Dolibarr) | Handlers du gateway, couche de compatibilité, idempotence |
| Intégration | PHPUnit + Dolibarr réel (images Docker 24.0, N-1, develop) | Chaque action du gateway sur une base de démonstration |
| End-to-end | Playwright | Parcours critiques bureau et mobile (émulation), dont scénarios hors ligne (coupure réseau, reprise, conflit, double envoi) |
| Parité calculs | Script dédié | Les totaux calculés hors ligne (OFF-24) comparés aux totaux Dolibarr sur un jeu de documents de référence |
| Accessibilité | axe-core dans Playwright | WCAG AA sur tous les écrans génériques et chaque thème |
| Performance | Lighthouse CI | Budgets UX-14 |

## 11.2 Intégration continue (GitHub Actions)

- Lint (ESLint, PHP_CodeSniffer avec les règles Dolibarr), tests, build de l'app.
- Matrice Dolibarr × PHP selon les versions supportées.
- Construction du **zip de module** prêt à installer (`module_dolinova-X.Y.Z.zip`), conforme aux exigences de publication Dolistore.
- Publication des releases GitHub avec le zip et les notes de version.

## 11.3 Conventions

- Code et commentaires en anglais, documentation utilisateur en français et en anglais.
- Commits conventionnels (`feat:`, `fix:`, `docs:`…), branches `main` (stable) et `develop`.
- Chaque exigence du cahier des charges est tracée par une issue portant son identifiant.
- Licence GPL-3.0-or-later pour le module ; en-têtes de licence dans chaque fichier source.

## 11.4 Livraison et diffusion

- Dépôt public `github.com/Aplose/DoliNova`.
- Diffusion du zip : releases GitHub, boutique Ma Gestion Cloud, Dolistore quand la validation des modules reprendra.
- Instance de démonstration publique (données fictives, réinitialisée chaque nuit).
