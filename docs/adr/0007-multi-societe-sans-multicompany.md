# ADR-0007 — Multi-société sans MultiCompany

| | |
|---|---|
| Statut | Accepté |
| Date | 2026-12-01 |

## Contexte

Le cahier des charges (SEC-04) prévoit le changement de société lorsque MultiCompany est présent. DoliNova propose aussi la création / gestion de filiales **sans** MultiCompany, pour les micro-structures multi-SIRET.

## Décision

1. **Registre** : table `llx_dolinova_entity` (jamais `llx_entity`, réservée à MultiCompany).
2. **Quand MultiCompany est actif** : lecture/écriture uniquement via `$mc` ; pas de DDL/DML sur notre registre.
3. **Isolation stricte** : filtrages gateway en `entity = $conf->entity` (pas d’élargissement `getEntity()` / partage MultiCompany) ; FK (`fk_soc`, produits…) vérifiés dans l’entité courante ; documents sous `DOL_DATA_ROOT/<entity>/…` quand `entity > 1` ; Dexie `dolinova-u<user>e<entity>`.
4. **Changement de société** : interdit si outbox `pending|sending|error` ; après switch réussi → `location.reload()` ; enveloppe gateway avec `entity` **obligatoire en écriture** + code `ENTITY_MISMATCH` ; switch MultiCompany refuse si `$mc->switchEntity` échoue (inactive / pas de droit).
5. **Droits** : copie initiale (créateur + utilisateurs globaux `entity=0`) une seule fois (`DOLINOVA_ENTITY_INITIALIZED`) ; jamais re-copie à chaque switch.
6. **Initialisation filiale** : `activateModule()` des modules de la source + whitelist de constantes (identité, numérotation, PDF).
7. **Mode appareil** : une société par appareil (invitation) ; invitation limitée aux users de l’entité courante (ou `entity=0`).

## Conséquences

- Cohabitation propre avec MultiCompany commercial (switch délégué à `$mc`, données Nova toujours isolées à l’entité session).
- Pas de partage automatique des tiers/produits entre filiales dans DoliNova (même si MultiCompany a configuré des shares — hors périmètre Nova runtime).
- **Préservation MC → Nova** : l’écran Paramétrage « Import entités » copie `llx_entity` → `llx_dolinova_entity` (label, description, url, visible, rang, options JSON dont `sharings` / `*_referent`, fk_user_creat) et archive `llx_entity_element_sharing` / `llx_entity_thirdparty` dans des tables `llx_dolinova_*` pour une future activation native du partage.
- Le module MultiCompany reste le choix pour templates, partage sélectif runtime, transverse et dry-run admin tant que Nova n’applique pas encore ces cartes.
