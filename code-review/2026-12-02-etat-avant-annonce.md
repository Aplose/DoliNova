# Revue de code — État avant l'annonce publique

| | |
|---|---|
| **Date** | 2026-12-02 (après-midi) |
| **Commit relu** | `31bd768` (dernier commit de code : `3ad4e8b`, version 1.4.5) |
| **Contexte** | Annonce publique du projet (post LinkedIn, forum dolibarr.fr) : le dépôt va être consulté par des développeurs Dolibarr. |
| **Périmètre** | 1) suivi des constats ouverts ; 2) contrôle ciblé du cœur de sécurité du gateway. Le reste du code (≈ 39 000 lignes) n'a pas été relu. |

## 1. Constats encore ouverts

**Aucun commit de code depuis la vérification de ce matin** ([2026-12-02-verification-multi-societe.md](2026-12-02-verification-multi-societe.md)). Les constats suivants restent donc ouverts :

| # | Gravité | Sujet |
|---|---|---|
| N1 | 🔴 Bloquant | `sync.push` : toutes les opérations rejetées en `ENTITY_MISMATCH` — la synchronisation hors ligne ne fonctionne pas |
| N2 | 🔴 Bloquant | Entité de l'enveloppe lue dans `whoami` au lieu de l'entité de chargement de la page (cas multi-onglets) |
| N3 | 🟠 Important | Migration pouvant supprimer la table `llx_entity` de MultiCompany |
| N4 | 🟡 Mineur | Lectures de structure et migration sur le chemin `whoami` |
| N5 | 🟡 Mineur | Contrôle d'entité désactivé en CLI (masque N1 dans les tests) |

**Recommandation pour l'annonce** : présenter le projet comme « en développement, première version bientôt » (c'est le cas du texte proposé), ne pas publier de release ni de zip tant que N1 et N2 ne sont pas corrigés, et ouvrir une issue GitHub publique pour N1/N2 afin que les lecteurs voient que le point est connu et suivi.

## 2. Contrôle ciblé du cœur du gateway

Fichiers lus : `ajax/gateway.php`, `public/gateway.php`, `class/gateway.class.php` (validation, CSRF, entité), `class/device.class.php`, `class/actions/DevicePairAction.class.php`, `class/actions/ObjectListAction.class.php`, `class/objectservice.class.php` (colonnes sensibles).

### Points solides

- **Session expirée** : `ajax/gateway.php` intercepte la page de login que Dolibarr afficherait et la transforme en `SESSION_EXPIRED` JSON (tampon de sortie) — bon réflexe pour une SPA.
- **Contrôles d'accès en amont** : module actif, utilisateur connecté et droit `dolinova.use` vérifiés avant tout routage.
- **Anti-CSRF** : `POST` limité à `Content-Type: application/json` (pas envoyable cross-site sans pré-vérification CORS) ; jeton CSRF Dolibarr comparé avec `hash_equals` quand `MAIN_SECURITY_CSRF_WITH_TOKEN` est actif ; méthodes autres que `GET`/`POST` refusées ; écritures interdites en `GET`.
- **Jeton d'appareil** : stocké uniquement sous forme de hash ; appairage avec limitation des tentatives (`RATE_LIMITED`, `retryAfter`).
- **Listes génériques** : colonnes de tri, de filtre et de sélection contrôlées par liste blanche (`selectableColumns`) puis `safeColumn()` ; valeurs échappées (`escape`, `escapeforlike`) ; `IN` limité à 500 valeurs ; filtre de visibilité du descripteur appliqué. Les colonnes sensibles (`pass`, `pass_crypted`, `pass_temp`, `api_key`, `webservices_key`, `import_key`, `ip`) sont exclues.
- **Taille des requêtes** : corps limité (`MAX_BODY_BYTES`).

### Remarques (non bloquantes)

- **CSRF quand `MAIN_SECURITY_CSRF_WITH_TOKEN` est désactivé** : la seule protection est alors le type de contenu JSON. C'est suffisant pour les navigateurs actuels, mais à documenter dans `docs/specifications/01-contrat-gateway.md` §1 (et recommander d'activer l'option dans le guide d'installation).
- **Tests** : `test/phpunit/GatewaySmokeTest.php` est le seul test PHP. Avant d'inviter des contributeurs, ajouter au minimum des tests sur les refus (`FORBIDDEN`, `CSRF_INVALID`, `ENTITY_MISMATCH`, colonne non autorisée en tri/filtre → `BAD_REQUEST`) : ce sont les garanties que les relecteurs extérieurs chercheront en premier.

## Conclusion

Le cœur du gateway est sérieux sur le plan de la sécurité. L'annonce peut partir en tant que teaser ; la première release doit attendre la correction de N1 et N2.
