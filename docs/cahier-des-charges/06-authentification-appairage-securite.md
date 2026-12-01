# 6. Authentification, appairage et sécurité

## 6.1 Authentification

| ID | Exigence |
|---|---|
| SEC-01 | L'écran de connexion DoliNova DOIT s'appuyer sur le mécanisme de login Dolibarr (méthodes configurées : `dolibarr`, `ldap`, `openid_connect`, 2FA des modules…) et produire une **session Dolibarr standard** (cookie `DOLSESSID_*`). Aucun mécanisme d'authentification parallèle pour l'usage navigateur. |
| SEC-02 | Le jeton CSRF Dolibarr DOIT accompagner toute requête d'écriture ; il est récupéré à l'ouverture de session et renouvelé selon les règles Dolibarr. |
| SEC-03 | Expiration de session : le client détecte la réponse `SESSION_EXPIRED`, garde ses opérations en file et demande une reconnexion (ou se reconnecte silencieusement via le jeton d'appareil, §6.2). |
| SEC-04 | Multi-entité : changement d'entité depuis le profil, avec rechargement des métadonnées et de la réplique propre à l'entité. |

## 6.2 Appairage d'un appareil (comme DoliPhotos)

Objectif : installer l'app sur un téléphone sans retaper identifiant/mot de passe, et permettre la reconnexion automatique pour synchroniser.

1. Depuis DoliNova sur ordinateur (déjà connecté), l'utilisateur clique « Ajouter un appareil » : le serveur crée un **code d'appairage** à usage unique (durée de vie 5 min) et affiche un **QR code** contenant l'URL de l'instance + le code.
2. Le téléphone scanne le QR : la PWA s'ouvre sur l'instance, envoie le code + un nom d'appareil.
3. Le serveur vérifie le code, crée l'enregistrement `dolinova_device` et renvoie un **jeton d'appareil** long (stocké côté serveur uniquement sous forme de hash).
4. Le téléphone ouvre une session Dolibarr standard pour cet utilisateur. Par la suite, quand la session expire, l'échange `device.resume` (jeton d'appareil) recrée une session Dolibarr standard.
5. L'utilisateur choisit un **code PIN** ou la biométrie (WebAuthn) pour déverrouiller l'app localement.

| ID | Exigence |
|---|---|
| SEC-10 | Liste des appareils visible par l'utilisateur et l'administrateur : nom, dernière synchro, dernière IP, version de l'app ; révocation en un clic. |
| SEC-11 | À la révocation, le prochain contact de l'appareil déclenche l'**effacement à distance** des données locales. |
| SEC-12 | Un appareil inactif depuis N jours (paramétrable) est révoqué automatiquement. |
| SEC-13 | L'appairage respecte les droits : l'appareil n'obtient jamais plus de droits que l'utilisateur. Un administrateur PEUT restreindre l'appairage à certains groupes. |
| SEC-14 | Le mécanisme d'appairage DEVRAIT être factorisé avec celui de DoliPhotos (bibliothèque PHP + composant Angular partagés), pour qu'un téléphone appairé serve aux deux. |

## 6.3 Protection des données

| ID | Exigence |
|---|---|
| SEC-20 | Contrôle des droits **toujours côté serveur**, à chaque action ; les droits côté client ne servent qu'à masquer l'interface. |
| SEC-21 | Les contenus HTML venant de Dolibarr (notes, descriptions) DOIVENT être assainis avant rendu. |
| SEC-22 | Content-Security-Policy stricte pour l'app (pas de `eval`, scripts uniquement depuis l'origine). |
| SEC-23 | Chiffrement optionnel des données locales sensibles (clé dérivée du PIN, Web Crypto AES-GCM), activable par l'administrateur. |
| SEC-24 | Journalisation : les écritures passent par Dolibarr, donc par ses journaux et triggers ; DoliNova ajoute l'identifiant d'appareil et d'opération dans `dolinova_oplog` pour la traçabilité. |
| SEC-25 | RGPD : aucune donnée envoyée à un tiers ; pas de télémétrie externe ; polices, icônes et bibliothèques servies localement. |
