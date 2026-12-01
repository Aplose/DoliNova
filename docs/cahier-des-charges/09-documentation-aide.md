# 9. Documentation et aide en ligne

## 9.1 Aide embarquée — reportée

> **Décision du 01/12/2026** : aucune page du wiki Dolibarr n'est reprise dans l'aide embarquée. La conception de l'aide embarquée est **mise en attente** ; les exigences ci-dessous sont conservées pour mémoire et seront revues plus tard.


| ID | Exigence |
|---|---|
| DOC-01 | Chaque écran DOIT avoir une aide contextuelle (icône « ? » et panneau latéral). La correspondance écran → page du wiki Dolibarr réutilise les identifiants `$help_url` déjà déclarés par les pages Dolibarr (ex. `EN:Module_Third_Parties|FR:Module_Tiers`), complétés par un fichier de correspondances DoliNova. |
| DOC-02 | La langue de l'aide suit celle de l'utilisateur, avec repli sur l'anglais. |
| DOC-03 | Les pages d'aide consultées DOIVENT être mises en cache pour une lecture hors ligne. |
| DOC-04 | L'aide par champ DOIT reprendre l'attribut `help` des `$fields` et des extrafields, puis la surcharge du layout. |
| DOC-05 | ~~Reprise des pages du wiki Dolibarr~~ — **abandonné** (01/12/2026) : l'aide embarquée ne reprend pas de contenu du wiki Dolibarr. |
| DOC-06 | Les éditeurs de modules PEUVENT fournir leur aide (lien ou Markdown) via le manifeste. |

## 9.2 Documentation du projet (dépôt GitHub)

- `docs/cahier-des-charges/` : ce document.
- `docs/adr/` : décisions d'architecture.
- `docs/guide-utilisateur/` : guide par écran, captures, FAQ (à produire à partir du lot 2).
- `docs/guide-administrateur/` : installation, paramétrage, profils hors ligne, thèmes, appareils.
- `docs/guide-developpeur/` : contrat du gateway, manifeste, SDK d'extension, exemples, conventions.
- Site de documentation statique généré depuis `docs/` (VitePress ou MkDocs) publié sur GitHub Pages.

## 9.3 Assistant d'aide (évolution)

Un assistant conversationnel PEUT être ajouté plus tard, interrogeant la base de connaissances (wiki + docs DoliNova + docs des modules) selon une architecture RAG du même type que celle étudiée pour DoliLex. Il DOIT rester optionnel, désactivé par défaut, et ne jamais envoyer de données métier de l'instance à un service externe sans configuration explicite de l'administrateur.

## 9.4 Prise en main

- Visite guidée au premier lancement (désactivable).
- Écran « Nouveautés » après chaque mise à jour de DoliNova.
