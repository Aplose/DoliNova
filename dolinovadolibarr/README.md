# DoliNova — Dolibarr module

This directory **is** the Dolibarr module: its content is deployed as `htdocs/custom/dolinova/`.

Planned layout (Aplose module conventions, same as DoliPhotos):

```
core/modules/modDoliNova.class.php   Module descriptor
class/                               Business classes (device, invite, layout, oplog…) + Angular loader
ajax/                                Session-mode gateway (Dolibarr session + CSRF token)
public/                              Device-mode PWA entry (app.php, manifest.php, sw.php, gateway.php)
compat/                              Dolibarr version compatibility layer (v24, v25…)
descriptors/core/                    Metadata complements for legacy core objects
sql/                                 llx_dolinova_* tables and upgrade scripts
langs/                               Module translations
app/browser/                         Angular build output (generated, not committed)
```

See `docs/cahier-des-charges/03-architecture.md`. *Specification phase — no code yet.*
