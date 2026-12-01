# 2. Périmètre fonctionnel

## 2.1 Coquille applicative (shell)

| ID | Exigence |
|---|---|
| FON-01 | L'application DOIT offrir une coquille unique : barre supérieure (recherche globale, création rapide, notifications, état de synchro, profil), menu latéral repliable généré à partir des menus Dolibarr déclarés par les modules actifs et des droits de l'utilisateur. |
| FON-02 | Sur mobile, le menu DOIT basculer en barre de navigation basse (4–5 raccourcis paramétrables) + tiroir. |
| FON-03 | Un **tableau de bord** personnalisable (widgets) DOIT reprendre les boîtes Dolibarr (`boxes`) existantes et proposer des widgets natifs (CA du mois, factures impayées, agenda du jour, tickets ouverts…). |
| FON-04 | Une **recherche globale** (raccourci `Ctrl+K`) DOIT interroger tous les objets recherchables (tiers, contacts, produits, documents commerciaux, projets…), en ligne via Dolibarr et hors ligne dans la réplique locale. |
| FON-05 | Un bouton **« + » de création rapide** DOIT être accessible partout. |

## 2.2 Écrans génériques par objet

Pour tout objet Dolibarr exposé (standard ou custom) :

| ID | Exigence |
|---|---|
| FON-10 | **Liste** : pagination serveur, tri, filtres par champ, recherche plein texte, filtres enregistrés (vues), sélection multiple + actions de masse (celles proposées par Dolibarr pour cet objet), export. |
| FON-11 | **Vues alternatives** selon l'objet : cartes (mobile), kanban (statuts : opportunités, tickets, tâches), calendrier (agenda, interventions), carte géographique (tiers géolocalisés). |
| FON-12 | **Fiche** : en-tête (réf, statut, montants, actions principales), onglets (dont ceux ajoutés par les modules via `tabs`), lignes de document, pièces jointes (GED), notes, chronologie des événements agenda, objets liés. |
| FON-13 | **Formulaire** création/édition avec validation côté client (règles issues des métadonnées) ET côté serveur (Dolibarr fait foi). |
| FON-14 | **Actions de workflow** de l'objet (valider, envoyer par mail, générer le document, classer payé, cloner, convertir propale → commande → facture…) exposées comme boutons, avec respect strict des droits et des statuts. |
| FON-15 | **Documents** : génération via le modèle Dolibarr choisi, prévisualisation PDF intégrée, téléchargement, envoi par mail avec les modèles d'emails Dolibarr. |

## 2.3 Couverture des modules standard (v1)

Priorité 1 (lot 2) : Tiers, Contacts, Produits/Services, Propositions commerciales, Commandes clients, Factures clients, Paiements, Banque (consultation), Agenda.

Priorité 2 (lot 4) : Projets/Tâches/Temps passés, Tickets, Interventions, Stocks/Entrepôts/Mouvements, Expéditions, Commandes et factures fournisseurs, Notes de frais, Congés, GED, Contrats, Adhérents.

Priorité 3 : Comptabilité (consultation et lettrage simple), Fabrication (MRP/BOM), Recrutement, Événements, Point de vente (TakePOS reste en vue classique en v1), Site web (vue classique).

Tout module non couvert nativement reste accessible via la **vue classique intégrée** (§8.5) : rien n'est perdu.

## 2.4 Administration (dans l'app)

| ID | Exigence |
|---|---|
| FON-30 | Activer/désactiver tout module standard ou custom, avec gestion des dépendances, comme `admin/modules.php`. |
| FON-31 | Ouvrir la configuration de chaque module : écran généré si le module déclare ses constantes, sinon sa page de configuration PHP en vue classique intégrée. |
| FON-32 | Concepteur d'écrans : choix des champs core et extrafields utilisés, affichés, obligatoires, en lecture seule, ordre, regroupement en sections, par contexte (liste / fiche / formulaire / mobile). Voir chapitre 4. |
| FON-33 | Gestion des extrafields (création, modification) depuis l'app, en s'appuyant sur la classe `ExtraFields` de Dolibarr. |
| FON-34 | Gestion des thèmes (chapitre 7), des appareils appairés (chapitre 6) et des profils de synchronisation hors ligne (chapitre 5). |
| FON-35 | Utilisateurs, groupes et droits : consultation et édition des droits via les mécanismes Dolibarr. |

## 2.5 Usages mobiles terrain

- Création d'un tiers / contact / devis / intervention / note de frais / ticket sans réseau.
- Prise de photo rattachée à n'importe quel objet (pont avec DoliPhotos si installé).
- Scan de code-barres / QR (produits, lots/séries, mouvements de stock).
- Signature du client à l'écran (propale, intervention) — via la signature en ligne Dolibarr quand elle existe pour l'objet.
- Appel / SMS / itinéraire en un geste depuis une fiche tiers ou contact.
