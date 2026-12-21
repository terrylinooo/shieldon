import { readdirSync } from 'node:fs';
import { dirname, join, relative } from 'node:path';
import { fileURLToPath } from 'node:url';
import { defineConfig } from 'vitepress';

const SITE_URL = 'https://terrylinooo.github.io/shieldon/';

// Locale path prefix -> hreflang value (the same "lang" each locale sets below).
const HREFLANG: Record<string, string> = {
  '': 'en',
  'zh-tw': 'zh-TW',
  'zh-cn': 'zh-CN',
  ja: 'ja',
  ko: 'ko',
  fr: 'fr',
  de: 'de',
  es: 'es',
  pt: 'pt-BR',
  it: 'it',
  ru: 'ru',
  tr: 'tr',
  vi: 'vi',
  id: 'id',
  ar: 'ar',
};

// Every page the site builds, as VitePress names it after the README -> index rewrite.
const docsRoot = dirname(dirname(fileURLToPath(import.meta.url)));
const builtPages = new Set<string>();
(function collect(dir: string): void {
  for (const entry of readdirSync(dir, { withFileTypes: true })) {
    if (entry.name.startsWith('.') || entry.name === 'node_modules' || entry.name === 'public') continue;
    const path = join(dir, entry.name);
    const rel = relative(docsRoot, path).split('\\').join('/');
    if (entry.isDirectory()) {
      if (!rel.endsWith('3.x/design')) collect(path);
    } else if (entry.name.endsWith('.md')) {
      builtPages.add(rel.replace(/(^|\/)README\.md$/, '$1index.md'));
    }
  }
})(docsRoot);

const pageUrl = (relativePath: string): string =>
  SITE_URL + relativePath.replace(/(^|\/)index\.md$/, '$1').replace(/\.md$/, '.html');

// The same page in every locale that has it: hreflang alternates plus x-default (English).
function alternates(relativePath: string): [string, Record<string, string>][] {
  const prefix = Object.keys(HREFLANG).find((code) => code !== '' && relativePath.startsWith(`${code}/`));
  const key = prefix ? relativePath.slice(prefix.length + 1) : relativePath;
  const links: [string, Record<string, string>][] = [];
  for (const [code, hreflang] of Object.entries(HREFLANG)) {
    const page = code === '' ? key : `${code}/${key}`;
    if (builtPages.has(page)) {
      links.push(['link', { rel: 'alternate', hreflang, href: pageUrl(page) }]);
    }
  }
  if (links.length > 1 && builtPages.has(key)) {
    links.push(['link', { rel: 'alternate', hreflang: 'x-default', href: pageUrl(key) }]);
  }
  return links.length > 1 ? links : [];
}

export default defineConfig({
  base: process.env.VITEPRESS_BASE ?? '/shieldon/',
  appearance: 'dark',
  title: 'Shieldon',
  description: 'Web application firewall for PHP, with first-class Laravel integration.',
  srcExclude: ['3.x/design/**', 'package.json', 'package-lock.json'],
  rewrites: {
    "3.x/README.md": "3.x/index.md",
    "zh-tw/3.x/README.md": "zh-tw/3.x/index.md",
    "zh-cn/3.x/README.md": "zh-cn/3.x/index.md",
    "ja/3.x/README.md": "ja/3.x/index.md",
    "ko/3.x/README.md": "ko/3.x/index.md",
    "fr/3.x/README.md": "fr/3.x/index.md",
    "de/3.x/README.md": "de/3.x/index.md",
    "es/3.x/README.md": "es/3.x/index.md",
    "pt/3.x/README.md": "pt/3.x/index.md",
    "it/3.x/README.md": "it/3.x/index.md",
    "ru/3.x/README.md": "ru/3.x/index.md",
    "tr/3.x/README.md": "tr/3.x/index.md",
    "vi/3.x/README.md": "vi/3.x/index.md",
    "id/3.x/README.md": "id/3.x/index.md",
    "ar/3.x/README.md": "ar/3.x/index.md"
},
  ignoreDeadLinks: [
    /(\.\.\/)+((README|UPGRADE|CHANGELOG)(\.md)?)$/,
    /openapi\.json$/,
    /design\/(ARCHITECTURE|EDGE|ROADMAP)(\.md)?$/,
  ],
  markdown: {
    config(md) {
      md.core.ruler.after('inline', 'rewrite-doc-links', (state) => {
        for (const token of state.tokens) {
          if (token.type !== 'inline' || !token.children) continue;
          for (const child of token.children) {
            if (child.type !== 'link_open') continue;
            const href = child.attrGet('href');
            if (!href) continue;
            if (/^(\.\/)?README\.md(#.*)?$/.test(href)) {
              child.attrSet('href', href.replace(/^(\.\/)?README\.md/, './index.md'));
            } else if (/^(\.\.\/)+README\.md$/.test(href)) {
              child.attrSet('href', 'https://github.com/terrylinooo/shieldon#readme');
            } else if (/^(\.\.\/)+(UPGRADE|CHANGELOG)\.md(#.*)?$/.test(href)) {
              const m = href.match(/(UPGRADE|CHANGELOG)\.md(#.*)?$/);
              if (m) {
                child.attrSet('href', `https://github.com/terrylinooo/shieldon/blob/3.x/${m[1]}.md${m[2] ?? ''}`);
              }
            } else if (/^(\.\/)?design\/(ARCHITECTURE|EDGE|ROADMAP)\.md(#.*)?$/.test(href)) {
              const m = href.match(/design\/(ARCHITECTURE|EDGE|ROADMAP)\.md(#.*)?$/);
              if (m) {
                child.attrSet('href', `https://github.com/terrylinooo/shieldon/blob/3.x/docs/3.x/design/${m[1]}.md${m[2] ?? ''}`);
              }
            }
          }
        }
      });
    },
  },
  sitemap: {
    hostname: 'https://terrylinooo.github.io/shieldon/',
  },
  head: [
    ['link', { rel: 'icon', type: 'image/svg+xml', href: '/shieldon/logo.svg' }],
    ['meta', { name: 'theme-color', content: '#0f3d33' }],
    ['meta', { property: 'og:type', content: 'website' }],
    ['meta', { property: 'og:site_name', content: 'Shieldon' }],
    ['meta', { property: 'og:image', content: 'https://terrylinooo.github.io/shieldon/og-card.png' }],
    ['meta', { property: 'og:image:width', content: '1200' }],
    ['meta', { property: 'og:image:height', content: '630' }],
    ['meta', { property: 'og:image:alt', content: 'Shieldon 3.0 — Application-Layer WAF for PHP & Laravel' }],
    ['meta', { name: 'twitter:card', content: 'summary_large_image' }],
    ['meta', { name: 'twitter:creator', content: '@terrylinooo' }],
    ['meta', { name: 'twitter:image', content: 'https://terrylinooo.github.io/shieldon/og-card.png' }],
  ],
  transformHead({ pageData, title, description }) {
    const url = pageUrl(pageData.relativePath);
    return [
      ['link', { rel: 'canonical', href: url }],
      ...alternates(pageData.relativePath),
      ['meta', { property: 'og:url', content: url }],
      ['meta', { property: 'og:title', content: title }],
      ['meta', { property: 'og:description', content: description }],
      ['meta', { name: 'twitter:title', content: title }],
      ['meta', { name: 'twitter:description', content: description }],
    ];
  },
  locales: {
    "root": {
        "label": "English",
        "lang": "en",
        "themeConfig": {
            "nav": [
                {
                    "text": "Getting Started",
                    "link": "/3.x/installation"
                },
                {
                    "text": "Protection",
                    "link": "/3.x/rule-components"
                },
                {
                    "text": "Operations",
                    "link": "/3.x/edge-firewalls"
                },
                {
                    "text": "Admin Panel & API",
                    "link": "/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Documentation Index",
                            "link": "/3.x/"
                        },
                        {
                            "text": "Upgrade from 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Changelog",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/3.x/": [
                    {
                        "text": "Getting Started",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Overview",
                                "link": "/3.x/"
                            },
                            {
                                "text": "Installation",
                                "link": "/3.x/installation"
                            },
                            {
                                "text": "How it works",
                                "link": "/3.x/how-it-works"
                            },
                            {
                                "text": "Configuration",
                                "link": "/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Protection",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Rule components",
                                "link": "/3.x/rule-components"
                            },
                            {
                                "text": "Honeypot",
                                "link": "/3.x/honeypot"
                            },
                            {
                                "text": "Scanner probes",
                                "link": "/3.x/scanner-probes"
                            },
                            {
                                "text": "Cross-site bans",
                                "link": "/3.x/cross-site-bans"
                            },
                            {
                                "text": "The JavaScript cookie",
                                "link": "/3.x/javascript-cookie"
                            },
                            {
                                "text": "CAPTCHA drivers",
                                "link": "/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Operations",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Alerts",
                                "link": "/3.x/alerts"
                            },
                            {
                                "text": "Edge firewalls",
                                "link": "/3.x/edge-firewalls"
                            },
                            {
                                "text": "Blocking with fail2ban",
                                "link": "/3.x/fail2ban"
                            },
                            {
                                "text": "Running on several servers",
                                "link": "/3.x/several-servers"
                            },
                            {
                                "text": "Known limitations",
                                "link": "/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Admin Panel & Automation",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Admin panel",
                                "link": "/3.x/admin-panel"
                            },
                            {
                                "text": "Panel accounts",
                                "link": "/3.x/panel-accounts"
                            },
                            {
                                "text": "REST API",
                                "link": "/3.x/api"
                            },
                            {
                                "text": "AI agents and MCP",
                                "link": "/3.x/mcp"
                            },
                            {
                                "text": "Artisan commands & facade",
                                "link": "/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Beyond Laravel",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Extending",
                                "link": "/3.x/extending"
                            },
                            {
                                "text": "Without Laravel",
                                "link": "/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Edit this page on GitHub"
            },
            "footer": {
                "message": "Released under the MIT License.",
                "copyright": "Shieldon Firewall for PHP & Laravel · Terry Lin (terryl.in)"
            }
        }
    },
    "zh-tw": {
        "label": "繁體中文",
        "lang": "zh-TW",
        "link": "/zh-tw/",
        "description": "專為 PHP 打造的網頁應用程式防火牆，並提供一流的 Laravel 整合。",
        "themeConfig": {
            "nav": [
                {
                    "text": "快速開始",
                    "link": "/zh-tw/3.x/installation"
                },
                {
                    "text": "防護機制",
                    "link": "/zh-tw/3.x/rule-components"
                },
                {
                    "text": "維運管理",
                    "link": "/zh-tw/3.x/edge-firewalls"
                },
                {
                    "text": "管理面板與 API",
                    "link": "/zh-tw/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "文件索引",
                            "link": "/zh-tw/3.x/"
                        },
                        {
                            "text": "從 2.x 升級",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "更新日誌",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/zh-tw/3.x/": [
                    {
                        "text": "快速開始",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "概覽",
                                "link": "/zh-tw/3.x/"
                            },
                            {
                                "text": "安裝指南",
                                "link": "/zh-tw/3.x/installation"
                            },
                            {
                                "text": "運作原理",
                                "link": "/zh-tw/3.x/how-it-works"
                            },
                            {
                                "text": "組態設定",
                                "link": "/zh-tw/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "防護機制",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "規則元件",
                                "link": "/zh-tw/3.x/rule-components"
                            },
                            {
                                "text": "蜜罐陷阱",
                                "link": "/zh-tw/3.x/honeypot"
                            },
                            {
                                "text": "掃描探測",
                                "link": "/zh-tw/3.x/scanner-probes"
                            },
                            {
                                "text": "跨站請求封鎖",
                                "link": "/zh-tw/3.x/cross-site-bans"
                            },
                            {
                                "text": "JavaScript Cookie",
                                "link": "/zh-tw/3.x/javascript-cookie"
                            },
                            {
                                "text": "驗證碼驅動程式",
                                "link": "/zh-tw/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "維運管理",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "警報通知",
                                "link": "/zh-tw/3.x/alerts"
                            },
                            {
                                "text": "邊緣防火牆",
                                "link": "/zh-tw/3.x/edge-firewalls"
                            },
                            {
                                "text": "搭配 fail2ban 封鎖",
                                "link": "/zh-tw/3.x/fail2ban"
                            },
                            {
                                "text": "多伺服器部署",
                                "link": "/zh-tw/3.x/several-servers"
                            },
                            {
                                "text": "已知限制",
                                "link": "/zh-tw/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "管理面板與自動化",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "管理面板",
                                "link": "/zh-tw/3.x/admin-panel"
                            },
                            {
                                "text": "面板帳號",
                                "link": "/zh-tw/3.x/panel-accounts"
                            },
                            {
                                "text": "REST API",
                                "link": "/zh-tw/3.x/api"
                            },
                            {
                                "text": "AI 代理與 MCP",
                                "link": "/zh-tw/3.x/mcp"
                            },
                            {
                                "text": "Artisan 指令與 Facade",
                                "link": "/zh-tw/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Laravel 以外的環境",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "擴充功能",
                                "link": "/zh-tw/3.x/extending"
                            },
                            {
                                "text": "不使用 Laravel",
                                "link": "/zh-tw/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "在 GitHub 上編輯此頁面"
            },
            "footer": {
                "message": "以 MIT 授權條款釋出。",
                "copyright": "Shieldon · Terry Lin (terryl.in/zh-tw/blog)"
            }
        }
    },
    "zh-cn": {
        "label": "简体中文",
        "lang": "zh-CN",
        "link": "/zh-cn/",
        "description": "适用于 PHP 的 Web 应用防火墙，提供一流的 Laravel 集成。",
        "themeConfig": {
            "nav": [
                {
                    "text": "快速开始",
                    "link": "/zh-cn/3.x/installation"
                },
                {
                    "text": "防护功能",
                    "link": "/zh-cn/3.x/rule-components"
                },
                {
                    "text": "运维部署",
                    "link": "/zh-cn/3.x/edge-firewalls"
                },
                {
                    "text": "管理面板与 API",
                    "link": "/zh-cn/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "文档索引",
                            "link": "/zh-cn/3.x/"
                        },
                        {
                            "text": "从 2.x 升级",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "更新日志",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/zh-cn/3.x/": [
                    {
                        "text": "快速开始",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "概览",
                                "link": "/zh-cn/3.x/"
                            },
                            {
                                "text": "安装",
                                "link": "/zh-cn/3.x/installation"
                            },
                            {
                                "text": "工作原理",
                                "link": "/zh-cn/3.x/how-it-works"
                            },
                            {
                                "text": "配置",
                                "link": "/zh-cn/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "防护功能",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "规则组件",
                                "link": "/zh-cn/3.x/rule-components"
                            },
                            {
                                "text": "蜜罐",
                                "link": "/zh-cn/3.x/honeypot"
                            },
                            {
                                "text": "扫描器探测",
                                "link": "/zh-cn/3.x/scanner-probes"
                            },
                            {
                                "text": "跨站请求封禁",
                                "link": "/zh-cn/3.x/cross-site-bans"
                            },
                            {
                                "text": "JavaScript Cookie",
                                "link": "/zh-cn/3.x/javascript-cookie"
                            },
                            {
                                "text": "验证码驱动",
                                "link": "/zh-cn/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "运维部署",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "告警通知",
                                "link": "/zh-cn/3.x/alerts"
                            },
                            {
                                "text": "边缘防火墙",
                                "link": "/zh-cn/3.x/edge-firewalls"
                            },
                            {
                                "text": "使用 fail2ban 进行封禁",
                                "link": "/zh-cn/3.x/fail2ban"
                            },
                            {
                                "text": "在多台服务器上运行",
                                "link": "/zh-cn/3.x/several-servers"
                            },
                            {
                                "text": "已知限制",
                                "link": "/zh-cn/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "管理面板与自动化",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "管理面板",
                                "link": "/zh-cn/3.x/admin-panel"
                            },
                            {
                                "text": "面板账号",
                                "link": "/zh-cn/3.x/panel-accounts"
                            },
                            {
                                "text": "REST API",
                                "link": "/zh-cn/3.x/api"
                            },
                            {
                                "text": "AI 智能体与 MCP",
                                "link": "/zh-cn/3.x/mcp"
                            },
                            {
                                "text": "Artisan 命令与门面",
                                "link": "/zh-cn/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Laravel 之外",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "扩展开发",
                                "link": "/zh-cn/3.x/extending"
                            },
                            {
                                "text": "脱离 Laravel 使用",
                                "link": "/zh-cn/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "在 GitHub 上编辑此页"
            },
            "footer": {
                "message": "基于 MIT 许可证发布。",
                "copyright": "Shieldon · Terry Lin (terryl.in/zh-cn/blog)"
            }
        }
    },
    "ja": {
        "label": "日本語",
        "lang": "ja",
        "link": "/ja/",
        "description": "Laravel とのファーストクラス統合を備えた、PHP 向けの Web アプリケーションファイアウォール。",
        "themeConfig": {
            "nav": [
                {
                    "text": "はじめに",
                    "link": "/ja/3.x/installation"
                },
                {
                    "text": "保護機能",
                    "link": "/ja/3.x/rule-components"
                },
                {
                    "text": "運用",
                    "link": "/ja/3.x/edge-firewalls"
                },
                {
                    "text": "管理パネル・API",
                    "link": "/ja/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "ドキュメント一覧",
                            "link": "/ja/3.x/"
                        },
                        {
                            "text": "2.x からのアップグレード",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "変更履歴",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/ja/3.x/": [
                    {
                        "text": "はじめに",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "概要",
                                "link": "/ja/3.x/"
                            },
                            {
                                "text": "インストール",
                                "link": "/ja/3.x/installation"
                            },
                            {
                                "text": "動作の仕組み",
                                "link": "/ja/3.x/how-it-works"
                            },
                            {
                                "text": "設定",
                                "link": "/ja/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "保護機能",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "ルールコンポーネント",
                                "link": "/ja/3.x/rule-components"
                            },
                            {
                                "text": "ハニーポット",
                                "link": "/ja/3.x/honeypot"
                            },
                            {
                                "text": "スキャナープローブ",
                                "link": "/ja/3.x/scanner-probes"
                            },
                            {
                                "text": "クロスサイト BAN",
                                "link": "/ja/3.x/cross-site-bans"
                            },
                            {
                                "text": "JavaScript Cookie",
                                "link": "/ja/3.x/javascript-cookie"
                            },
                            {
                                "text": "CAPTCHA ドライバー",
                                "link": "/ja/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "運用",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "アラート",
                                "link": "/ja/3.x/alerts"
                            },
                            {
                                "text": "エッジファイアウォール",
                                "link": "/ja/3.x/edge-firewalls"
                            },
                            {
                                "text": "fail2ban によるブロック",
                                "link": "/ja/3.x/fail2ban"
                            },
                            {
                                "text": "複数サーバーでの運用",
                                "link": "/ja/3.x/several-servers"
                            },
                            {
                                "text": "既知の制限事項",
                                "link": "/ja/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "管理パネルと自動化",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "管理パネル",
                                "link": "/ja/3.x/admin-panel"
                            },
                            {
                                "text": "パネルアカウント",
                                "link": "/ja/3.x/panel-accounts"
                            },
                            {
                                "text": "REST API",
                                "link": "/ja/3.x/api"
                            },
                            {
                                "text": "AI エージェントと MCP",
                                "link": "/ja/3.x/mcp"
                            },
                            {
                                "text": "Artisan コマンドとファサード",
                                "link": "/ja/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Laravel 以外の環境",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "拡張",
                                "link": "/ja/3.x/extending"
                            },
                            {
                                "text": "Laravel なしでの利用",
                                "link": "/ja/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "GitHub でこのページを編集"
            },
            "footer": {
                "message": "MIT ライセンスのもとで公開されています。",
                "copyright": "Shieldon · Terry Lin (terryl.in/ja/blog)"
            }
        }
    },
    "ko": {
        "label": "한국어",
        "lang": "ko",
        "link": "/ko/",
        "description": "최고 수준의 Laravel 통합을 갖춘 PHP용 웹 애플리케이션 방화벽입니다.",
        "themeConfig": {
            "nav": [
                {
                    "text": "시작하기",
                    "link": "/ko/3.x/installation"
                },
                {
                    "text": "보안 기능",
                    "link": "/ko/3.x/rule-components"
                },
                {
                    "text": "운영",
                    "link": "/ko/3.x/edge-firewalls"
                },
                {
                    "text": "관리자 패널 및 API",
                    "link": "/ko/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "문서 색인",
                            "link": "/ko/3.x/"
                        },
                        {
                            "text": "2.x에서 업그레이드",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "변경 이력",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/ko/3.x/": [
                    {
                        "text": "시작하기",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "개요",
                                "link": "/ko/3.x/"
                            },
                            {
                                "text": "설치",
                                "link": "/ko/3.x/installation"
                            },
                            {
                                "text": "동작 방식",
                                "link": "/ko/3.x/how-it-works"
                            },
                            {
                                "text": "설정",
                                "link": "/ko/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "보안 기능",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "규칙 구성 요소",
                                "link": "/ko/3.x/rule-components"
                            },
                            {
                                "text": "허니팟",
                                "link": "/ko/3.x/honeypot"
                            },
                            {
                                "text": "스캐너 프로브",
                                "link": "/ko/3.x/scanner-probes"
                            },
                            {
                                "text": "교차 사이트 차단",
                                "link": "/ko/3.x/cross-site-bans"
                            },
                            {
                                "text": "JavaScript 쿠키",
                                "link": "/ko/3.x/javascript-cookie"
                            },
                            {
                                "text": "CAPTCHA 드라이버",
                                "link": "/ko/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "운영",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "알림",
                                "link": "/ko/3.x/alerts"
                            },
                            {
                                "text": "엣지 방화벽",
                                "link": "/ko/3.x/edge-firewalls"
                            },
                            {
                                "text": "fail2ban으로 차단",
                                "link": "/ko/3.x/fail2ban"
                            },
                            {
                                "text": "다중 서버 운영",
                                "link": "/ko/3.x/several-servers"
                            },
                            {
                                "text": "알려진 제한 사항",
                                "link": "/ko/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "관리자 패널 및 자동화",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "관리자 패널",
                                "link": "/ko/3.x/admin-panel"
                            },
                            {
                                "text": "패널 계정",
                                "link": "/ko/3.x/panel-accounts"
                            },
                            {
                                "text": "REST API",
                                "link": "/ko/3.x/api"
                            },
                            {
                                "text": "AI 에이전트 및 MCP",
                                "link": "/ko/3.x/mcp"
                            },
                            {
                                "text": "Artisan 명령어 및 퍼사드",
                                "link": "/ko/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Laravel 외 환경",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "확장하기",
                                "link": "/ko/3.x/extending"
                            },
                            {
                                "text": "Laravel 없이 사용하기",
                                "link": "/ko/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "GitHub에서 이 페이지 편집하기"
            },
            "footer": {
                "message": "MIT 라이선스에 따라 배포됩니다.",
                "copyright": "Shieldon · Terry Lin (terryl.in/ko/blog)"
            }
        }
    },
    "fr": {
        "label": "Français",
        "lang": "fr",
        "link": "/fr/",
        "description": "Pare-feu d'application web pour PHP, avec intégration Laravel de premier plan.",
        "themeConfig": {
            "nav": [
                {
                    "text": "Démarrage",
                    "link": "/fr/3.x/installation"
                },
                {
                    "text": "Protection",
                    "link": "/fr/3.x/rule-components"
                },
                {
                    "text": "Opérations",
                    "link": "/fr/3.x/edge-firewalls"
                },
                {
                    "text": "Panneau d'admin & API",
                    "link": "/fr/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Index de la documentation",
                            "link": "/fr/3.x/"
                        },
                        {
                            "text": "Mettre à niveau depuis la 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Journal des modifications",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/fr/3.x/": [
                    {
                        "text": "Démarrage",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Vue d'ensemble",
                                "link": "/fr/3.x/"
                            },
                            {
                                "text": "Installation",
                                "link": "/fr/3.x/installation"
                            },
                            {
                                "text": "Fonctionnement",
                                "link": "/fr/3.x/how-it-works"
                            },
                            {
                                "text": "Configuration",
                                "link": "/fr/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Protection",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Composants de règles",
                                "link": "/fr/3.x/rule-components"
                            },
                            {
                                "text": "Pot de miel",
                                "link": "/fr/3.x/honeypot"
                            },
                            {
                                "text": "Sondes de scanners",
                                "link": "/fr/3.x/scanner-probes"
                            },
                            {
                                "text": "Bannissements inter-sites",
                                "link": "/fr/3.x/cross-site-bans"
                            },
                            {
                                "text": "Le cookie JavaScript",
                                "link": "/fr/3.x/javascript-cookie"
                            },
                            {
                                "text": "Pilotes CAPTCHA",
                                "link": "/fr/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Opérations",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Alertes",
                                "link": "/fr/3.x/alerts"
                            },
                            {
                                "text": "Pare-feu en périphérie",
                                "link": "/fr/3.x/edge-firewalls"
                            },
                            {
                                "text": "Blocage avec fail2ban",
                                "link": "/fr/3.x/fail2ban"
                            },
                            {
                                "text": "Déploiement multi-serveurs",
                                "link": "/fr/3.x/several-servers"
                            },
                            {
                                "text": "Limitations connues",
                                "link": "/fr/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Panneau d'admin & Automatisation",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Panneau d'administration",
                                "link": "/fr/3.x/admin-panel"
                            },
                            {
                                "text": "Comptes du panneau",
                                "link": "/fr/3.x/panel-accounts"
                            },
                            {
                                "text": "API REST",
                                "link": "/fr/3.x/api"
                            },
                            {
                                "text": "Agents IA et MCP",
                                "link": "/fr/3.x/mcp"
                            },
                            {
                                "text": "Commandes Artisan & façade",
                                "link": "/fr/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Au-delà de Laravel",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Extension",
                                "link": "/fr/3.x/extending"
                            },
                            {
                                "text": "Sans Laravel",
                                "link": "/fr/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Modifier cette page sur GitHub"
            },
            "footer": {
                "message": "Publié sous licence MIT.",
                "copyright": "Shieldon · Terry Lin (terryl.in/fr/blog)"
            }
        }
    },
    "de": {
        "label": "Deutsch",
        "lang": "de",
        "link": "/de/",
        "description": "Web Application Firewall für PHP, mit erstklassiger Laravel-Integration.",
        "themeConfig": {
            "nav": [
                {
                    "text": "Erste Schritte",
                    "link": "/de/3.x/installation"
                },
                {
                    "text": "Schutz",
                    "link": "/de/3.x/rule-components"
                },
                {
                    "text": "Betrieb",
                    "link": "/de/3.x/edge-firewalls"
                },
                {
                    "text": "Admin-Panel & API",
                    "link": "/de/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Dokumentationsindex",
                            "link": "/de/3.x/"
                        },
                        {
                            "text": "Upgrade von 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Changelog",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/de/3.x/": [
                    {
                        "text": "Erste Schritte",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Übersicht",
                                "link": "/de/3.x/"
                            },
                            {
                                "text": "Installation",
                                "link": "/de/3.x/installation"
                            },
                            {
                                "text": "Funktionsweise",
                                "link": "/de/3.x/how-it-works"
                            },
                            {
                                "text": "Konfiguration",
                                "link": "/de/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Schutz",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Regelkomponenten",
                                "link": "/de/3.x/rule-components"
                            },
                            {
                                "text": "Honeypot",
                                "link": "/de/3.x/honeypot"
                            },
                            {
                                "text": "Scanner-Probes",
                                "link": "/de/3.x/scanner-probes"
                            },
                            {
                                "text": "Cross-Site-Sperren",
                                "link": "/de/3.x/cross-site-bans"
                            },
                            {
                                "text": "Das JavaScript-Cookie",
                                "link": "/de/3.x/javascript-cookie"
                            },
                            {
                                "text": "CAPTCHA-Treiber",
                                "link": "/de/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Betrieb",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Benachrichtigungen",
                                "link": "/de/3.x/alerts"
                            },
                            {
                                "text": "Edge-Firewalls",
                                "link": "/de/3.x/edge-firewalls"
                            },
                            {
                                "text": "Blockieren mit fail2ban",
                                "link": "/de/3.x/fail2ban"
                            },
                            {
                                "text": "Betrieb auf mehreren Servern",
                                "link": "/de/3.x/several-servers"
                            },
                            {
                                "text": "Bekannte Einschränkungen",
                                "link": "/de/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Admin-Panel & Automatisierung",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Admin-Panel",
                                "link": "/de/3.x/admin-panel"
                            },
                            {
                                "text": "Panel-Konten",
                                "link": "/de/3.x/panel-accounts"
                            },
                            {
                                "text": "REST-API",
                                "link": "/de/3.x/api"
                            },
                            {
                                "text": "KI-Agenten und MCP",
                                "link": "/de/3.x/mcp"
                            },
                            {
                                "text": "Artisan-Befehle & Fassade",
                                "link": "/de/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Über Laravel hinaus",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Erweiterung",
                                "link": "/de/3.x/extending"
                            },
                            {
                                "text": "Ohne Laravel",
                                "link": "/de/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Diese Seite auf GitHub bearbeiten"
            },
            "footer": {
                "message": "Veröffentlicht unter der MIT-Lizenz.",
                "copyright": "Shieldon · Terry Lin (terryl.in/de/blog)"
            }
        }
    },
    "es": {
        "label": "Español",
        "lang": "es",
        "link": "/es/",
        "description": "Firewall de aplicaciones web para PHP, con integración de primer nivel para Laravel.",
        "themeConfig": {
            "nav": [
                {
                    "text": "Primeros pasos",
                    "link": "/es/3.x/installation"
                },
                {
                    "text": "Protección",
                    "link": "/es/3.x/rule-components"
                },
                {
                    "text": "Operaciones",
                    "link": "/es/3.x/edge-firewalls"
                },
                {
                    "text": "Panel de administración y API",
                    "link": "/es/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Índice de documentación",
                            "link": "/es/3.x/"
                        },
                        {
                            "text": "Actualizar desde 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Registro de cambios",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/es/3.x/": [
                    {
                        "text": "Primeros pasos",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Descripción general",
                                "link": "/es/3.x/"
                            },
                            {
                                "text": "Instalación",
                                "link": "/es/3.x/installation"
                            },
                            {
                                "text": "Cómo funciona",
                                "link": "/es/3.x/how-it-works"
                            },
                            {
                                "text": "Configuración",
                                "link": "/es/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Protección",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Componentes de reglas",
                                "link": "/es/3.x/rule-components"
                            },
                            {
                                "text": "Honeypot",
                                "link": "/es/3.x/honeypot"
                            },
                            {
                                "text": "Sondeos de escáneres",
                                "link": "/es/3.x/scanner-probes"
                            },
                            {
                                "text": "Bloqueos entre sitios",
                                "link": "/es/3.x/cross-site-bans"
                            },
                            {
                                "text": "La cookie de JavaScript",
                                "link": "/es/3.x/javascript-cookie"
                            },
                            {
                                "text": "Controladores CAPTCHA",
                                "link": "/es/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Operaciones",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Alertas",
                                "link": "/es/3.x/alerts"
                            },
                            {
                                "text": "Firewalls perimetrales",
                                "link": "/es/3.x/edge-firewalls"
                            },
                            {
                                "text": "Bloqueo con fail2ban",
                                "link": "/es/3.x/fail2ban"
                            },
                            {
                                "text": "Ejecución en varios servidores",
                                "link": "/es/3.x/several-servers"
                            },
                            {
                                "text": "Limitaciones conocidas",
                                "link": "/es/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Panel de administración y automatización",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Panel de administración",
                                "link": "/es/3.x/admin-panel"
                            },
                            {
                                "text": "Cuentas del panel",
                                "link": "/es/3.x/panel-accounts"
                            },
                            {
                                "text": "API REST",
                                "link": "/es/3.x/api"
                            },
                            {
                                "text": "Agentes de IA y MCP",
                                "link": "/es/3.x/mcp"
                            },
                            {
                                "text": "Comandos Artisan y facade",
                                "link": "/es/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Más allá de Laravel",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Extensión",
                                "link": "/es/3.x/extending"
                            },
                            {
                                "text": "Sin Laravel",
                                "link": "/es/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Editar esta página en GitHub"
            },
            "footer": {
                "message": "Publicado bajo la licencia MIT.",
                "copyright": "Shieldon · Terry Lin (terryl.in/es/blog)"
            }
        }
    },
    "pt": {
        "label": "Português",
        "lang": "pt-BR",
        "link": "/pt/",
        "description": "Firewall de aplicação web para PHP, com integração de primeira classe para Laravel.",
        "themeConfig": {
            "nav": [
                {
                    "text": "Primeiros Passos",
                    "link": "/pt/3.x/installation"
                },
                {
                    "text": "Proteção",
                    "link": "/pt/3.x/rule-components"
                },
                {
                    "text": "Operações",
                    "link": "/pt/3.x/edge-firewalls"
                },
                {
                    "text": "Painel Admin & API",
                    "link": "/pt/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Índice da Documentação",
                            "link": "/pt/3.x/"
                        },
                        {
                            "text": "Atualizar da 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Registro de alterações",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/pt/3.x/": [
                    {
                        "text": "Primeiros Passos",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Visão geral",
                                "link": "/pt/3.x/"
                            },
                            {
                                "text": "Instalação",
                                "link": "/pt/3.x/installation"
                            },
                            {
                                "text": "Como funciona",
                                "link": "/pt/3.x/how-it-works"
                            },
                            {
                                "text": "Configuração",
                                "link": "/pt/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Proteção",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Componentes de regras",
                                "link": "/pt/3.x/rule-components"
                            },
                            {
                                "text": "Honeypot",
                                "link": "/pt/3.x/honeypot"
                            },
                            {
                                "text": "Sondas de scanners",
                                "link": "/pt/3.x/scanner-probes"
                            },
                            {
                                "text": "Banimentos cross-site",
                                "link": "/pt/3.x/cross-site-bans"
                            },
                            {
                                "text": "O cookie JavaScript",
                                "link": "/pt/3.x/javascript-cookie"
                            },
                            {
                                "text": "Drivers de CAPTCHA",
                                "link": "/pt/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Operações",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Alertas",
                                "link": "/pt/3.x/alerts"
                            },
                            {
                                "text": "Firewalls de borda",
                                "link": "/pt/3.x/edge-firewalls"
                            },
                            {
                                "text": "Bloqueio com fail2ban",
                                "link": "/pt/3.x/fail2ban"
                            },
                            {
                                "text": "Execução em vários servidores",
                                "link": "/pt/3.x/several-servers"
                            },
                            {
                                "text": "Limitações conhecidas",
                                "link": "/pt/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Painel Admin & Automação",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Painel administrativo",
                                "link": "/pt/3.x/admin-panel"
                            },
                            {
                                "text": "Contas do painel",
                                "link": "/pt/3.x/panel-accounts"
                            },
                            {
                                "text": "API REST",
                                "link": "/pt/3.x/api"
                            },
                            {
                                "text": "Agentes de IA e MCP",
                                "link": "/pt/3.x/mcp"
                            },
                            {
                                "text": "Comandos Artisan e facade",
                                "link": "/pt/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Além do Laravel",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Extensão",
                                "link": "/pt/3.x/extending"
                            },
                            {
                                "text": "Sem Laravel",
                                "link": "/pt/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Editar esta página no GitHub"
            },
            "footer": {
                "message": "Lançado sob a Licença MIT.",
                "copyright": "Shieldon · Terry Lin (terryl.in/pt/blog)"
            }
        }
    },
    "it": {
        "label": "Italiano",
        "lang": "it",
        "link": "/it/",
        "description": "Firewall per applicazioni web in PHP, con integrazione di prima classe per Laravel.",
        "themeConfig": {
            "nav": [
                {
                    "text": "Per iniziare",
                    "link": "/it/3.x/installation"
                },
                {
                    "text": "Protezione",
                    "link": "/it/3.x/rule-components"
                },
                {
                    "text": "Operazioni",
                    "link": "/it/3.x/edge-firewalls"
                },
                {
                    "text": "Pannello Admin e API",
                    "link": "/it/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Indice della documentazione",
                            "link": "/it/3.x/"
                        },
                        {
                            "text": "Aggiornamento dalla 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Changelog",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/it/3.x/": [
                    {
                        "text": "Per iniziare",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Panoramica",
                                "link": "/it/3.x/"
                            },
                            {
                                "text": "Installazione",
                                "link": "/it/3.x/installation"
                            },
                            {
                                "text": "Come funziona",
                                "link": "/it/3.x/how-it-works"
                            },
                            {
                                "text": "Configurazione",
                                "link": "/it/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Protezione",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Componenti delle regole",
                                "link": "/it/3.x/rule-components"
                            },
                            {
                                "text": "Honeypot",
                                "link": "/it/3.x/honeypot"
                            },
                            {
                                "text": "Sonde degli scanner",
                                "link": "/it/3.x/scanner-probes"
                            },
                            {
                                "text": "Ban cross-site",
                                "link": "/it/3.x/cross-site-bans"
                            },
                            {
                                "text": "Il cookie JavaScript",
                                "link": "/it/3.x/javascript-cookie"
                            },
                            {
                                "text": "Driver CAPTCHA",
                                "link": "/it/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Operazioni",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Avvisi",
                                "link": "/it/3.x/alerts"
                            },
                            {
                                "text": "Firewall edge",
                                "link": "/it/3.x/edge-firewalls"
                            },
                            {
                                "text": "Blocco con fail2ban",
                                "link": "/it/3.x/fail2ban"
                            },
                            {
                                "text": "Esecuzione su più server",
                                "link": "/it/3.x/several-servers"
                            },
                            {
                                "text": "Limitazioni note",
                                "link": "/it/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Pannello Admin e Automazione",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Pannello di amministrazione",
                                "link": "/it/3.x/admin-panel"
                            },
                            {
                                "text": "Account del pannello",
                                "link": "/it/3.x/panel-accounts"
                            },
                            {
                                "text": "API REST",
                                "link": "/it/3.x/api"
                            },
                            {
                                "text": "Agenti IA e MCP",
                                "link": "/it/3.x/mcp"
                            },
                            {
                                "text": "Comandi Artisan e facade",
                                "link": "/it/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Oltre Laravel",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Estensione",
                                "link": "/it/3.x/extending"
                            },
                            {
                                "text": "Senza Laravel",
                                "link": "/it/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Modifica questa pagina su GitHub"
            },
            "footer": {
                "message": "Rilasciato sotto licenza MIT.",
                "copyright": "Shieldon · Terry Lin (terryl.in/it/blog)"
            }
        }
    },
    "ru": {
        "label": "Русский",
        "lang": "ru",
        "link": "/ru/",
        "description": "Веб-файрвол уровня приложений для PHP с первоклассной интеграцией для Laravel.",
        "themeConfig": {
            "nav": [
                {
                    "text": "Начало работы",
                    "link": "/ru/3.x/installation"
                },
                {
                    "text": "Защита",
                    "link": "/ru/3.x/rule-components"
                },
                {
                    "text": "Эксплуатация",
                    "link": "/ru/3.x/edge-firewalls"
                },
                {
                    "text": "Панель администратора и API",
                    "link": "/ru/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Содержание документации",
                            "link": "/ru/3.x/"
                        },
                        {
                            "text": "Обновление с 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Список изменений",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/ru/3.x/": [
                    {
                        "text": "Начало работы",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Обзор",
                                "link": "/ru/3.x/"
                            },
                            {
                                "text": "Установка",
                                "link": "/ru/3.x/installation"
                            },
                            {
                                "text": "Принцип работы",
                                "link": "/ru/3.x/how-it-works"
                            },
                            {
                                "text": "Конфигурация",
                                "link": "/ru/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Защита",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Компоненты правил",
                                "link": "/ru/3.x/rule-components"
                            },
                            {
                                "text": "Honeypot",
                                "link": "/ru/3.x/honeypot"
                            },
                            {
                                "text": "Запросы сканеров",
                                "link": "/ru/3.x/scanner-probes"
                            },
                            {
                                "text": "Межсайтовые блокировки",
                                "link": "/ru/3.x/cross-site-bans"
                            },
                            {
                                "text": "JavaScript-cookie",
                                "link": "/ru/3.x/javascript-cookie"
                            },
                            {
                                "text": "Драйверы CAPTCHA",
                                "link": "/ru/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Эксплуатация",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Уведомления",
                                "link": "/ru/3.x/alerts"
                            },
                            {
                                "text": "Периферийные файрволы",
                                "link": "/ru/3.x/edge-firewalls"
                            },
                            {
                                "text": "Блокировка через fail2ban",
                                "link": "/ru/3.x/fail2ban"
                            },
                            {
                                "text": "Работа на нескольких серверах",
                                "link": "/ru/3.x/several-servers"
                            },
                            {
                                "text": "Известные ограничения",
                                "link": "/ru/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Панель администратора и автоматизация",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Панель администратора",
                                "link": "/ru/3.x/admin-panel"
                            },
                            {
                                "text": "Учётные записи панели",
                                "link": "/ru/3.x/panel-accounts"
                            },
                            {
                                "text": "REST API",
                                "link": "/ru/3.x/api"
                            },
                            {
                                "text": "ИИ-агенты и MCP",
                                "link": "/ru/3.x/mcp"
                            },
                            {
                                "text": "Команды Artisan и фасад",
                                "link": "/ru/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Вне Laravel",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Расширение",
                                "link": "/ru/3.x/extending"
                            },
                            {
                                "text": "Без Laravel",
                                "link": "/ru/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Редактировать эту страницу на GitHub"
            },
            "footer": {
                "message": "Распространяется под лицензией MIT.",
                "copyright": "Shieldon · Terry Lin (terryl.in/ru/blog)"
            }
        }
    },
    "tr": {
        "label": "Türkçe",
        "lang": "tr",
        "link": "/tr/",
        "description": "Birinci sınıf Laravel entegrasyonuna sahip, PHP için web uygulama güvenlik duvarı.",
        "themeConfig": {
            "nav": [
                {
                    "text": "Başlarken",
                    "link": "/tr/3.x/installation"
                },
                {
                    "text": "Koruma",
                    "link": "/tr/3.x/rule-components"
                },
                {
                    "text": "Operasyonlar",
                    "link": "/tr/3.x/edge-firewalls"
                },
                {
                    "text": "Yönetim Paneli ve API",
                    "link": "/tr/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Dokümantasyon Dizini",
                            "link": "/tr/3.x/"
                        },
                        {
                            "text": "2.x'ten Yükseltme",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Değişiklik Günlüğü",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/tr/3.x/": [
                    {
                        "text": "Başlarken",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Genel Bakış",
                                "link": "/tr/3.x/"
                            },
                            {
                                "text": "Kurulum",
                                "link": "/tr/3.x/installation"
                            },
                            {
                                "text": "Nasıl çalışır",
                                "link": "/tr/3.x/how-it-works"
                            },
                            {
                                "text": "Yapılandırma",
                                "link": "/tr/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Koruma",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Kural bileşenleri",
                                "link": "/tr/3.x/rule-components"
                            },
                            {
                                "text": "Bal Küpü (Honeypot)",
                                "link": "/tr/3.x/honeypot"
                            },
                            {
                                "text": "Tarayıcı yoklamaları",
                                "link": "/tr/3.x/scanner-probes"
                            },
                            {
                                "text": "Siteler arası engellemeler",
                                "link": "/tr/3.x/cross-site-bans"
                            },
                            {
                                "text": "JavaScript çerezi",
                                "link": "/tr/3.x/javascript-cookie"
                            },
                            {
                                "text": "CAPTCHA sürücüleri",
                                "link": "/tr/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Operasyonlar",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Uyarılar",
                                "link": "/tr/3.x/alerts"
                            },
                            {
                                "text": "Uç güvenlik duvarları",
                                "link": "/tr/3.x/edge-firewalls"
                            },
                            {
                                "text": "fail2ban ile engelleme",
                                "link": "/tr/3.x/fail2ban"
                            },
                            {
                                "text": "Birden fazla sunucuda çalıştırma",
                                "link": "/tr/3.x/several-servers"
                            },
                            {
                                "text": "Bilinen sınırlamalar",
                                "link": "/tr/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Yönetim Paneli ve Otomasyon",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Yönetim paneli",
                                "link": "/tr/3.x/admin-panel"
                            },
                            {
                                "text": "Panel hesapları",
                                "link": "/tr/3.x/panel-accounts"
                            },
                            {
                                "text": "REST API",
                                "link": "/tr/3.x/api"
                            },
                            {
                                "text": "Yapay zeka ajanları ve MCP",
                                "link": "/tr/3.x/mcp"
                            },
                            {
                                "text": "Artisan komutları ve facade",
                                "link": "/tr/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Laravel Dışında",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Genişletme",
                                "link": "/tr/3.x/extending"
                            },
                            {
                                "text": "Laravel Olmadan",
                                "link": "/tr/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Bu sayfayı GitHub'da düzenle"
            },
            "footer": {
                "message": "MIT Lisansı altında yayımlanmıştır.",
                "copyright": "Shieldon · Terry Lin (terryl.in/tr/blog)"
            }
        }
    },
    "vi": {
        "label": "Tiếng Việt",
        "lang": "vi",
        "link": "/vi/",
        "description": "Tường lửa ứng dụng web cho PHP, tích hợp tối ưu cho Laravel.",
        "themeConfig": {
            "nav": [
                {
                    "text": "Bắt đầu",
                    "link": "/vi/3.x/installation"
                },
                {
                    "text": "Bảo vệ",
                    "link": "/vi/3.x/rule-components"
                },
                {
                    "text": "Vận hành",
                    "link": "/vi/3.x/edge-firewalls"
                },
                {
                    "text": "Bảng quản trị & API",
                    "link": "/vi/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Mục lục tài liệu",
                            "link": "/vi/3.x/"
                        },
                        {
                            "text": "Nâng cấp từ 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Nhật ký thay đổi",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/vi/3.x/": [
                    {
                        "text": "Bắt đầu",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Tổng quan",
                                "link": "/vi/3.x/"
                            },
                            {
                                "text": "Cài đặt",
                                "link": "/vi/3.x/installation"
                            },
                            {
                                "text": "Cách hoạt động",
                                "link": "/vi/3.x/how-it-works"
                            },
                            {
                                "text": "Cấu hình",
                                "link": "/vi/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Bảo vệ",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Thành phần quy tắc",
                                "link": "/vi/3.x/rule-components"
                            },
                            {
                                "text": "Honeypot",
                                "link": "/vi/3.x/honeypot"
                            },
                            {
                                "text": "Thăm dò trình quét",
                                "link": "/vi/3.x/scanner-probes"
                            },
                            {
                                "text": "Cấm liên trang",
                                "link": "/vi/3.x/cross-site-bans"
                            },
                            {
                                "text": "Cookie JavaScript",
                                "link": "/vi/3.x/javascript-cookie"
                            },
                            {
                                "text": "Trình điều khiển CAPTCHA",
                                "link": "/vi/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Vận hành",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Cảnh báo",
                                "link": "/vi/3.x/alerts"
                            },
                            {
                                "text": "Tường lửa biên",
                                "link": "/vi/3.x/edge-firewalls"
                            },
                            {
                                "text": "Chặn bằng fail2ban",
                                "link": "/vi/3.x/fail2ban"
                            },
                            {
                                "text": "Chạy trên nhiều máy chủ",
                                "link": "/vi/3.x/several-servers"
                            },
                            {
                                "text": "Giới hạn đã biết",
                                "link": "/vi/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Bảng quản trị & Tự động hóa",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Bảng quản trị",
                                "link": "/vi/3.x/admin-panel"
                            },
                            {
                                "text": "Tài khoản bảng quản trị",
                                "link": "/vi/3.x/panel-accounts"
                            },
                            {
                                "text": "REST API",
                                "link": "/vi/3.x/api"
                            },
                            {
                                "text": "Tác nhân AI và MCP",
                                "link": "/vi/3.x/mcp"
                            },
                            {
                                "text": "Lệnh Artisan & Facade",
                                "link": "/vi/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Ngoài Laravel",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Mở rộng",
                                "link": "/vi/3.x/extending"
                            },
                            {
                                "text": "Không dùng Laravel",
                                "link": "/vi/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Chỉnh sửa trang này trên GitHub"
            },
            "footer": {
                "message": "Phát hành theo Giấy phép MIT.",
                "copyright": "Shieldon · Terry Lin (terryl.in/vi/blog)"
            }
        }
    },
    "id": {
        "label": "Bahasa Indonesia",
        "lang": "id",
        "link": "/id/",
        "description": "Firewall aplikasi web untuk PHP, dengan integrasi Laravel kelas satu.",
        "themeConfig": {
            "nav": [
                {
                    "text": "Memulai",
                    "link": "/id/3.x/installation"
                },
                {
                    "text": "Perlindungan",
                    "link": "/id/3.x/rule-components"
                },
                {
                    "text": "Operasi",
                    "link": "/id/3.x/edge-firewalls"
                },
                {
                    "text": "Panel Admin & API",
                    "link": "/id/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "Indeks Dokumentasi",
                            "link": "/id/3.x/"
                        },
                        {
                            "text": "Upgrade dari 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "Catatan Perubahan",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/id/3.x/": [
                    {
                        "text": "Memulai",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "Ringkasan",
                                "link": "/id/3.x/"
                            },
                            {
                                "text": "Instalasi",
                                "link": "/id/3.x/installation"
                            },
                            {
                                "text": "Cara kerja",
                                "link": "/id/3.x/how-it-works"
                            },
                            {
                                "text": "Konfigurasi",
                                "link": "/id/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "Perlindungan",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Komponen aturan",
                                "link": "/id/3.x/rule-components"
                            },
                            {
                                "text": "Honeypot",
                                "link": "/id/3.x/honeypot"
                            },
                            {
                                "text": "Probe pemindai",
                                "link": "/id/3.x/scanner-probes"
                            },
                            {
                                "text": "Pemblokiran lintas situs",
                                "link": "/id/3.x/cross-site-bans"
                            },
                            {
                                "text": "Cookie JavaScript",
                                "link": "/id/3.x/javascript-cookie"
                            },
                            {
                                "text": "Driver CAPTCHA",
                                "link": "/id/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "Operasi",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Peringatan",
                                "link": "/id/3.x/alerts"
                            },
                            {
                                "text": "Firewall edge",
                                "link": "/id/3.x/edge-firewalls"
                            },
                            {
                                "text": "Pemblokiran dengan fail2ban",
                                "link": "/id/3.x/fail2ban"
                            },
                            {
                                "text": "Berjalan di beberapa server",
                                "link": "/id/3.x/several-servers"
                            },
                            {
                                "text": "Batasan yang diketahui",
                                "link": "/id/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "Panel Admin & Otomatisasi",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Panel admin",
                                "link": "/id/3.x/admin-panel"
                            },
                            {
                                "text": "Akun panel",
                                "link": "/id/3.x/panel-accounts"
                            },
                            {
                                "text": "REST API",
                                "link": "/id/3.x/api"
                            },
                            {
                                "text": "Agen AI dan MCP",
                                "link": "/id/3.x/mcp"
                            },
                            {
                                "text": "Perintah Artisan & facade",
                                "link": "/id/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "Di Luar Laravel",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "Ekstensi",
                                "link": "/id/3.x/extending"
                            },
                            {
                                "text": "Tanpa Laravel",
                                "link": "/id/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "Edit halaman ini di GitHub"
            },
            "footer": {
                "message": "Dirilis di bawah Lisensi MIT.",
                "copyright": "Shieldon · Terry Lin (terryl.in/id/blog)"
            }
        }
    },
    "ar": {
        "label": "العربية",
        "lang": "ar",
        "link": "/ar/",
        "description": "جدار حماية تطبيقات الويب لـ PHP، مع تكامل من الدرجة الأولى مع Laravel.",
        "themeConfig": {
            "nav": [
                {
                    "text": "البدء",
                    "link": "/ar/3.x/installation"
                },
                {
                    "text": "الحماية",
                    "link": "/ar/3.x/rule-components"
                },
                {
                    "text": "العمليات",
                    "link": "/ar/3.x/edge-firewalls"
                },
                {
                    "text": "لوحة التحكم وواجهة API",
                    "link": "/ar/3.x/admin-panel"
                },
                {
                    "text": "3.x",
                    "items": [
                        {
                            "text": "فهرس التوثيق",
                            "link": "/ar/3.x/"
                        },
                        {
                            "text": "الترقية من 2.x",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/UPGRADE.md"
                        },
                        {
                            "text": "سجل التغييرات",
                            "link": "https://github.com/terrylinooo/shieldon/blob/3.x/CHANGELOG.md"
                        }
                    ]
                }
            ],
            "sidebar": {
                "/ar/3.x/": [
                    {
                        "text": "البدء",
                        "collapsed": false,
                        "items": [
                            {
                                "text": "نظرة عامة",
                                "link": "/ar/3.x/"
                            },
                            {
                                "text": "التثبيت",
                                "link": "/ar/3.x/installation"
                            },
                            {
                                "text": "آلية العمل",
                                "link": "/ar/3.x/how-it-works"
                            },
                            {
                                "text": "الإعدادات",
                                "link": "/ar/3.x/configuration"
                            }
                        ]
                    },
                    {
                        "text": "الحماية",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "مكوّنات القواعد",
                                "link": "/ar/3.x/rule-components"
                            },
                            {
                                "text": "مصيدة Honeypot",
                                "link": "/ar/3.x/honeypot"
                            },
                            {
                                "text": "مسابر الفحص",
                                "link": "/ar/3.x/scanner-probes"
                            },
                            {
                                "text": "الحظر عبر المواقع",
                                "link": "/ar/3.x/cross-site-bans"
                            },
                            {
                                "text": "ملف تعريف الارتباط JavaScript",
                                "link": "/ar/3.x/javascript-cookie"
                            },
                            {
                                "text": "محركات CAPTCHA",
                                "link": "/ar/3.x/captcha"
                            }
                        ]
                    },
                    {
                        "text": "العمليات",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "التنبيهات",
                                "link": "/ar/3.x/alerts"
                            },
                            {
                                "text": "جدران الحماية الطرفية",
                                "link": "/ar/3.x/edge-firewalls"
                            },
                            {
                                "text": "الحظر باستخدام fail2ban",
                                "link": "/ar/3.x/fail2ban"
                            },
                            {
                                "text": "التشغيل على عدة خوادم",
                                "link": "/ar/3.x/several-servers"
                            },
                            {
                                "text": "القيود المعروفة",
                                "link": "/ar/3.x/known-limitations"
                            }
                        ]
                    },
                    {
                        "text": "لوحة التحكم والأتمتة",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "لوحة التحكم",
                                "link": "/ar/3.x/admin-panel"
                            },
                            {
                                "text": "حسابات لوحة التحكم",
                                "link": "/ar/3.x/panel-accounts"
                            },
                            {
                                "text": "واجهة REST API",
                                "link": "/ar/3.x/api"
                            },
                            {
                                "text": "وكلاء الذكاء الاصطناعي و MCP",
                                "link": "/ar/3.x/mcp"
                            },
                            {
                                "text": "أوامر Artisan والواجهة (Facade)",
                                "link": "/ar/3.x/artisan"
                            }
                        ]
                    },
                    {
                        "text": "ما وراء Laravel",
                        "collapsed": true,
                        "items": [
                            {
                                "text": "التوسيع",
                                "link": "/ar/3.x/extending"
                            },
                            {
                                "text": "بدون Laravel",
                                "link": "/ar/3.x/without-laravel"
                            }
                        ]
                    }
                ]
            },
            "editLink": {
                "pattern": "https://github.com/terrylinooo/shieldon/edit/3.x/docs/:path",
                "text": "عدّل هذه الصفحة على GitHub"
            },
            "footer": {
                "message": "صدر بموجب رخصة MIT.",
                "copyright": "Shieldon · Terry Lin (terryl.in/ar/blog)"
            }
        },
        "dir": "rtl"
    }
},
  themeConfig: {
    logo: '/logo.svg',
    siteTitle: false,
    search: {
      provider: 'local',
    },
    socialLinks: [
      { icon: 'github', link: 'https://github.com/terrylinooo/shieldon' },
      { icon: 'x', link: 'https://x.com/terrylinooo' },
    ],
  },
});
