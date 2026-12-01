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

- **Dolibarr 24.0.x** (latest stable at project start: 24.0.4, 25 Nov 2026), forward-compatible with **25.0** (develop).
- **Angular**: latest stable major at kick-off, upgraded every 6 months with `ng update`.

## Repository layout

The repository keeps three independent parts:

```
dolinovadolibarr/   Dolibarr module = content of htdocs/custom/dolinova/
                    (descriptor, AJAX gateway, device endpoint, SQL, compat layer, admin)
dolinovaangular/    Angular PWA source; `ng build` outputs into dolinovadolibarr/app/browser/
docs/               Project documentation
  cahier-des-charges/   Full functional & technical specification (FR)
  adr/                  Architecture Decision Records
  specifications/       Detailed, normative specs (gateway contract, SQL, module descriptor, lot 0)
  registre-proxys.md    Business logic taken from Dolibarr pages
schemas/            JSON schemas (module manifest)
```

`dolinovadolibarr/` never depends on `dolinovaangular/` sources, only on its build output; `dolinovaangular/` only talks to `dolinovadolibarr/` through the versioned gateway contract.

## Documentation

Start with the specification: [docs/cahier-des-charges/00-sommaire.md](docs/cahier-des-charges/00-sommaire.md)

## Status

📐 Lot 0 in progress — module + gateway + env dolinovadev operational; Angular PWA building. Contributions and feedback welcome through issues.

## License

GPL-3.0-or-later — see [LICENSE](LICENSE). © 2026 [Aplose](https://www.aplose.fr), Dolibarr Preferred Partner.

*Dolibarr is a trademark of the Dolibarr association. DoliNova is an independent community module.*
