# 1. Contexte et objectifs

## 1.1 Contexte

Dolibarr est un ERP/CRM libre complet, mais son interface PHP historique (pages `card.php` / `list.php`, rechargement complet à chaque action) est perçue comme datée, peu adaptée au mobile et inutilisable sans connexion.

Aplose édite déjà des modules Dolibarr à interface Angular (dont DoliPhotos : PWA, hors ligne, appairage du téléphone). Une première tentative, **NewDoli** (dépôt `Aplose/NewDoli`, Angular 20 + Dexie), passait par l'API REST de Dolibarr ; ce choix est abandonné (voir [ADR-0001](../adr/0001-pas-d-api-rest.md)) au profit d'une passerelle AJAX same-origin. NewDoli est archivé et aucun code n'en est repris.

## 1.2 Vision

> Ouvrir Dolibarr et ne plus voir Dolibarr : une application unique, rapide, belle, sur ordinateur comme sur téléphone, qui fonctionne même sans réseau — tout en gardant 100 % de la logique métier, des droits et de l'écosystème de modules Dolibarr.

## 1.3 Objectifs

| ID | Objectif | Indicateur de réussite |
|---|---|---|
| OBJ-01 | Encapsuler toutes les fonctionnalités Dolibarr dans l'application Angular | 100 % des modules standard accessibles, nativement ou via la vue classique intégrée (§8.5) |
| OBJ-02 | Masquer l'interface PHP historique | Un utilisateur standard ne voit jamais une page classique en usage courant |
| OBJ-03 | Utilisable hors ligne sur téléphone | Création/modification des objets courants sans réseau, synchronisées sans doublon |
| OBJ-04 | Paramétrable sans code | Activation des modules, choix des champs (core + extrafields), affichage, obligatoire, ordre — depuis l'app |
| OBJ-05 | Intégrer les modules Aplose sans les modifier | Un module ModuleBuilder installé apparaît automatiquement avec liste + fiche |
| OBJ-06 | Survivre aux mises à jour | Montée Dolibarr N → N+1 sans régression bloquante, testée en CI avant la sortie officielle |
| OBJ-07 | International | Toutes les langues de Dolibarr, multidevise, multi-entité |

## 1.4 Cibles

- **Utilisateurs finaux** des TPE/PME (personas Aplose : micro-entrepreneuse, artisan BTP, organisme de formation…) qui utilisent Dolibarr au bureau et sur le terrain.
- **Administrateurs** de l'instance (paramétrage modules, champs, thèmes, appareils).
- **Intégrateurs et éditeurs de modules** (Aplose, partenaires, communauté) qui veulent offrir une interface moderne à leurs modules.
- **Hébergeurs** : toute instance Dolibarr 24+ (auto-hébergée ou hébergée) ; Ma Gestion Cloud dans un second temps (pas de déploiement MGC au démarrage).

## 1.5 Hors périmètre (v1)

- Réécrire la logique métier de Dolibarr (calculs, numérotation, comptabilité) : on l'appelle, on ne la duplique pas.
- Remplacer les générateurs de documents PDF/ODT : DoliNova déclenche la génération Dolibarr et affiche le résultat.
- Applications natives iOS/Android (la PWA suffit ; un empaquetage Capacitor reste possible plus tard).
- Utiliser l'API REST Dolibarr, même partiellement.
