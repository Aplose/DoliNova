# DoliNova — Angular app

Source of the DoliNova Progressive Web App (Angular 22, standalone components, signals, **zoneless**, Angular Material 3, Dexie).

- `ng build` outputs into `../dolinovadolibarr/app/browser/`, loaded by the module's Angular loader (desktop, inside Dolibarr) and by `public/app.php` (installed PWA, device mode).
- The app talks to the module only through the versioned gateway contract (`docs/specifications/01-contrat-gateway.md`). It never calls the Dolibarr REST API.

## Commands

```bash
npm install
npm run build      # production build -> ../dolinovadolibarr/app/browser/ (hashed, minified)
npm run watch      # ng build --watch (development config, no hashing) -> same output folder
npm test           # vitest (outbox / sync logic on fake-indexeddb, utilities)
npm run icons      # regenerate public/icons/*.png from icon-source/icon.svg (ImageMagick)
```

`watch` is the loop to use with the module symlinked in `htdocs/custom/dolinova`: reload the Dolibarr page after each rebuild. `npm run build|watch` first runs `scripts/sync-version.mjs`, which writes `src/app/version.ts` from `package.json` (0.1.0, contract v1) and warns if `modDoliNova.class.php` declares another version. Keep `package.json`, the module `$this->version` and `public/sw-dolinova.js` (`VERSION`) in sync.

## Conventions

- **Zoneless**: `provideZonelessChangeDetection()` in `app.config.ts`, no `zone.js` anywhere (`polyfills: []`). Every component is `OnPush`; async results update **signals** only.
- **Hash routing** (`#/societe`, `#/societe/new`, `#/societe/42`, `#/sync`, `#/pair`): the PHP loaders cannot rewrite deep links. `?k=` pairing links work in the page URL or inside the hash.
- **`base href`**: `./` in the build; the PHP loader injects `<base href=".../app/browser/">` and the `<app-root>` element.
- **Fonts/icons** (Roboto, Material Icons) are bundled via `@fontsource/*` — no CDN. Critical-CSS inlining is disabled (loader-friendly, CSP-friendly).
- **No secret in the browser.** The only token handled is the Dolibarr CSRF token (from `session.whoami`) and the per-device token (IndexedDB, device mode).

## Structure

```
src/app/
  app.ts|html|scss          Shell: top bar (online/offline, pending count), menu from meta.catalog, banners
  app.routes.ts             /societe, /societe/new, /societe/:id, /sync, /pair
  core/
    config.ts               Optional window.__DOLINOVA__ runtime config + gateway URL derivation
    gateway.service.ts      Envelope v=1, session cookie (credentials: include) + CSRF / X-DoliNova-Token, error codes
    db.ts                   Dexie: objects, outbox, idmap, meta
    outbox.service.ts       ALL writes (optimistic local write + operation), immediate push, retry/back-off
    sync.service.ts         sync.pull (initial/differential), sync.push, localId → id replacement
    object-data.service.ts  Reads: server (online) / local replica (offline)
    meta.service.ts         meta.catalog / meta.schema, cached in Dexie
    device.service.ts       Device identity, pairing state, per-device sequence
    link-options.service.ts autocomplete dictionaries (country), cached
    pwa.service.ts          Service worker registration, install prompt
  pages/                    entity-list (table ≥ 600 px / cards below), entity-detail (card, edit, create),
                            sync-center, fix-dialog, pair
  ui/                       entity-form (driven by meta.schema), link-autocomplete, confirm-dialog
  i18n/                     fr / en strings of DoliNova's own UI (field labels come from Dolibarr)
public/
  sw-dolinova.js            Network-first service worker (offline fallback cache only)
  manifest.webmanifest, icons/
scripts/                    sync-version.mjs, make-icons.mjs
```

## Runtime config (optional)

The loader MAY define, before the app script, a non-sensitive object:

```html
<script>window.__DOLINOVA__ = { mode: 'session', moduleUrl: '/custom/dolinova/', scope: 'u3e1' };</script>
```

| Key | Meaning | Default |
|---|---|---|
| `mode` | `session` or `device` | `device` when the page path is `/public/*.php`; otherwise `device` only if a device token is stored, else `session` |
| `moduleUrl` | Module root (gateway = `ajax/gateway.php` or `public/gateway.php` under it) | derived from `<base href>` (`../../`) |
| `sessionGatewayUrl` / `deviceGatewayUrl` | Explicit gateway URLs | derived |
| `loginUrl` | Where to send the user on `SESSION_EXPIRED` | module root |
| `swUrl` | Service worker script, or `false` to disable | `sw-dolinova.js` next to `index.html` (not registered on `/public/*.php` pages, which register `public/sw.php` themselves) |
| `scope` | Local database suffix (user/entity) so replicas are never shared | none (`dolinova`) |

## Service worker

`public/sw-dolinova.js` is **network-first** for every intercepted request (cache is only an offline fallback), never touches `gateway.php`, and accepts `{type:'CACHE_URLS', urls}` messages so the first visit becomes available offline. `public/sw.php` (PHP) may `importScripts('../app/browser/sw-dolinova.js')` to reuse it with a module-wide scope.

## Assumptions to confirm with the gateway

- Country autocomplete (`fk_pays`, `linkElement = c_country`): the contract has no dictionary action, so the app calls `object.list` with `element = c_country` (rows `{rowid, label|nom}`) and caches the labels. Until the server supports it (or ships `options` in `meta.schema`), a raw numeric id can be typed.
- `object.update` answers with `{ tms }` (or `{ object: { tms } }`); otherwise the app re-reads the object to learn its new `tms`.
