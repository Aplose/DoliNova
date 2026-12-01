# Registre des logiques reprises des pages Dolibarr

Exigence ARC-04 du cahier des charges. Ce registre liste, pour chaque action DoliNova, la logique métier que Dolibarr place **dans une page** (`card.php`, `list.php`, `actions_*.inc.php`) et non dans une classe, et la façon dont DoliNova la reproduit. Il est relu à chaque montée de version de Dolibarr (la CI compare les fichiers de référence, cf. §3).

Stratégies possibles, par ordre de préférence :

1. **Méthodes de classe** : la page ne fait qu'enchaîner des méthodes publiques de la classe → le handler DoliNova enchaîne les mêmes méthodes, dans le même ordre.
2. **Inclusion d'un fichier d'actions commun** (`core/actions_addupdatedelete.inc.php`, `core/actions_builddoc.inc.php`, `core/actions_sendmails.inc.php`) avec les variables attendues préparées par le handler.
3. **Proxy de page** : appel interne de l'action de la page (dernier recours, documenté au cas par cas).

## 1. Tiers — `societe` (lot 0)

Référence : `htdocs/societe/card.php`, Dolibarr **24.0.4**, bloc `if ($action == 'add' || $action == 'update')`.

| # | Logique dans `card.php` | Condition | Reproduction DoliNova (stratégie 1) |
|---|---|---|---|
| S1 | Nom obligatoire (`ErrorFieldRequired` ThirdPartyName) | toujours | Contrôle dans le handler avant `create`/`update` → `VALIDATION_FAILED` sur `nom` |
| S2 | `customer`, `prospect`, `supplier` ne doivent pas valoir -1 (« non choisi ») | si fournis | Contrôle → `VALIDATION_FAILED` sur le champ concerné ; dans DoliNova `client` (0–3) et `fournisseur` (0/1) sont des listes obligatoires |
| S3 | Statut « pas d'email de masse » obligatoire si `MAILING_CONTACT_DEFAULT_BULK_STATUS == 2` et email renseigné | module `mailing` actif | Champ `no_email` rendu obligatoire dans le schéma `create` dans ce cas ; après `create`, appel de `$object->setNoEmail($object->no_email)` |
| S4 | Réseaux sociaux lus champ par champ | module `socialnetworks` actif | Valeur `socialnetworks` (objet clé → valeur) affectée telle quelle |
| S5 | Contrôles de format email et URL (`ErrorBadEMail`, `ErrorBadUrl`) | si renseignés | Mêmes contrôles (`isValidEmail()`, `isValidUrl()`) : email invalide = `VALIDATION_FAILED` ; URL invalide = simple **avertissement** (`warnings`), comme dans `card.php` qui n'incrémente pas `$error` pour l'URL |
| S6 | Code client/fournisseur automatique | module de numérotation | `code_client = -1` ou `'auto'` → génération native dans `Societe::create()` |
| S7 | Création d'un contact pour un particulier (`create_individual`) | `particulier = 1` | Après `create` réussi : `$object->create_individual($user, $no_email, $contcats)` |
| S8 | Commerciaux rattachés (`setSalesRep`) | champ `commercial` fourni | `$object->setSalesRep($salesreps, true)` après `create` ; `setSalesRep($salesreps)` après `update` |
| S9 | Catégories client et fournisseur (`setCategories`) | module `categorie` actif | `$object->setCategories($custcats, 'customer')` puis `'supplier'` |
| S10 | Logo (upload, vignettes, indexation GED) | fichier envoyé | **Hors lot 0** (action `file.upload` du lot 2) |
| S11 | Mise à jour : `update($socid, $user, 1, codeclient_modifiable(), codefournisseur_modifiable(), 'update', SOCIETE_NO_SYNC_LINKED_MEMBER)` après `fetch` + `oldcopy` | `update` | Même appel, mêmes paramètres, `oldcopy` renseigné pour les triggers |
| S12 | Extrafields | toujours | `$object->array_options` alimenté depuis `values.options_*` puis contrôle `$extrafields->setOptionalsFromPost`-équivalent ; `insertExtraFields()` après update |

Toutes les étapes S3, S7, S8, S9 s'exécutent dans la **même transaction** que le `create`/`update` (rollback global en cas d'échec), contrairement à `card.php` qui les enchaîne sans transaction englobante : écart volontaire, nécessaire à l'idempotence des opérations hors ligne.

## 2. Modèle d'entrée pour les objets suivants

```
## N. <Objet> — `<element>` (lot X)
Référence : <fichier>, Dolibarr <version>, bloc <action>.
| # | Logique | Condition | Reproduction (stratégie 1/2/3) |
```

## 3. Surveillance des montées de version

La CI conserve l'empreinte (hash) des blocs référencés ci-dessus pour la version de référence. Quand la CI tourne sur une nouvelle version ou sur `develop`, un bloc modifié ouvre automatiquement une issue « registre-proxys : `societe/card.php` a changé » pour revue manuelle.
