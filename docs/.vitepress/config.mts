import { defineConfig } from 'vitepress';

export default defineConfig({
  title: 'DoliNova',
  description: 'Documentation DoliNova — module Dolibarr Angular / PWA',
  lang: 'fr-FR',
  // Project Pages URL: https://aplose.github.io/DoliNova/
  base: '/DoliNova/',
  // Guides published; cahier/ADR/specs stay in the repo but are excluded from the site build
  srcExclude: ['**/cahier-des-charges/**', '**/adr/**', '**/specifications/**', '**/lots/**', '**/registre-proxys.md'],
  ignoreDeadLinks: true,
  themeConfig: {
    nav: [
      { text: 'Utilisateur', link: '/guide-utilisateur/' },
      { text: 'Administrateur', link: '/guide-administrateur/' },
      { text: 'Développeur', link: '/guide-developpeur/' },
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
    },
    socialLinks: [{ icon: 'github', link: 'https://github.com/Aplose/DoliNova' }],
    footer: {
      message: 'GPL-3.0-or-later',
      copyright: '© 2026 Aplose',
    },
  },
});
