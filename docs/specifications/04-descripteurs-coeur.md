# Descripteurs complémentaires des objets du cœur

Exigence §4.1 (couche 2) et UPD-03. Un descripteur complète ou corrige, pour un objet du cœur Dolibarr, ce que `$fields` ne dit pas assez bien pour générer un écran. Il ne **remplace** jamais `$fields` : il le surcharge clé par clé.

Constat Dolibarr 24.0.4 pour `Societe` : `$fields` déclare 85 colonnes, mais la plupart avec `visible = -1` (champ technique pour les listes), sans `notnull` sur `nom`, et `client` en `tinyint(4)` sans liste de valeurs. Sans descripteur, le formulaire généré serait inutilisable.

## 1. Emplacement et versionnement

```
dolinovadolibarr/descriptors/core/<element>.php          version par défaut (Dolibarr 24)
dolinovadolibarr/descriptors/core/v25/<element>.php      surcharge éventuelle pour Dolibarr 25 (fusionnée par-dessus)
```

Le chargeur prend le fichier de base puis applique, dans l'ordre, les surcharges des versions ≤ version Dolibarr installée.

## 2. Format

Fichier PHP qui **retourne un tableau** (pas de code exécutable autre que des constantes et `isModEnabled()`/`getDolGlobalString()` pour les conditions) :

```php
<?php
return array(
    'element'   => 'societe',
    'class'     => 'Societe',
    'classfile' => 'societe/class/societe.class.php',
    'module'    => 'societe',                          // isModEnabled('societe')
    'label'     => 'ThirdParty',
    'labelPlural' => 'ThirdParties',
    'icon'      => 'business',                         // Material Symbols
    'refField'  => 'nom',
    'titleFields' => array('nom', 'name_alias'),
    'searchFields' => array('nom', 'name_alias', 'code_client', 'code_fournisseur', 'email', 'phone', 'town', 'siren', 'siret'),
    'rights' => array(
        'read'   => array('societe', 'lire'),
        'create' => array('societe', 'creer'),
        'update' => array('societe', 'creer'),
        'delete' => array('societe', 'supprimer'),
        'seeAll' => array('societe', 'client', 'voir'),  // sinon restriction aux tiers dont l'utilisateur est commercial
    ),
    'triggers' => array('create' => 'COMPANY_CREATE', 'update' => 'COMPANY_MODIFY', 'delete' => 'COMPANY_DELETE'),
    'hookContexts' => array('thirdpartycard', 'globalcard'),
    'sections' => array(
        array('key' => 'main',     'label' => 'General',  'position' => 10),
        array('key' => 'address',  'label' => 'Address',  'position' => 20),
        array('key' => 'contact',  'label' => 'Contact',  'position' => 30),
        array('key' => 'legal',    'label' => 'ProfIds',  'position' => 40),
        array('key' => 'commercial','label' => 'CommercialArea', 'position' => 50),
    ),
    'fields' => array(
        // clé = clé de $fields ; seuls les attributs à surcharger sont donnés
        'nom'         => array('required' => 1, 'visible' => 1, 'section' => 'main', 'widget' => 'text', 'contexts' => 'list,card,create,edit'),
        'name_alias'  => array('visible' => 1, 'section' => 'main', 'contexts' => 'card,create,edit'),
        'client'      => array('required' => 1, 'visible' => 1, 'section' => 'main', 'widget' => 'select',
                               'options' => array(0 => 'NorProspectNorCustomer', 1 => 'Customer', 2 => 'Prospect', 3 => 'ProspectCustomer'),
                               'default' => 1, 'contexts' => 'list,card,create,edit'),
        'fournisseur' => array('visible' => 1, 'section' => 'main', 'widget' => 'checkbox',
                               'enabled' => "isModEnabled('fournisseur') || isModEnabled('supplier_order') || isModEnabled('supplier_invoice')",
                               'default' => 0, 'contexts' => 'card,create,edit'),
        'code_client' => array('visible' => 1, 'section' => 'main', 'widget' => 'code', 'default' => 'auto',
                               'readonly' => 'onupdate:codeclient_modifiable', 'contexts' => 'list,card,create,edit'),
        'address'     => array('visible' => 1, 'section' => 'address', 'widget' => 'textarea', 'contexts' => 'card,create,edit'),
        'zip'         => array('visible' => 1, 'section' => 'address', 'width' => 4, 'contexts' => 'card,create,edit'),
        'town'        => array('visible' => 1, 'section' => 'address', 'width' => 8, 'contexts' => 'list,card,create,edit'),
        'fk_pays'     => array('visible' => 1, 'section' => 'address', 'widget' => 'autocomplete', 'default' => '@entity.country', 'contexts' => 'card,create,edit'),
        'phone'       => array('visible' => 1, 'section' => 'contact', 'widget' => 'phone', 'contexts' => 'list,card,create,edit'),
        'phone_mobile'=> array('visible' => 1, 'section' => 'contact', 'widget' => 'phone', 'contexts' => 'card,create,edit'),
        'email'       => array('visible' => 1, 'section' => 'contact', 'widget' => 'email', 'contexts' => 'list,card,create,edit'),
        'url'         => array('visible' => 1, 'section' => 'contact', 'widget' => 'url', 'contexts' => 'card,create,edit'),
        'siren'       => array('visible' => 1, 'section' => 'legal', 'label' => 'ProfId1', 'contexts' => 'card,create,edit'),
        'siret'       => array('visible' => 1, 'section' => 'legal', 'label' => 'ProfId2', 'contexts' => 'card,create,edit'),
        'tva_intra'   => array('visible' => 1, 'section' => 'legal', 'contexts' => 'card,create,edit'),
        'status'      => array('visible' => 1, 'section' => 'main', 'widget' => 'status',
                               'options' => array(0 => 'ActivityCeased', 1 => 'InActivity'), 'default' => 1, 'contexts' => 'list,card,edit'),
        'note_public' => array('visible' => 1, 'section' => 'main', 'widget' => 'html', 'contexts' => 'card,edit'),
        'note_private'=> array('visible' => 1, 'section' => 'main', 'widget' => 'html', 'contexts' => 'card,edit'),
        // Champs non stockés dans $fields mais acceptés par card.php (cf. registre-proxys S7-S9)
        '@commercial' => array('virtual' => 1, 'type' => 'link:User', 'multiple' => 1, 'label' => 'SalesRepresentatives', 'section' => 'commercial', 'contexts' => 'card,create,edit'),
        '@categories_customer' => array('virtual' => 1, 'type' => 'link:Categorie:customer', 'multiple' => 1, 'enabled' => "isModEnabled('categorie')", 'section' => 'commercial', 'contexts' => 'card,create,edit'),
    ),
    'labels' => array(  // libellés selon le pays de l'entité (identifiants professionnels)
        'ProfId1' => '@profid1', 'ProfId2' => '@profid2',
    ),
    'listDefaults' => array('columns' => array('nom', 'code_client', 'town', 'phone', 'client', 'status'), 'sort' => array('nom', 'asc')),
    'offline' => array('allowed' => true, 'defaultScope' => 'mine_active'),
);
```

## 3. Règles d'attributs

| Attribut | Valeurs | Remarque |
|---|---|---|
| `required` | 0/1 | Ne peut que durcir `$fields`. |
| `visible` | 0/1 | Remplace la sémantique `-1/1/2/3/4/5` de `$fields` par un booléen + `contexts`. |
| `contexts` | liste séparée par virgules | `list`, `card`, `create`, `edit`, `mobile-list`, `mobile-card`. |
| `readonly` | 0/1/`onupdate`/`onupdate:<méthode>` | `onupdate:codeclient_modifiable` = lecture seule en modification si la méthode de l'objet renvoie 0. |
| `enabled` | expression PHP limitée | Seules les fonctions `isModEnabled`, `getDolGlobalString`, `getDolGlobalInt` sont autorisées (évaluées via `dol_eval` en mode restreint). |
| `default` | valeur ou jeton | `@user.id`, `@today`, `@entity.country`, `@entity.currency`, `auto`. |
| `virtual` | 1 | Champ qui n'est pas une colonne ; traité explicitement par le handler (registre des proxys). Clé préfixée `@`. |
| `widget` | voir chapitre 4 §4.2 | |

## 4. Objets du lot 0

Seul `societe` est livré au lot 0. Les descripteurs suivants (contact, produit, propal, commande, facture…) sont écrits au fil des lots, chacun accompagné de son entrée dans le registre des proxys.
