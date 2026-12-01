# 5. Hors ligne, file d'attente et synchronisation

## 5.1 Principes

- **Réseau optionnel, Dolibarr fait foi** : la réplique locale sert à travailler sans réseau ; à la synchronisation, Dolibarr valide, numérote et peut refuser.
- **Tout passe par l'outbox** : même en ligne, une écriture est d'abord inscrite dans la file locale puis envoyée immédiatement. Un seul chemin de code, donc moins de bugs.
- **Jamais de doublon** : chaque opération porte un UUID ; le serveur garde un journal d'idempotence (`dolinova_oplog`).

## 5.2 Réplique locale

| ID | Exigence |
|---|---|
| OFF-01 | Des **profils de synchronisation** définis par l'administrateur DOIVENT déterminer quels objets sont répliqués et avec quel périmètre (ex. « mes clients actifs », « produits en vente », « factures des 12 derniers mois », « mes tâches ouvertes »), par groupe d'utilisateurs. |
| OFF-02 | Le pull DOIT être différentiel : objets modifiés depuis le dernier jeton de synchro (champ `tms`), plus les suppressions (table `dolinova_tombstone` alimentée par triggers `*_DELETE`), plus une réconciliation périodique par empreinte des identifiants pour rattraper les suppressions hors triggers. |
| OFF-03 | Les droits DOIVENT être appliqués au moment du pull : un utilisateur ne reçoit que ce qu'il pourrait voir en ligne. |
| OFF-04 | Un quota de stockage DOIT être surveillé (`navigator.storage.estimate()`), avec purge des données les plus anciennes hors périmètre et demande de stockage persistant (`navigator.storage.persist()`). |
| OFF-05 | Les fichiers (PDF, photos) sont mis en cache à la demande ou selon le profil (ex. derniers PDF des factures du client ouvert). |

## 5.3 File d'attente (outbox)

Structure d'une opération :

```json
{
  "opId": "uuid-v7",
  "deviceId": "dev_7F3A",
  "seq": 128,
  "createdAt": "2026-12-01T09:42:11Z",
  "action": "object.create",
  "element": "propal",
  "localId": "tmp:dev_7F3A:propal:42",
  "payload": { "socid": "tmp:dev_7F3A:societe:17", "date": "2026-12-01" },
  "dependsOn": ["op-uuid-du-tiers"],
  "baseTms": null,
  "status": "pending | sending | done | conflict | rejected",
  "attempts": 0,
  "lastError": null
}
```

| ID | Exigence |
|---|---|
| OFF-10 | L'ordre des opérations d'un appareil DOIT être respecté ; les dépendances (`dependsOn`) DOIVENT être résolues avant envoi. |
| OFF-11 | Le push se fait par **lots** dans une transaction par opération côté serveur (une opération rejetée n'annule pas les autres, mais bloque celles qui en dépendent). |
| OFF-12 | Reprise automatique avec back-off exponentiel ; Background Sync API quand le navigateur la propose, sinon reprise à l'ouverture de l'app et au retour du réseau. |
| OFF-13 | L'utilisateur DOIT voir en permanence l'état : en ligne / hors ligne, nombre d'opérations en attente, erreurs à traiter (centre de synchronisation). |
| OFF-14 | Une opération rejetée DOIT pouvoir être corrigée puis renvoyée, ou abandonnée (avec annulation locale de ses dépendantes, après confirmation). |
| OFF-15 | Le format de l'outbox est **versionné** : une mise à jour de l'app migre les opérations en attente, jamais elle ne les perd. |

## 5.4 Numérotation temporaire

| ID | Exigence |
|---|---|
| OFF-20 | Un objet créé hors ligne reçoit un identifiant local `tmp:<device>:<element>:<seq>` et une **référence d'affichage temporaire** lisible, ex. `~PR-7F3A-0042`, accompagnée d'un badge « non synchronisé ». |
| OFF-21 | À la synchronisation, le serveur crée l'objet, renvoie l'`id` et la `ref` Dolibarr ; le client remplace partout l'identifiant temporaire (références dans les autres objets, outbox, URLs ouvertes) grâce à la table de correspondance (`dolinova_idmap` côté serveur, miroir côté client). |
| OFF-22 | **Conformité** : les objets dont la numérotation définitive a une valeur légale (factures, avoirs…) restent en **brouillon** tant qu'ils sont hors ligne. Leur validation (attribution du numéro définitif chronologique) n'est possible qu'en ligne. Hors ligne, l'action « Valider » est mise en file et exécutée à la synchro, après confirmation de l'utilisateur si le montant a été recalculé par le serveur. |
| OFF-23 | Les codes générés à la création (code client/fournisseur, ref produit automatique…) suivent la même logique : provisoires localement, définitifs à la synchro. |
| OFF-24 | Les montants affichés hors ligne sont calculés localement avec un périmètre **complet** (décidé le 01/12/2026) : taxes (TVA, taxes locales), remises ligne et globales, multi-devises (dernier taux connu), unités. Même algorithme que Dolibarr, porté en TypeScript et testé contre le serveur ; montants signalés « estimés » jusqu'à la synchro. |

## 5.5 Conflits

| ID | Exigence |
|---|---|
| OFF-30 | Chaque modification porte le `tms` de la version de base. Si l'objet a changé côté serveur depuis, le gateway détecte le conflit. |
| OFF-31 | Résolution par défaut **champ par champ** : si les champs modifiés ne se recouvrent pas, fusion automatique ; sinon écran de comparaison (ma version / version serveur / fusion manuelle). |
| OFF-32 | Une stratégie par objet PEUT être imposée par l'administrateur (serveur gagne, client gagne, manuel). |
| OFF-33 | Objet supprimé côté serveur pendant une modification hors ligne : proposer de le recréer ou d'abandonner. |
| OFF-34 | Un objet validé côté serveur (donc non modifiable) entre-temps : l'opération est rejetée avec un message explicite. |

## 5.6 Appareils et multi-utilisateurs

- Les données locales sont cloisonnées par utilisateur et par entité (une base IndexedDB par couple).
- La déconnexion propose : conserver les données (appareil personnel) ou tout effacer (appareil partagé), en avertissant s'il reste des opérations non envoyées.
