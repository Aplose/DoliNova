# Guide administrateur DoliNova

Installation, paramétrage, multi-société, appareils, masquage de l’UI classique.  
English: [en/README.md](en/README.md)

## Prérequis

- Dolibarr **24.0.x** (ou 25 lorsque validé)
- PHP de la plage supportée par Dolibarr
- Droits d’administration Dolibarr (super-admin `entity = 0` pour multi-filiales natives)

## Installation

1. Déployer le contenu du zip dans `htdocs/custom/dolinova/` (ou `htdocs/dolinova/` selon packaging Dolistore).
2. Activer le module **DoliNova** (Accueil → Configuration → Modules).
3. Accorder le droit `dolinova → use` aux utilisateurs concernés.
4. Construire l’app si besoin : dans `dolinovaangular/`, `npm ci && npm run build` (sortie dans `dolinovadolibarr/app/browser/`).

## Paramétrage général (dans l’app)

Menu **Paramétrage → Général** :

| Option | Effet |
|---|---|
| Interface DoliNova par défaut | Accueil Dolibarr → DoliNova (MOD-20) |
| Rediriger les pages classiques | Listes/fiches mappées → routes Nova ; le reste → vue classique intégrée (MOD-21/22) |
| Titre / couleur / thème | Marque blanche minimale (UX-06) |
| Invitations / inactivité appareils | Politique d’appairage |

## Masquage de l’interface classique (OBJ-02)

1. Activer **Rediriger les pages classiques**.
2. Ne **pas** donner le droit `dolinova → legacy` aux utilisateurs standard.
3. Les admins gardent « Interface classique » dans le menu (cadre in-shell).
4. Compteurs d’usage : Paramétrage → Général (MOD-31).

## Modules, extrafields, écrans

- **Modules** : activation / config générée ou ouverture classique intégrée.
- **Extrafields** : CRUD sur les éléments du catalogue.
- **Écrans** : champs visibles / obligatoires / ordre par contexte (liste, fiche…).

## Utilisateurs, groupes, droits

Paramétrage → Utilisateurs / Groupes (ou routes `#/users`, `#/groups`).  
Les droits DoliNova et métier restent ceux de Dolibarr.

## Multi-société

- **Sans MultiCompany** : registre `llx_dolinova_entity`, création de filiales par super-admin, isolation stricte `entity = session`.
- **Migration depuis MultiCompany** : Paramétrage → Import entités copie `llx_entity` (métadonnées + `options`) et archive les partages (`element_sharing`, `entity_thirdparty`) dans des tables `llx_dolinova_*` pour une activation future ; le runtime reste isolé tant que MC est actif.
- **Avec MultiCompany** : bascule via `$mc` ; DoliNova ne crée pas d’entités dans `llx_entity`.
- Changement de société interdit si outbox non vide ; rechargement de l’app après switch.

## Appareils

1. Paramétrage → Appareils → créer une invitation (code affiché une fois).
2. Révoquer / effacer à distance depuis cet écran uniquement (pas depuis le téléphone).

## Vérification du module

Paramétrage → Vérification : tables, build Angular, **Recharger le module** (disable/enable sécurisé).

## Désinstallation

Désactiver le module : l’interface classique Dolibarr revient intacte (aucune modification du cœur).
