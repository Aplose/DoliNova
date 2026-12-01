# 12. Découpage en lots

| Lot | Contenu | Critère de sortie |
|---|---|---|
| **0 — Preuve de concept** | Squelette du module, gateway (`session.*`, `meta.schema`, `object.list/read/create/update`) sur **Tiers** ; login same-origin ; app minimale installable ; une création hors ligne avec numérotation temporaire puis synchro sans doublon ; validation du mécanisme de redirection des pages classiques (MOD-21) et de la vue intégrée. | Démo sur téléphone en mode avion ; décision go/no-go sur l'architecture. |
| **1 — Socle** | Shell responsive, menus dynamiques, moteur de métadonnées complet, concepteur d'écrans, i18n depuis les `.lang`, thèmes Nova/Nuit/Contraste, appairage, centre de synchronisation, couche de compatibilité, CI. | Un module ModuleBuilder quelconque est utilisable (niveau 0). |
| **2 — Commercial** | Tiers, contacts, produits, propales, commandes, factures, paiements, documents PDF, envoi par mail, agenda, tableau de bord, recherche globale. | Un micro-entrepreneur fait tout son cycle de vente sans voir l'interface classique. |
| **3 — Hors ligne complet** | Profils de synchronisation, conflits champ par champ, fichiers hors ligne, calculs locaux avec test de parité, chiffrement optionnel, effacement à distance. | Batterie de tests e2e hors ligne au vert. |
| **4 — Opérations** | Projets/tâches/temps, tickets, interventions, stocks, expéditions, achats, notes de frais, congés, GED, contrats. | Couverture priorité 2 (§2.3). |
| **5 — Administration** | Modules (activation, dépendances, configuration générée), extrafields, utilisateurs/groupes/droits, masquage de l'interface classique, marque blanche. | OBJ-02 atteint pour un utilisateur standard. |
| **6 — Écosystème** | Manifeste v1, SDK d'extension, intégration des modules Aplose (DoliPhotos, DoliPocket, TrainingManagement…), documentation développeur. | Trois modules Aplose intégrés en niveau 1 ou 3 sans modifier leur code existant. |
| **7 — Diffusion** | Guides utilisateur/admin, site de documentation (aide embarquée hors périmètre pour l'instant), release 1.0 sur GitHub, publication payante sur Dolistore (selon reprise des validations). | Release 1.0 publiée. |

Chaque lot se termine par une release taguée et une démo.

Le lot 0 est spécifié en détail (tâches et critères d'acceptation) dans [../specifications/05-lot-0.md](../specifications/05-lot-0.md). Les lots suivants seront détaillés de la même façon à la fin du lot précédent.
