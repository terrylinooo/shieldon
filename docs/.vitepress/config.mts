import { defineConfig } from 'vitepress';

export default defineConfig({
  base: process.env.VITEPRESS_BASE ?? '/shieldon/',
  appearance: 'dark',
  title: 'Shieldon',
  description: 'Web application firewall for PHP, with first-class Laravel integration.',
  srcExclude: ['3.x/design/**', 'package.json', 'package-lock.json'],
  rewrites: {
    '3.x/README.md': '3.x/index.md',
  },
  ignoreDeadLinks: [
    /\.\.\/\.\.\/(README|UPGRADE|CHANGELOG)(\.md)?$/,
    /openapi\.json$/,
    /design\/(ARCHITECTURE|EDGE|ROADMAP)(\.md)?$/,
  ],
  head: [
    ['link', { rel: 'icon', type: 'image/svg+xml', href: '/shieldon/logo.svg' }],
  ],
  themeConfig: {
    logo: '/logo.svg',
    siteTitle: false,
    nav: [
      { text: 'Getting Started', link: '/3.x/installation' },
      { text: 'Protection', link: '/3.x/rule-components' },
      { text: 'Operations', link: '/3.x/edge-firewalls' },
      { text: 'Admin Panel & API', link: '/3.x/admin-panel' },
      {
        text: '3.x',
        items: [
          { text: 'Documentation Index', link: '/3.x/' },
          { text: 'Upgrade from 2.x', link: 'https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md' },
          { text: 'Changelog', link: 'https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md' },
        ],
      },
    ],
    sidebar: {
      '/3.x/': [
        {
          text: 'Getting Started',
          items: [
            { text: 'Overview', link: '/3.x/' },
            { text: 'Installation', link: '/3.x/installation' },
            { text: 'How it works', link: '/3.x/how-it-works' },
            { text: 'Configuration', link: '/3.x/configuration' },
          ],
        },
        {
          text: 'Protection',
          items: [
            { text: 'Rule components', link: '/3.x/rule-components' },
            { text: 'Honeypot', link: '/3.x/honeypot' },
            { text: 'Scanner probes', link: '/3.x/scanner-probes' },
            { text: 'Cross-site bans', link: '/3.x/cross-site-bans' },
            { text: 'The JavaScript cookie', link: '/3.x/javascript-cookie' },
            { text: 'CAPTCHA drivers', link: '/3.x/captcha' },
          ],
        },
        {
          text: 'Operations',
          items: [
            { text: 'Alerts', link: '/3.x/alerts' },
            { text: 'Edge firewalls', link: '/3.x/edge-firewalls' },
            { text: 'Blocking with fail2ban', link: '/3.x/fail2ban' },
            { text: 'Running on several servers', link: '/3.x/several-servers' },
            { text: 'Known limitations', link: '/3.x/known-limitations' },
          ],
        },
        {
          text: 'Admin Panel & Automation',
          items: [
            { text: 'Admin panel', link: '/3.x/admin-panel' },
            { text: 'Panel accounts', link: '/3.x/panel-accounts' },
            { text: 'REST API', link: '/3.x/api' },
            { text: 'AI agents and MCP', link: '/3.x/mcp' },
            { text: 'Artisan commands & facade', link: '/3.x/artisan' },
          ],
        },
        {
          text: 'Beyond Laravel',
          items: [
            { text: 'Extending', link: '/3.x/extending' },
            { text: 'Without Laravel', link: '/3.x/without-laravel' },
          ],
        },
      ],
    },
    search: {
      provider: 'local',
    },
    socialLinks: [
      { icon: 'github', link: 'https://github.com/terrylinooo/shieldon' },
    ],
    editLink: {
      pattern: 'https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path',
      text: 'Edit this page on GitHub',
    },
    footer: {
      message: 'Released under the MIT License.',
      copyright: 'Shieldon Firewall for PHP & Laravel',
    },
  },
});
