# Contrat gateway (rappel)

Le client (app DoliNova ou Web Component via le SDK) parle uniquement au gateway same-origin du module (`session` AJAX ou `X-DoliNova-Token` en mode appareil).

Référence normative : [specifications/01-contrat-gateway.md](../specifications/01-contrat-gateway.md).

Points utiles pour les extensions :

- Actions en lecture : `meta.catalog`, `meta.schema`, `object.list`, `object.read`, `file.list`, …
- Actions en écriture : `opId` UUID + `token` CSRF (session) obligatoires ; rejouables hors ligne.
- `meta.catalog` expose aussi `extensions` (manifestes niveau 1/3) et `webComponents`.
