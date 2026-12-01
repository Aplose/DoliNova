# ADR-0006 — Shell standalone, login popup DoliNova, keepalive session

- **Statut** : accepté
- **Date** : 2026-12-01

## Contexte

DoliNova doit présenter Dolibarr comme un backend invisible. Charger l'app dans le chrome Dolibarr (login HTML classique, menus) contredit la marque et l'UX mobile. La session cookie reste toutefois le mécanisme d'auth desktop (pas d'API REST).

## Décision

1. **Shell DoliNova** : menus/top Dolibarr masqués ; navigation et profil dans l'app. Les URLs classiques restent appelables (filet de sécurité / vue intégrée `#/classic`).
2. **Login v1** : dialogue Angular (identifiant, mot de passe, captcha image si `MAIN_SECURITY_ENABLECAPTCHA`) via `ajax/session_auth.php` (NOLOGIN), qui crée la session Dolibarr en arrière-plan.
3. **Keepalive** : `session.keepalive` toutes les ~4 minutes en mode session, et `session.whoami` au retour d'onglet. Les notifications temps réel réutiliseront ce canal plus tard.
4. **Logout** : `session.logout` (gateway) en mode session uniquement ; jamais en mode appareil appairé.

## Conséquences

- ➕ Aucune page de login Dolibarr visible dans le parcours nominal.
- ➕ La session cookie continue d'alimenter `ajax/gateway.php` et CSRF.
- ➖ OIDC / LDAP hors mot de passe : hors v1 ; l'admin garde l'accès URL classique.
- ➖ Le captcha s'appuie sur `/core/antispamimage.php` (même origine, session PHP).
