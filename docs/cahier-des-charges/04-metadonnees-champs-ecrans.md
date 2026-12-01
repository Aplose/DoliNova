# 4. Moteur de métadonnées, champs et écrans

## 4.1 Sources de métadonnées

L'écran d'un objet est calculé par superposition de couches, de la plus générale à la plus spécifique :

1. **Schéma Dolibarr** : tableau `$fields` de la classe (type, libellé, `visible`, `enabled`, `notnull`, `position`, `default`, `arrayofkeyval`, liens `integer:Societe:...`, `css`, `help`…). Toutes les classes générées par ModuleBuilder le fournissent ; les classes historiques du cœur le fournissent partiellement.
2. **Descripteurs DoliNova du cœur** : pour les objets historiques dont `$fields` est incomplet (Societe, Facture, Propal, Commande, Product…), DoliNova embarque un descripteur complémentaire (`dolinovadolibarr/descriptors/core/*.php`) versionné par version Dolibarr.
3. **Extrafields** : lus via `ExtraFields::fetch_name_optionals_label()` ; leurs attributs (type, obligatoire, visibilité liste/fiche, condition d'affichage, position) sont respectés.
4. **Manifeste optionnel d'un module** (chapitre 8) : sections, onglets, vues kanban, actions, icônes.
5. **Layout entité** défini par l'administrateur.
6. **Layout groupe** (ex. « Commerciaux terrain »).
7. **Préférences utilisateur** (colonnes de liste, ordre, densité) — uniquement sur ce qui ne relève pas de la conformité.

Le résultat est un **schéma d'écran JSON** mis en cache côté client (clé : objet + contexte + hash des couches).

## 4.2 Attributs paramétrables par champ et par contexte

Contextes : `list`, `card` (consultation), `create`, `edit`, `mobile-card`, `mobile-list`, `print-summary`.

| Attribut | Valeurs | Règle |
|---|---|---|
| `used` | oui/non | Un champ non utilisé n'est ni affiché ni envoyé, sauf s'il est obligatoire côté Dolibarr (impossible de le désactiver). |
| `visible` | oui/non/conditionnel | Condition exprimée sur les autres champs (`type == 'company'`), évaluée côté client et revalidée côté serveur. |
| `required` | hériter / obligatoire | On peut **durcir** une règle (rendre obligatoire), jamais l'assouplir. L'obligation ajoutée est vérifiée par le gateway avant l'appel Dolibarr. |
| `readonly` | oui/non/selon statut | Ex. lecture seule après validation. |
| `default` | valeur / expression | Valeur fixe, `@user.id`, `@today`, `@entity.currency`… |
| `position`, `section`, `tab` | | Ordonnancement et regroupement. |
| `label`, `help` | texte multilingue | Surcharge facultative du libellé et de l'aide. |
| `width` | 1–12 colonnes | Grille responsive. |
| `widget` | auto / select / radio / autocomplete / textarea / riche / signature / photo / code-barres / carte… | Rendu. |

| ID | Exigence |
|---|---|
| MET-01 | Le concepteur d'écrans DOIT être visuel (glisser-déposer, aperçu desktop/mobile en direct). |
| MET-02 | Les layouts DOIVENT être exportables/importables (JSON) pour être déployés d'une instance à l'autre (utile pour MGC et les offres métier). |
| MET-03 | Un layout DOIT être versionné (historique, retour arrière). |
| MET-04 | Un champ ajouté par une mise à jour de Dolibarr ou d'un module DOIT apparaître automatiquement selon ses attributs par défaut, avec un indicateur « nouveau champ » dans le concepteur. |
| MET-05 | Un champ disparu DOIT être ignoré sans erreur (le layout conserve sa trace, marquée orpheline). |

## 4.3 Types de champs pris en charge

Tous les types Dolibarr : `varchar`, `text`, `html`, `int`, `double`, `price`, `real`, `boolean`, `date`, `datetime`, `duration`, `select`, `sellist`, `checkbox`, `chkbxlst`, `radio`, `link` (objet lié), `password`, `phone`, `mail`, `url`, `ip`, `icon`, `geopoint`/`point`/`multipts`, `stars`, `color`… Un type inconnu est rendu en lecture seule en texte, avec une alerte dans les journaux de l'administrateur.

## 4.4 Écrans spécifiques

Le moteur générique couvre listes et fiches simples. Les objets à lignes (propales, commandes, factures, expéditions…) et les écrans riches (agenda, kanban projets, POS) disposent d'**écrans natifs** qui réutilisent les mêmes métadonnées pour leurs champs d'en-tête et de lignes. Une extension PEUT fournir son propre écran (chapitre 8).
