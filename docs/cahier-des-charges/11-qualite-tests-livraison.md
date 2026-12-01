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

Décisions du 01/12/2026 :

- **Licence** : GPL-3.0-or-later pour tout le dépôt (module, app, SDK d'extension), conformément aux règles Dolibarr pour les modules (œuvre dérivée de Dolibarr GPL v3+).
- **Démarrage** : diffusion **uniquement sur GitHub** (`github.com/Aplose/DoliNova`, releases avec le zip du module). Pas de déploiement sur Ma Gestion Cloud dans un premier temps.
- **Modèle** : libre (code public) mais **payant sur Dolistore** pour le zip prêt à installer, dès que la validation des modules par l'association Dolibarr aura repris.
- Pas d'instance de démonstration publique (décidé le 01/12/2026) : captures d'écran et vidéos dans la documentation.
