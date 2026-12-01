# 8. Gestion des modules et intégration des modules Aplose

## 8.1 Découverte automatique

À chaque changement de configuration (activation de module, ajout d'extrafield, mise à jour), le gateway reconstruit un **catalogue** :

- descripteurs de modules (`core/modules/mod*.class.php`, standard et `/custom`) : nom, famille, version, dépendances, **menus** (`$this->menu`), **droits** (`$this->rights`), **onglets** (`$this->tabs`), boîtes (`$this->boxes`), constantes, page de configuration (`$this->config_page_url`) ;
- classes objets exposant `$fields` (ModuleBuilder) : liste, fiche et formulaire génériques immédiatement disponibles ;
- extrafields de chaque élément.

Le catalogue est versionné (hash) ; le client le recharge quand le hash change.

## 8.2 Niveaux d'intégration d'un module

| Niveau | Ce que fait l'éditeur du module | Résultat dans DoliNova |
|---|---|---|
| **0 — Automatique** | Rien. Module ModuleBuilder standard. | Menus, droits, liste/fiche/formulaire génériques, extrafields, documents, GED, agenda. |
| **1 — Manifeste** | Ajoute un fichier `dolinova.manifest.json` (ou `class/dolinova/Manifest.php`) dans son module. Aucun code existant modifié. | Sections et onglets, icônes, vue kanban/calendrier, champs de recherche, actions de workflow mappées, profil hors ligne par défaut, lien d'aide. |
| **2 — Actions gateway** | Déclare des classes d'actions supplémentaires (interface PHP `DoliNovaActionInterface`). | Nouvelles actions métier appelables par l'app et rejouables hors ligne. |
| **3 — Écrans natifs** | Fournit un **Web Component** (Angular Elements ou autre framework) compilé dans son module (`/custom/monmodule/dolinova/`). | Écran sur mesure chargé dynamiquement dans le shell, avec accès au SDK (session, données, outbox, thème, i18n). |

| ID | Exigence |
|---|---|
| MOD-01 | Un module Aplose existant (DoliPhotos, DoliScribe, DoliCarbon, TrainingManagement, DoliFarm, DoliQMS, CadKwote…) DOIT être utilisable au niveau 0 sans aucune modification. |
| MOD-02 | Les niveaux 1 à 3 sont **purement additifs** : le module continue de fonctionner à l'identique dans l'interface classique et sur un Dolibarr sans DoliNova. |
| MOD-03 | Le choix des Web Components (et non d'une fédération de modules Angular) découple les versions : une extension compilée avec Angular N continue de fonctionner quand DoliNova passe à Angular N+1. |
| MOD-04 | Un **SDK d'extension** (`@aplose/dolinova-sdk`, npm, GPL-3.0-or-later) DOIT exposer un contrat stable et versionné : `session`, `data` (lecture/écriture via l'outbox), `ui` (notifications, dialogues, navigation), `theme`, `i18n`. |
| MOD-05 | Un manifeste ou une extension incompatible avec la version installée DOIT être désactivé proprement (repli au niveau 0) avec un message dans l'administration, jamais casser l'app. |

Exemple de manifeste (niveau 1) :

```json
{
  "$schema": "https://raw.githubusercontent.com/Aplose/DoliNova/main/schemas/manifest-v1.json",
  "module": "doliphotos",
  "minDoliNova": "1.0",
  "objects": {
    "photo": {
      "icon": "photo_camera",
      "views": ["grid", "list"],
      "offline": { "defaultProfile": "my-recent", "files": true },
      "help": { "fr": "https://www.aplose.fr/doc/doliphotos" }
    }
  },
  "attachTo": ["societe", "projet", "fichinter"]
}
```

## 8.3 Activation et paramétrage des modules

| ID | Exigence |
|---|---|
| MOD-10 | L'écran Modules DOIT lister tous les modules (standard et custom) par famille, avec recherche, état, version, éditeur, dépendances. |
| MOD-11 | L'activation/désactivation DOIT utiliser les fonctions Dolibarr (`activateModule()` / `unActivateModule()` de `core/lib/admin.lib.php`) pour que l'installation SQL, les constantes, les droits et les menus soient gérés comme dans l'interface classique. |
| MOD-12 | Constantes de configuration : un écran est généré quand le module les décrit (manifeste ou tableau standard de ModuleBuilder `$arrayofparameters`) ; sinon ouverture de la page de configuration PHP en vue classique intégrée. |

## 8.4 Masquage de l'interface classique

| ID | Exigence |
|---|---|
| MOD-20 | Une fois le module activé et l'option « Interface DoliNova par défaut » cochée, la connexion et la page d'accueil DOIVENT mener à l'app. |
| MOD-21 | (Décidé le 01/12/2026.) Les pages classiques qui ont un équivalent DoliNova DOIVENT rediriger vers celui-ci (table de correspondance `URL classique → route DoliNova`, ex. `/societe/card.php?socid=12 → /app/societe/12`), afin que les liens des emails, notifications et PDF continuent de fonctionner. Mécanisme à valider au lot 0 (hook de page ou script injecté via `module_parts['js']`). |
| MOD-22 | Droit spécifique « Accéder à l'interface classique » : les utilisateurs sans ce droit ne voient jamais l'interface classique hors vue intégrée ; les administrateurs gardent un interrupteur « Mode classique ». |
| MOD-23 | Désactiver le module DoliNova DOIT rendre immédiatement l'interface classique intacte (aucune modification de fichiers du cœur). |

## 8.5 Vue classique intégrée (filet de sécurité)

Pour tout écran non couvert (page de configuration spécifique, module tiers sans `$fields`, TakePOS, site web…), DoliNova affiche la page Dolibarr dans un cadre intégré au shell, avec les paramètres Dolibarr existants `dol_hide_topmenu=1&dol_hide_leftmenu=1&dol_optimize_smallscreen=1` et une feuille de style d'harmonisation aux couleurs du thème.

| ID | Exigence |
|---|---|
| MOD-30 | La vue intégrée DOIT synchroniser le titre, le fil d'Ariane et la navigation retour du shell. |
| MOD-31 | Un indicateur « écran classique » et un compteur d'usage par page (local à l'instance) DOIVENT aider à prioriser les écrans à moderniser. |
| MOD-32 | La vue intégrée n'est disponible qu'en ligne ; hors ligne, un message clair l'indique. |
