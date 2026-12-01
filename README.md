# DoliNova

**A new star for Dolibarr.** DoliNova is a free (GPL-3.0-or-later) Dolibarr module that wraps the whole Dolibarr ERP/CRM experience in a modern Angular Progressive Web App — responsive, installable on phones, themable, and usable offline.

> 🇫🇷 **DoliNova** est un module Dolibarr libre qui encapsule toutes les fonctionnalités de Dolibarr dans une application Angular moderne (PWA installable, responsive, multi-thèmes, hors ligne) et masque l'ancienne interface PHP — **sans jamais utiliser l'API REST**.

---

## Key principles

| Principle | What it means |
|---|---|
| **No REST API, ever** | The app talks to Dolibarr only through same-origin AJAX endpoints shipped by the module, authenticated by the standard Dolibarr session + CSRF token. |
| **Dolibarr business logic stays in Dolibarr** | Every write goes through Dolibarr classes, triggers and hooks (or existing page actions). DoliNova never writes SQL on core tables. |
| **Metadata-driven UI** | Screens are generated from Dolibarr object metadata (`$fields`) + extrafields + admin layouts. Any standard or custom module appears automatically. |
| **Offline-first** | Local IndexedDB replica, ordered outbox queue, temporary numbering, conflict resolution, device pairing (as in DoliPhotos). |
| **Zero-change integration** | Modules built with Dolibarr ModuleBuilder (all Aplose modules) are integrated without modifying their code; an optional manifest unlocks richer screens. |
| **Built for upgrades** | Compatibility layer per Dolibarr major version, CI against current, previous and `develop` Dolibarr branches, versioned internal contract. |

## Target versions

- **Dolibarr 24.0.x** (latest stable at project start: 24.0.4), forward-compatible with **25.0** (develop).
- **Angular**: latest stable major, upgraded regularly with `ng update`.

## Repository layout

```
dolinovadolibarr/   Dolibarr module = content of htdocs/custom/dolinova/
dolinovaangular/    Angular PWA source; `ng build` → dolinovadolibarr/app/browser/
docs/               Project documentation + VitePress site (`npm run docs:build`)
scripts/            Packaging (`build-module-zip.sh` → dist/module_dolinova-*.zip)
```

## Documentation

| Audience | Link |
|---|---|
| Users | [docs/guide-utilisateur/](docs/guide-utilisateur/README.md) |
| Administrators | [docs/guide-administrateur/](docs/guide-administrateur/README.md) |
| Developers | [docs/guide-developpeur/](docs/guide-developpeur/README.md) |
| Spec / ADR | [docs/cahier-des-charges/00-sommaire.md](docs/cahier-des-charges/00-sommaire.md) |

Build the static site: `cd docs && npm ci && npm run docs:build`

## Packaging

```bash
cd dolinovaangular && npm ci && npm run build
./scripts/build-module-zip.sh   # → dist/module_dolinova-<version>.zip (root folder: dolinova/)
```

## Status

🚀 **Lots 0–6 livrés** ; **Lot 5 (OBJ-02) clos** ; **Lot 7 (diffusion) en cours** — guides, site docs, zip Dolistore/GitHub, écran Nouveautés. Release publique taguée après validation.

## License

GPL-3.0-or-later — see [LICENSE](LICENSE). © 2026 [Aplose](https://www.aplose.fr), Dolibarr Preferred Partner.

*Dolibarr is a trademark of the Dolibarr association. DoliNova is an independent community module.*
