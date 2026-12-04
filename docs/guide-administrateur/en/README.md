# DoliNova administrator guide

Install, settings, multi-company, devices, classic UI masking.  
Français : [../README.md](../README.md)

## Requirements

- Dolibarr **24.0.x** (or 25 when validated)
- PHP in Dolibarr’s supported range
- Dolibarr admin rights (super-admin `entity = 0` for native subsidiaries)

## Install

1. Unpack the zip into `htdocs/custom/dolinova/` (or `htdocs/dolinova/` for Dolistore layout).
2. Enable **DoliNova** (Home → Setup → Modules).
3. Grant `dolinova → use` to relevant users.
4. Build the app if needed: `dolinovaangular/` → `npm ci && npm run build` (output in `dolinovadolibarr/app/browser/`).

## General settings (in-app)

**Settings → General**:

| Option | Effect |
|---|---|
| DoliNova as default UI | Dolibarr home → DoliNova (MOD-20) |
| Redirect classic pages | Mapped list/card → Nova routes; others → in-shell classic (MOD-21/22) |
| Title / colour / theme | Minimal white-label (UX-06) |
| Invites / device inactivity | Pairing policy |

## Hiding classic UI (OBJ-02)

1. Enable **Redirect classic pages**.
2. Do **not** grant `dolinova → legacy` to standard users.
3. Admins keep “Classic interface” in the menu (in-shell frame).
4. Usage counters: Settings → General (MOD-31).

## Modules, extrafields, screens

- **Modules**: enable / generated config or classic setup in embed.
- **Extrafields**: CRUD on catalogue elements.
- **Screens**: visible / required / order per context.

## Users, groups, rights

Settings → Users / Groups (`#/users`, `#/groups`). Rights remain Dolibarr’s.

## Multi-company

- **Without MultiCompany**: `llx_dolinova_entity`, subsidiaries by super-admin, strict `entity = session`.
- **Migrating from MultiCompany**: Settings → Import entities copies `llx_entity` (metadata + `options`) and archives sharing maps (`element_sharing`, `entity_thirdparty`) into `llx_dolinova_*` tables for a future native activation; runtime stays isolated while MC is enabled.
- **With MultiCompany**: switch via `$mc`; DoliNova never writes `llx_entity`.
- Company switch blocked if outbox is non-empty; app reloads after switch.

## Devices

1. Settings → Devices → create invite (code shown once).
2. Revoke / remote wipe only from this screen (not from the phone).

## Module check

Settings → Check: tables, Angular build, **Reload module** (safe disable/enable).

## Uninstall

Disable the module: classic Dolibarr UI is intact (no core file changes).
