import { defineConfig } from 'vitepress';

export default defineConfig({
  title: 'DoliNova',
  description: 'Documentation DoliNova — module Dolibarr Angular / PWA',
  lang: 'fr-FR',
  // Project Pages URL: https://aplose.github.io/DoliNova/
  base: '/DoliNova/',
  srcExclude: ['**/node_modules/**'],
  // README.md files are served as folder index pages
  rewrites: {
    'guide-utilisateur/README.md': 'guide-utilisateur/index.md',
    'guide-utilisateur/en/README.md': 'guide-utilisateur/en/index.md',
    'guide-administrateur/README.md': 'guide-administrateur/index.md',
    'guide-administrateur/en/README.md': 'guide-administrateur/en/index.md',
    'guide-developpeur/README.md': 'guide-developpeur/index.md',
    'adr/README.md': 'adr/index.md',
  },
  ignoreDeadLinks: true,
  lastUpdated: true,
  themeConfig: {
    nav: [
      { text: 'Guides', items: [
        { text: 'Utilisateur', link: '/guide-utilisateur/' },
        { text: 'Administrateur', link: '/guide-administrateur/' },
        { text: 'Développeur', link: '/guide-developpeur/' },
      ] },
      { text: 'Cahier des charges', link: '/cahier-des-charges/00-sommaire' },
      { text: 'Spécifications', link: '/specifications/01-contrat-gateway' },
      { text: 'Décisions (ADR)', link: '/adr/' },
    ],
    sidebar: {
      '/guide-utilisateur/': [
        { text: 'Guide utilisateur (FR)', link: '/guide-utilisateur/' },
        { text: 'User guide (EN)', link: '/guide-utilisateur/en/' },
      ],
      '/guide-administrateur/': [
        { text: 'Guide administrateur (FR)', link: '/guide-administrateur/' },
        { text: 'Administrator guide (EN)', link: '/guide-administrateur/en/' },
      ],
      '/guide-developpeur/': [
        { text: 'Index', link: '/guide-developpeur/' },
        { text: 'Contrat gateway', link: '/guide-developpeur/01-contrat-gateway' },
        { text: 'Manifeste & SDK', link: '/guide-developpeur/02-manifeste-et-sdk' },
      ],
      '/cahier-des-charges/': [{ text: 'Cahier des charges', items: [
        { text: 'Cahier des charges — DoliNova', link: '/cahier-des-charges/00-sommaire' },
        { text: '1. Contexte et objectifs', link: '/cahier-des-charges/01-contexte-objectifs' },
        { text: '2. Périmètre fonctionnel', link: '/cahier-des-charges/02-perimetre-fonctionnel' },
        { text: '3. Architecture technique', link: '/cahier-des-charges/03-architecture' },
        { text: '4. Moteur de métadonnées, champs et écrans', link: '/cahier-des-charges/04-metadonnees-champs-ecrans' },
        { text: '5. Hors ligne, file d\'attente et synchronisation', link: '/cahier-des-charges/05-hors-ligne-synchronisation' },
        { text: '6. Authentification, appairage et sécurité', link: '/cahier-des-charges/06-authentification-appairage-securite' },
        { text: '7. Thèmes, responsive et accessibilité', link: '/cahier-des-charges/07-themes-ux-accessibilite' },
        { text: '8. Gestion des modules et intégration des modules Aplose', link: '/cahier-des-charges/08-modules-et-extensions' },
        { text: '9. Documentation et aide en ligne', link: '/cahier-des-charges/09-documentation-aide' },
        { text: '10. Mises à jour et compatibilité', link: '/cahier-des-charges/10-mises-a-jour-compatibilite' },
        { text: '11. Qualité, tests et livraison', link: '/cahier-des-charges/11-qualite-tests-livraison' },
        { text: '12. Découpage en lots', link: '/cahier-des-charges/12-lots-roadmap' },
        { text: '13. Idées complémentaires', link: '/cahier-des-charges/13-idees-complementaires' },
        { text: '14. Questions ouvertes', link: '/cahier-des-charges/14-questions-ouvertes' },
      ] }],
      '/specifications/': [{ text: 'Spécifications détaillées', items: [
        { text: 'Contrat du gateway — version 1', link: '/specifications/01-contrat-gateway' },
        { text: 'Modèle de données — tables `llx_dolinova_*`', link: '/specifications/02-modele-donnees' },
        { text: 'Descripteur du module — `core/modules/modDoliNova.class.php`', link: '/specifications/03-descripteur-module' },
        { text: 'Descripteurs complémentaires des objets du cœur', link: '/specifications/04-descripteurs-coeur' },
        { text: 'Lot 0 — Preuve de concept (Tiers en ligne et hors ligne)', link: '/specifications/05-lot-0' },
        { text: 'Lot 5 — Administration', link: '/specifications/06-lot-5' },
        { text: 'Lot 7 — Diffusion', link: '/specifications/07-lot-7' },
        { text: 'Registre des proxys', link: '/registre-proxys' },
      ] }, { text: 'Bilans de lots', items: [
        { text: 'Lot 0 — Bilan go/no-go', link: '/lots/lot-0-bilan' },
        { text: 'Lot 5 — Bilan Administration / OBJ-02', link: '/lots/lot-5-bilan' },
      ] }],
      '/lots/': [{ text: 'Bilans de lots', items: [
        { text: 'Lot 0 — Bilan go/no-go', link: '/lots/lot-0-bilan' },
        { text: 'Lot 5 — Bilan Administration / OBJ-02', link: '/lots/lot-5-bilan' },
      ] }],
      '/adr/': [{ text: 'Décisions d\'architecture', items: [
        { text: 'ADR-0001 — Ne jamais utiliser l\'API REST de Dolibarr', link: '/adr/0001-pas-d-api-rest' },
        { text: 'ADR-0002 — Toutes les écritures passent par l\'outbox', link: '/adr/0002-ecritures-via-outbox' },
        { text: 'ADR-0003 — Interface pilotée par les métadonnées, extensions en Web Components', link: '/adr/0003-ui-pilotee-par-metadonnees' },
        { text: 'ADR-0004 — Deux modes d\'accès : session et appareil', link: '/adr/0004-deux-modes-session-et-appareil' },
        { text: 'ADR-0005 — Redirection des pages classiques via `module_parts[\'js\']`', link: '/adr/0005-redirection-legacy-via-js' },
        { text: 'ADR-0006 — Shell standalone, login popup DoliNova, keepalive session', link: '/adr/0006-shell-standalone-login-keepalive' },
        { text: 'ADR-0007 — Multi-société sans MultiCompany', link: '/adr/0007-multi-societe-sans-multicompany' },
        { text: 'Architecture Decision Records', link: '/adr/' },
      ] }],
    },
    search: { provider: 'local' },
    outline: { level: [2, 3], label: 'Sur cette page' },
    editLink: { pattern: 'https://github.com/Aplose/DoliNova/edit/main/docs/:path', text: 'Modifier cette page sur GitHub' },
    socialLinks: [{ icon: 'github', link: 'https://github.com/Aplose/DoliNova' }],
    footer: {
      message: 'GPL-3.0-or-later',
      copyright: '© 2026 Aplose',
    },
  },
});
