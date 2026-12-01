# 6. Authentification, appairage et sécurité

DoliNova reprend les deux modes d'accès éprouvés dans DoliPhotos : le **mode session** (navigateur connecté à Dolibarr) et le **mode appareil** (PWA installée sur un téléphone appairé). Les deux passent par des endpoints du module, jamais par l'API REST de Dolibarr.

## 6.1 Mode session (ordinateur, navigateur)

| ID | Exigence |
|---|---|
| SEC-01 | L'app est chargée dans une page Dolibarr du module (chargeur Angular, menus Dolibarr masqués) : l'utilisateur est authentifié par le login Dolibarr habituel (méthodes configurées : `dolibarr`, `ldap`, `openid_connect`, 2FA…), la session est une **session Dolibarr standard**. |
| SEC-02 | Les appels vont vers `ajax/*.php` du module (inclusion de `main.inc.php`) ; le jeton CSRF Dolibarr accompagne toute écriture. |
| SEC-03 | Session expirée : le client détecte `SESSION_EXPIRED`, garde ses opérations en file, et renvoie vers la connexion Dolibarr puis vers l'écran d'origine. |
| SEC-04 | Multi-entité : changement d'entité depuis le profil, avec rechargement des métadonnées et de la réplique propre à l'entité. |

## 6.2 Mode appareil (PWA installée, comme DoliPhotos)

Fonctionnement constaté dans DoliPhotos (`class/invite.class.php`, `class/device.class.php`, `public/api.php`, service `DphDeviceApiService`) et repris à l'identique dans son principe :

1. **Invitation** : un administrateur (ou l'utilisateur lui-même si l'administrateur l'autorise) crée depuis l'écran « Appareils » une invitation **pour un utilisateur donné**. Le serveur génère :
   - un **jeton d'invitation** aléatoire de 32 caractères, transmis sous forme de lien `public/activate.php?k=<jeton>` (affiché en QR code et envoyable par email) ;
   - un **code d'appairage à 6 chiffres** à saisir manuellement.
   Seules leurs empreintes (hash) sont stockées ; validité paramétrable (DoliPhotos : 7 jours par défaut, `DOLIPHOTOS_INVITE_VALIDITY_DAYS`) ; usage unique.
2. **Appairage** : le téléphone ouvre le lien (ou saisit le code, ou colle une URL contenant `?k=`, `?pair=` ou `?code=`) ; la PWA envoie l'action `pair` avec un nom d'appareil, la plateforme et le user-agent.
3. Le serveur vérifie l'invitation (active, non expirée, non utilisée), la marque utilisée, crée l'enregistrement appareil et renvoie un **jeton d'appareil** (stocké en clair seulement sur le téléphone, en hash côté serveur).
4. Ensuite, chaque requête de la PWA vers `public/gateway.php` porte l'en-tête `X-DoliNova-Token`. Le gateway charge l'utilisateur rattaché à l'appareil, ses droits et son entité : **pas de session Dolibarr dans le navigateur du téléphone**, donc pas d'expiration de session qui bloquerait la synchronisation.
5. **Une société par appareil** : l'entité de travail est celle de l'invitation / de l'appareil (`$device->entity`), fixée à l'appairage. Un utilisateur qui travaille sur deux filiales doit appairer le téléphone deux fois (une invitation par société). L'écran d'appairage le rappelle.
5. La PWA (manifeste et service worker servis par `public/manifest.php` et `public/sw.php`) est installable depuis l'écran d'activation.

| ID | Exigence |
|---|---|
| SEC-10 | Écran « Appareils » : nom, utilisateur, plateforme, date d'appairage, dernière synchro, dernière IP, version de l'app ; révocation en un clic. Comme dans DoliPhotos, **la révocation est réservée à l'administrateur** (le téléphone peut seulement oublier son jeton localement). |
| SEC-11 | À la révocation, le prochain contact de l'appareil renvoie `DEVICE_REVOKED` : la PWA propose d'exporter les opérations non envoyées puis efface les données locales. |
| SEC-12 | Un appareil inactif depuis `DOLINOVA_DEVICE_INACTIVITY_DAYS` jours (défaut **90**) est révoqué automatiquement ; les invitations expirées sont purgées. Validité d'une invitation : `DOLINOVA_INVITE_VALIDITY_DAYS` (défaut **7**). |
| SEC-13 | Le gateway appareil applique **exactement** les droits de l'utilisateur rattaché (`$user->hasRight()`), sur le même registre d’actions que le mode session. Un administrateur PEUT restreindre l'appairage à certains groupes et limiter les actions disponibles en mode appareil. |
| SEC-14 | Le code d'appairage en clair n'est conservé que le temps de l'affichage (DoliPhotos le garde jusqu'à utilisation pour l'écran Invitations : à remplacer par un affichage unique à la création). |
| SEC-15 | (Décidé le 01/12/2026.) DoliNova a son **propre appairage** (tables `dolinova_invite` / `dolinova_device`, en-tête `X-DoliNova-Token`) ; DoliPhotos et DoliPocket restent inchangés. Le code reprend le principe de DoliPhotos sans dépendance entre modules. |
| SEC-16 | Limitation des tentatives de code d'appairage par IP : `DOLINOVA_PAIRING_MAX_ATTEMPTS` (défaut **10**) par période de `DOLINOVA_PAIRING_ATTEMPT_WINDOW` secondes (défaut **900**), puis `RATE_LIMITED`. |

## 6.3 Déverrouillage local

| ID | Exigence |
|---|---|
| SEC-20 | En mode appareil, l'utilisateur PEUT définir un code PIN ou utiliser la biométrie (WebAuthn) pour ouvrir l'app ; l'administrateur PEUT le rendre obligatoire. |
| SEC-21 | Chiffrement optionnel des données locales sensibles (clé dérivée du PIN, Web Crypto AES-GCM). |

## 6.4 Protection des données

| ID | Exigence |
|---|---|
| SEC-30 | Contrôle des droits **toujours côté serveur**, à chaque action, dans les deux modes ; les droits côté client ne servent qu'à masquer l'interface. |
| SEC-31 | Les contenus HTML venant de Dolibarr (notes, descriptions) DOIVENT être assainis avant rendu. |
| SEC-32 | Content-Security-Policy stricte pour l'app ; polices (Roboto, Material Icons), icônes et bibliothèques embarquées dans le build, aucun CDN (déjà le cas dans DoliPhotos). |
| SEC-33 | Journalisation : les écritures passent par Dolibarr, donc par ses journaux et triggers ; DoliNova ajoute l'identifiant d'appareil et d'opération dans `dolinova_oplog`. |
| SEC-34 | RGPD : aucune donnée envoyée à un tiers, pas de télémétrie externe. |
