# DoliNova — Angular app

Source of the DoliNova Progressive Web App (Angular, standalone components, signals, Angular Material, Dexie).

- `ng build` outputs into `../dolinovadolibarr/app/browser/`, loaded by the module's Angular loader (desktop, inside Dolibarr) and by `public/app.php` (installed PWA, device mode).
- The app talks to the module only through the versioned gateway contract (`docs/cahier-des-charges/03-architecture.md`). It never calls the Dolibarr REST API.

*Specification phase — no code yet.*
