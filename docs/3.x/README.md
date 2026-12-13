# Shieldon 3.x documentation

The guides for installing, configuring and running Shieldon 3.x, a web
application firewall for PHP with first-class Laravel integration. Start
with [Installation](installation.md) and [How it works](how-it-works.md);
the rest can be read in any order. The project's front page is the
[README](../../README.md).

The guides below are for people who install and run Shieldon; their
file names are lowercase. The design documents for contributors live
apart, in [design/](#for-contributors), with uppercase names. A guide
longer than 400 lines opens with a list of its sections.

## Getting started

| Document | What it covers |
|---|---|
| [Installation](installation.md) | Requirements, the package, migrations, the middleware, the client's address behind a CDN or load balancer, the queue worker, the scheduled clean-up, the first panel account, updating Shieldon (3.x). |
| [How it works](how-it-works.md) | The terms, the layers, the inspection pipeline, verdicts, rules, filters and bans. |
| [Configuration](configuration.md) | The sections of `config/shieldon.php`, run-time settings, and the visitor-facing pages and their translations. |

## Protection

| Document | What it covers |
|---|---|
| [Rule components](rule-components.md) | Ordering and switching the stages in the panel, the order check, components built without code, trying a request. |
| [Honeypot](honeypot.md) | Decoy URLs hidden in your JavaScript that ban whoever requests one. |
| [Scanner probes](scanner-probes.md) | Denying the paths vulnerability scanners try, and banning those who keep trying. |
| [Ban requests made for other sites](cross-site-bans.md) | Why a request a browser made for another site is not banned by default, and the switch that bans it. |
| [The JavaScript cookie](javascript-cookie.md) | Challenging clients that run no JavaScript, and keeping AJAX and API clients working. |
| [CAPTCHA drivers](captcha.md) | Image, proof of work, slider puzzle, reCAPTCHA and Turnstile: what each proves and costs. |

## Operations

| Document | What it covers |
|---|---|
| [Alerts](alerts.md) | Ban alerts by mail, Slack, Discord and Telegram, and the flood protection. |
| [Edge firewalls](edge-firewalls.md) | Pushing permanent bans to Cloudflare, AWS WAF, Google Cloud Armor or Azure WAF, and reading the client's address behind an edge. |
| [Blocking on the server with fail2ban](fail2ban.md) | Dropping banned addresses on a single server reached directly. |
| [Running on several servers](several-servers.md) | What state lives where and what every server must share. |
| [Known limitations](known-limitations.md) | Trade-offs to know about. |

## The admin panel and automation

| Document | What it covers |
|---|---|
| [Admin panel](admin-panel.md) | The panel's pages, the audit log, the System page and your own logo. |
| [Panel accounts](panel-accounts.md) | Accounts, roles and permissions, two-factor authentication, and letting your app's users in instead. |
| [REST API](api.md) | API keys, endpoints, errors, limits and the OpenAPI document. |
| [openapi.json](openapi.json) | The REST API's OpenAPI 3.1 document, kept in step with the code by a test. |
| [AI agents and MCP](mcp.md) | The MCP server, its tools, approvals and hard limits, and connecting a client. |
| [Artisan commands and the facade](artisan.md) | Every command, the `Shieldon` facade and the events. |

## Beyond Laravel

| Document | What it covers |
|---|---|
| [Extending](extending.md) | Stages, CAPTCHA drivers and settings of your own. |
| [Without Laravel](without-laravel.md) | Plain PHP and WordPress: the front controller, honeypot, probes, alerts and edge sync. |

## Upgrading

[UPGRADE.md](../../UPGRADE.md) lists what changed from 2.x and how to move
a 2.x setup; [CHANGELOG.md](../../CHANGELOG.md) lists the changes per
release.

## For contributors

The documents in `design/` are the design contracts that code and
reviews are judged against. Users do not need them.

| Document | What it covers |
|---|---|
| [ARCHITECTURE.md](design/ARCHITECTURE.md) | Goals, layers, request flow, patterns, directory layout, security and performance baselines, testing. |
| [EDGE.md](design/EDGE.md) | The design of the edge firewall sync and how each driver talks to its provider. |
| [ROADMAP.md](design/ROADMAP.md) | What was built in each phase, and what comes next. |
