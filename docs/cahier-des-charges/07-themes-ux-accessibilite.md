# 7. Thèmes, responsive et accessibilité

## 7.1 Thèmes

| ID | Exigence |
|---|---|
| UX-01 | Les thèmes DOIVENT reposer sur des **design tokens** (propriétés CSS personnalisées) : couleurs primaire/secondaire/surfaces/états, typographie, rayons, ombres, espacements, densité. |
| UX-02 | Thèmes fournis : **Nova** (par défaut, clair), **Nova Nuit** (sombre), **Contraste élevé** (accessibilité), **Classique** (couleurs proches d'Eldy pour faciliter la transition), **Aplose**, **Ma Gestion Cloud**. |
| UX-03 | Mode clair/sombre automatique selon le système, forçable par l'utilisateur. |
| UX-04 | Un éditeur de thème DOIT permettre de créer un thème à partir d'une couleur de marque (génération de palette Material 3), du logo de la société (repris des paramètres Dolibarr) et d'une police. Export/import JSON. |
| UX-05 | Thème par défaut définissable par entité ; choix personnel par utilisateur si l'administrateur l'autorise. |
| UX-06 | **Marque blanche** : nom de l'app, icônes PWA, écran de démarrage et couleurs du manifeste personnalisables (utile pour les partenaires et les offres métier). |
| UX-07 | Densité d'affichage : confortable / compacte (listes denses pour la saisie intensive au bureau). |

## 7.2 Responsive et ergonomie

| ID | Exigence |
|---|---|
| UX-10 | Points de rupture : mobile (< 600 px), tablette (600–1024 px), bureau (> 1024 px), grand écran (> 1600 px, affichage liste + fiche côte à côte). |
| UX-11 | Mobile : listes en cartes, actions principales en bas d'écran (zone du pouce), gestes (balayer pour appeler/archiver), formulaires en une colonne avec clavier adapté au type de champ (`inputmode`). |
| UX-12 | Bureau : raccourcis clavier (`Ctrl+K` recherche, `N` nouveau, `E` éditer, `Ctrl+S` enregistrer, `?` aide des raccourcis), navigation complète au clavier dans les grilles de lignes. |
| UX-13 | Retour immédiat : interface optimiste (l'objet apparaît tout de suite, la synchro suit), notifications discrètes avec « Annuler » quand l'action le permet. |
| UX-14 | Performance : premier affichage < 3 s en 4G sur un téléphone milieu de gamme ; ouverture d'une fiche en cache < 300 ms ; liste de 50 lignes en ligne < 800 ms. |

## 7.3 Accessibilité

| ID | Exigence |
|---|---|
| UX-20 | Conformité visée **WCAG 2.2 niveau AA** / RGAA 4. |
| UX-21 | Contrastes vérifiés automatiquement pour chaque thème (refus d'enregistrer un thème non conforme, sauf forçage explicite). |
| UX-22 | Lecteurs d'écran : rôles ARIA, annonces des changements d'état de synchro, focus géré dans les dialogues. |
| UX-23 | Respect de `prefers-reduced-motion` et du zoom texte à 200 %. |
