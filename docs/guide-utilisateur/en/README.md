# DoliNova user guide

Modern Dolibarr UI: lists, cards, offline, sync.  
Français : [../README.md](../README.md)

## Getting started

1. Open DoliNova (Dolibarr menu or `/custom/dolinova/`).
2. Sign in with your Dolibarr account if the session expired.
3. The **dashboard** shows KPIs chosen by your administrator.

## Navigation

- **Side menu**: business objects grouped like Dolibarr.
- **Search**: `Ctrl`/`Cmd`+`K`.
- **Sync centre**: pending ops, errors, conflicts.
- **Settings**: administrators only.

## Lists and cards

- Online: server data with pagination.
- Offline: previously synced data; creates use a temporary `~…` reference until sync.
- Workflow actions (validate, PDF, mail…) depend on your rights and object status.

## Offline

1. Keep working; the status shows Offline.
2. Writes go to the outbox.
3. When back online, sync (button or reopen the app).
4. On conflict: keep server or keep yours in the sync centre.

## Mobile PWA

1. Admin creates an **invite** (Settings → Devices).
2. Open the link on the phone and enter the 6-digit code.
3. Install the app (iOS share / Android banner).
4. The device is bound to **one company**; unpair only from the admin UI.

## Classic screen

Some Dolibarr pages not yet modernised open in an in-app “Classic screen” frame — not the full legacy chrome.

## FAQ

| Question | Answer |
|---|---|
| I still see the old UI | Ask admin to enable legacy redirect, or remove the “classic UI” right. |
| My create has ref `~TI-…` | Expected offline; replaced on sync. |
| Can I switch company on the phone? | Not in device mode; one invite = one company. |
