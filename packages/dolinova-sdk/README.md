# @aplose/dolinova-sdk

SDK d’extension pour les écrans **niveau 3** de [DoliNova](https://github.com/Aplose/DoliNova) (Web Components).

Licence : **GPL-3.0-or-later**.

## Contrat

Le shell DoliNova injecte `window.DoliNova` avant de charger le script du Web Component :

| API | Rôle |
|---|---|
| `session` | Mode, utilisateur, entity, langue, droits |
| `data.call / list / read` | Gateway (outbox-aware côté host) |
| `ui.notify / navigate / confirm` | Shell UI |
| `theme.current / onChange` | Thème Nova / Nuit / Contraste |
| `i18n.language / t` | Traductions |

## Usage

```ts
import { getDoliNovaSdk } from '@aplose/dolinova-sdk';

const sdk = getDoliNovaSdk();
const list = await sdk.data.list('societe', { limit: 20 });
sdk.ui.notify('OK', 'success');
```

Voir aussi `docs/guide-developpeur/02-manifeste-et-sdk.md`.
