<h1><img src="docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <strong>English</strong> ·
  <a href="readmes/README.zh-tw.md">繁體中文</a> ·
  <a href="readmes/README.zh-cn.md">简体中文</a> ·
  <a href="readmes/README.ja.md">日本語</a> ·
  <a href="readmes/README.ko.md">한국어</a> ·
  <a href="readmes/README.fr.md">Français</a> ·
  <a href="readmes/README.de.md">Deutsch</a> ·
  <a href="readmes/README.es.md">Español</a> ·
  <a href="readmes/README.pt.md">Português</a> ·
  <a href="readmes/README.it.md">Italiano</a> ·
  <a href="readmes/README.ru.md">Русский</a> ·
  <a href="readmes/README.tr.md">Türkçe</a> ·
  <a href="readmes/README.vi.md">Tiếng Việt</a> ·
  <a href="readmes/README.id.md">Bahasa Indonesia</a> ·
  <a href="readmes/README.ar.md">العربية</a>
</p>

A web application firewall for PHP, with first-class Laravel integration.

Shieldon looks at every request before your application does. It denies
addresses and crawlers you do not want, verifies search engines by DNS,
counts how fast and how strangely each client browses, and shows a CAPTCHA
to the ones that look like scripts. A visitor who solves it goes on
browsing; a script that keeps hammering can be banned for good. An admin
panel shows what was blocked and lets you change the rules and limits
without a deploy.

The decision logic is plain PHP (`Shieldon\Core`) with no framework
dependency, so it also runs in WordPress or any PHP application. Laravel
gets middleware, configuration, migrations, Artisan commands, events,
notifications, queued logging and the admin panel (`Shieldon\Laravel`).

![The Shieldon admin panel's dashboard: requests denied, challenged and queued in the last 7 days, blocked requests per day, the active rules and the setup.](docs/images/panel-dashboard.png)

## How it defends

![Shieldon's layers: requests pass the edge blocklist (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) which drops banned clients, then an optional server layer running fail2ban, then your PHP app's firewall middleware and inspection pipeline returning allow, deny 403, challenge CAPTCHA or queue 503; bans that expire stay in the app while permanent bans (by escalation, off by default) and manual bans are pushed to the edge and written to a log for fail2ban.](docs/images/layers.svg)

Every request runs through a pipeline of stages in your app. Rules decide
from what the request looks like, filters from how the client behaves. A
suspicious client gets a CAPTCHA and a temporary ban; one that keeps going
is banned for good, and permanent bans are pushed out to your edge
firewall, so the client is dropped before it reaches the server. On a
single server with no edge in front, [fail2ban](docs/3.x/fail2ban.md) can
drop them at the server's own firewall instead. See
[How it works](docs/3.x/how-it-works.md).

## Features

- **[Rules](docs/3.x/how-it-works.md#rules)**: IP allow and deny lists,
  stored bans, user agents, headers and reverse DNS.
- **[Trusted crawlers](docs/3.x/how-it-works.md#rules)**: Google, Bing
  and others verified by DNS; impostors are denied.
- **[Behaviour filters](docs/3.x/how-it-works.md#filters)**: request rates,
  a JavaScript cookie, the referer, sessions per client and visitors
  online.
- **[CAPTCHA](docs/3.x/captcha.md)**: an image, proof of work or a slider
  puzzle with no third party, or reCAPTCHA and Turnstile.
- **[Honeypot](docs/3.x/honeypot.md)**: decoy URLs hidden in your
  JavaScript ban the scanners that request them.
- **[Scanner probes](docs/3.x/scanner-probes.md)**: `/.env`,
  `/wp-login.php` and the other paths scanners try are denied, and a
  scanner that keeps trying is banned.
- **[Rule components](docs/3.x/rule-components.md)**: reorder and switch
  the stages, and build your own rules, in the panel.
- **[Edge firewalls](docs/3.x/edge-firewalls.md)**: permanent bans pushed
  to Cloudflare, AWS WAF, Google Cloud Armor or Azure WAF.
- **[Alerts](docs/3.x/alerts.md)**: mail, Slack, Discord and Telegram,
  with flood protection.
- **[Admin panel](docs/3.x/admin-panel.md)**: dashboard, rules, logs,
  settings, an audit log and a health check, with
  [accounts, roles and two-factor authentication](docs/3.x/panel-accounts.md).
- **[REST API](docs/3.x/api.md)** and **[MCP server](docs/3.x/mcp.md)**:
  scripts and AI agents work with API keys, with approvals and hard
  limits for agents.
- **[Several servers](docs/3.x/several-servers.md)**: shared stores, one
  scheduled sync, no per-server state.
- **[Without Laravel](docs/3.x/without-laravel.md)**: the same firewall in
  plain PHP or WordPress.

## Requirements

- PHP 8.2 or later.
- Laravel 12 or 13 for the Laravel integration (Laravel 13 needs PHP 8.3).
- A database (MySQL, MariaDB, PostgreSQL or SQLite) and a cache store
  every worker shares for the counters (Redis, Memcached or the database;
  the file store on a single server).
- The GD extension for the default image CAPTCHA.

[Installation](docs/3.x/installation.md#requirements) has the details.

## Quick start

Install the package, publish its files and create its tables:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Run the migration before you enable the middleware: the firewall reads
its tables on every request, and fails closed without them. Then protect
the whole site by appending the middleware to the `web` group in
`bootstrap/app.php`:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Behind a CDN or a load balancer, tell Shieldon first
(`SHIELDON_TRUSTED_PROXY_PRESET` for an edge such as Cloudflare, Laravel's
`TrustProxies` for a load balancer), or every visitor looks like the
proxy's address and the proxy itself gets banned; see
[Installation](docs/3.x/installation.md#behind-a-cdn-or-a-load-balancer).

Run a queue worker, since blocked requests are logged by queued jobs:

```bash
php artisan queue:work
```

and schedule the clean-up in `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Create the first admin panel account, check the setup, and sign in at
`/shieldon/login`:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

[Installation](docs/3.x/installation.md) covers each step in full.

## Documentation

The [documentation index](docs/3.x/README.md) describes each document and
lists the design documents for contributors.

- **Getting started:** [Installation](docs/3.x/installation.md),
  [How it works](docs/3.x/how-it-works.md),
  [Configuration](docs/3.x/configuration.md).
- **Protection:** [Rule components](docs/3.x/rule-components.md),
  [Honeypot](docs/3.x/honeypot.md),
  [Scanner probes](docs/3.x/scanner-probes.md),
  [Ban requests made for other sites](docs/3.x/cross-site-bans.md),
  [The JavaScript cookie](docs/3.x/javascript-cookie.md),
  [CAPTCHA drivers](docs/3.x/captcha.md).
- **Operations:** [Alerts](docs/3.x/alerts.md),
  [Edge firewalls](docs/3.x/edge-firewalls.md),
  [Blocking on the server with fail2ban](docs/3.x/fail2ban.md),
  [Running on several servers](docs/3.x/several-servers.md),
  [Known limitations](docs/3.x/known-limitations.md).
- **The admin panel and automation:** [Admin panel](docs/3.x/admin-panel.md),
  [Panel accounts](docs/3.x/panel-accounts.md),
  [REST API](docs/3.x/api.md), [AI agents and MCP](docs/3.x/mcp.md),
  [Artisan commands and the facade](docs/3.x/artisan.md).
- **Beyond Laravel:** [Extending](docs/3.x/extending.md),
  [Without Laravel](docs/3.x/without-laravel.md).

## Upgrading from 2.x

3.0 is a rewrite. [UPGRADE.md](UPGRADE.md) lists what changed and how to
move a 2.x setup, starting with `php artisan shieldon:migrate-config`.
[CHANGELOG.md](CHANGELOG.md) lists the changes per release.

## Author

Created by **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (English)](https://terryl.in/en/blog) · [X (@terrylinooo)](https://x.com/terrylinooo)

## License

MIT. See [LICENSE](LICENSE).
