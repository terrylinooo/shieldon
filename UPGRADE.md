# Upgrading from 2.x to 3.0

3.0 is a rewrite, not an update: the `Shieldon\Firewall` classes, the
`config.json` panel and the framework middlewares of 2.x are gone. The
firewall does the same job, so most of a 2.x setup carries over, but it is
set up again rather than upgraded in place. Plan for a deploy that changes
code, configuration and the database together.

## Requirements

- PHP 8.2 or later (2.x ran on PHP 7.1).
- For the Laravel integration, Laravel 12 or 13 (13 needs PHP 8.3).
- A database Laravel supports, for the rules, logs and settings, and a
  cache store shared by every worker (Redis, Memcached, database), for
  the counters.
- The GD extension for the default image CAPTCHA, or keys for reCAPTCHA or
  Turnstile.

## Steps for a Laravel app

1. Remove the code that set up 2.x: whatever built a
   `Shieldon\Firewall\Firewall` and called `run()` (a middleware, a service
   provider, a bootstrap file), the route to `Shieldon\Firewall\Panel`, and
   the directory or tables 2.x wrote its data to. Keep a copy of its
   `config.json` for step 3.

2. Require 3.x and publish its files:

   ```bash
   composer require shieldon/shieldon:^3.0
   php artisan shieldon:install
   php artisan migrate
   ```

   Run the migration **before** adding the middleware. The default stages
   read the rules table on every request, so without the tables, or while
   the database is down, requests fail instead of going through unchecked.

3. Convert the 2.x `config.json`:

   ```bash
   php artisan shieldon:migrate-config path/to/2.x/config.json --dry-run
   php artisan shieldon:migrate-config path/to/2.x/config.json
   ```

   The command stores what maps to a 3.x setting (filter limits, the IP
   lists, strict modes, escalation, the CAPTCHA driver, whether pages show
   the reason) and lists what to do by hand: stages to add to or remove from
   `shieldon.stages`, options that are static in `config/shieldon.php`,
   keys to put in `.env`, and features that were not ported. It copies no
   password, API key or webhook URL. The stored settings replace the values
   in `config/shieldon.php` until you reset them in the admin panel. What
   the file turns off is stored off, so running the command again after
   editing the file updates the stored values. reCAPTCHA is stored only
   once its keys are in `.env`; until then the command stores the rest and
   says so.

4. Add the middleware (see [Installation](docs/3.x/installation.md#protect-your-routes))
   and run `php artisan shieldon:doctor`.

5. Schedule `php artisan shieldon:prune` daily (`->onOneServer()` when
   there are several servers) and run a queue worker: logs and
   notifications are queued. On several servers behind a load balancer,
   share the database and the cache store, and use one `APP_KEY`: see
   [docs/3.x/several-servers.md](docs/3.x/several-servers.md).

6. Optional: push the permanent bans to an edge firewall (Cloudflare, AWS
   WAF, Google Cloud Armor, Azure WAF) and read the client IP behind it.
   Set `SHIELDON_EDGE_DRIVERS` and the provider's keys in `.env` (the
   `edge` section of `config/shieldon.php` lists them; the migration of
   step 2 created its `shieldon_edge_syncs` and `shieldon_edge_entries`
   tables), run `php artisan shieldon:doctor --edge`, then schedule
   `php artisan shieldon:edge-sync` (`->onOneServer()`). Behind an edge, set
   `SHIELDON_TRUSTED_PROXY_PRESET` so Shieldon bans the client, not the
   edge, and schedule `php artisan shieldon:edge-ranges` weekly
   (`->onOneServer()`). See [docs/3.x/edge-firewalls.md](docs/3.x/edge-firewalls.md).

7. Create the first admin panel account, an Owner, with
   `php artisan shieldon:admin create` and sign in at `/shieldon/login`.
   2.x kept one user name and password in `config.json`; 3.x has accounts
   with roles, permissions and an optional second factor (see
   [Panel accounts](docs/3.x/panel-accounts.md)). To let your app's users in instead, set
   `SHIELDON_PANEL_AUTH=gate` and define the `viewShieldon` gate.
   Changes made in the panel, and every sign-in, are kept in an audit log
   (`shieldon_audit`, created by the same migrations) for
   `shieldon.audit.retention_days`; the scheduled `shieldon:prune`
   deletes older entries.

## What changed

| 2.x | 3.x |
|---|---|
| `config.json`, edited in the 2.x panel | `config/shieldon.php` for static options; the settings table for the options the panel edits |
| `daemon` | `shieldon.enabled` (`SHIELDON_ENABLED`) |
| `components.*.enable` | Add or remove the rule class in `shieldon.stages` |
| `components.header.strict_mode` | `rules.header.require` = `['Accept', 'Accept-Language', 'Accept-Encoding']`. 2.x let a request with a Referer through without them; 3.x does not |
| `components.user_agent.strict_mode` | `rules.user_agent.deny_empty` |
| `components.rdns.strict_mode` | `rules.rdns.require_hostname` and `rules.rdns.require_forward_match` |
| `components.trusted_bot.strict_mode` | Always on: a crawler is verified by reverse and forward DNS |
| `ip_manager` (per URL prefix) | `rules.ip.allow` and `rules.ip.deny`, for the whole site. Put URL-specific rules in route middleware |
| `filters.frequency` | `filters.frequency.per_second` … `per_day`; `null` turns one limit off |
| `filters.cookie`, `filters.referer` | The same filters, with a limit and a window. `time_buffer` is gone |
| `filters.cookie.config.cookie_domain` | Gone: the cookie is set for the host that serves the page |
| `filters.session` (sessions per IP) | `Filters\MultiSessionFilter` |
| `online_session_limit` | `Filters\SessionLimitFilter`; `unique_only` is gone |
| `events.failed_attempts_in_a_row.data_circle`, `record_attempt` | `bans.escalation.*` |
| `captcha_modules` | `captcha.driver`. `shieldon:migrate-config` sets `image`, `recaptcha` or `recaptcha_v3` from the 2.x modules; `turnstile` and the new `pow` and `slider` are yours to choose afterwards |
| `dialog_ui` | Publish the Blade views (`--tag=shieldon-views`) |
| `dialog_info_disclosure.reason_code` | `pages.show_reason` |
| `messengers` | Laravel Notifications: `notifications.routes` (mail, Slack and Discord webhooks, a Telegram bot, or any channel with a `FirewallAlert` subclass); `php artisan shieldon:alert-test` checks them |
| `ip_variable_source` | Laravel's `TrustProxies` middleware, or `shieldon.trusted_proxies.preset` behind Cloudflare, CloudFront, Google's load balancer or Azure Front Door; in Core, `VisitorFactory`'s trusted proxies or `VisitorFactory::forEdge()` |
| `excluded_urls` | Leave the `shieldon` middleware off those routes |
| `loggers.action` | The `shieldon_logs` table, written by a queued job |
| `cronjob.reset_circle` | Counters expire on their own; `shieldon:prune` deletes expired rules and old logs |
| `driver_type`, `drivers` | The app's database (`shieldon.database`) and cache (`shieldon.counters`) |
| `channel_id` (several sites in one store) | Gone: give each site its own tables (`shieldon.database.tables`) and cache store or cache prefix |

## Not ported

- The XSS input filter, the CSRF check and HTTP basic authentication
  (`www_authenticate`): use Blade escaping and validation, Laravel's `web`
  middleware, and `auth.basic`.
- The iptables / ip6tables bridge. Permanent bans can be pushed to an
  edge firewall instead (`shieldon:edge-sync`); a system layer
  (nftables) is planned.
- Messenger modules without a built-in route (LINE Notify, Rocket.Chat):
  send them through a community notification channel and a
  `FirewallAlert` subclass. Slack, Discord and Telegram are built in, in
  Laravel and outside it (`Shieldon\Core\Alerts`, see
  [Without Laravel](docs/3.x/without-laravel.md#alerts)).
- Integrations for other frameworks. Outside Laravel, use `Shieldon\Core`
  directly (see [Without Laravel](docs/3.x/without-laravel.md)).
- 2.x data: the rule table, logs and counters are not imported. Bans start
  empty; ban addresses again with `php artisan shieldon:ban` if you need
  them.

## Behaviour to know about

- Slack alerts are Block Kit blocks in plain text, the same payload as
  Core's `SlackWebhookSender`: the subject is a header block and the
  details a section, with no bold `mrkdwn` text as in 2.x. Adjust
  anything that parses the old messages.
- Alerts are throttled: one of each kind per 10 minutes, then one
  summary of the rest at the end of the window. 2.x sent one message per
  ban. Set `shieldon.notifications.throttle.window` to `null` or `0`
  (`SHIELDON_NOTIFY_THROTTLE_WINDOW=0`) to send every one.
- IPv6 clients are counted per `/64` network (`shieldon.ipv6_prefix`), not
  per address. Bans are still per address.
- A challenged visitor is banned for `bans.temporary_seconds` (an hour by
  default) and sees the CAPTCHA on every request until they solve it or the
  ban ends. Solving it also starts their filter counts over.
- Escalation to a permanent ban (`bans.escalation.enabled`) is off in
  `config/shieldon.php`, as it was in the 2.x Kernel. The `config.json`
  2.x shipped turned it on (`data_circle.enable`), so on a site that used
  the 2.x panel it was usually on, and `shieldon:migrate-config` keeps it
  on, with a note. Read its note in `config/shieldon.php` before keeping it.
- Pages and JSON answers show no reason code unless `pages.show_reason` is
  on, and send `Retry-After` when the block ends.

## From a 3.0 development build

- The panel now asks for a login of its own by default
  (`shieldon.panel.auth = "shieldon"`): run the migrations (the new
  `shieldon_users` table; publish the new migration or copy it from the
  package's `database/migrations`), then create an Owner with
  `php artisan shieldon:admin create`. Until one exists the login page
  says how. If your app's users signed in through the `viewShieldon`
  gate, set `SHIELDON_PANEL_AUTH=gate` to keep that; a published
  `config/shieldon.php` needs the new `panel.auth` and
  `panel.session_minutes` keys only to change their defaults.
- If you added your app's `auth` middleware to `shieldon.panel.middleware`
  (the earlier config comment suggested it), remove it and keep `web`:
  in the default "shieldon" mode it sends everyone to your app's login
  before the panel's own, and an app without a login route fails. Keep
  it only with `SHIELDON_PANEL_AUTH=gate`, where it sends guests to your
  app's login page. `shieldon:doctor` warns about it.
- The panel no longer opens in the local environment without the gate:
  no environment or mode lets a visitor in unsigned. In gate mode an
  undefined `viewShieldon` refuses everyone, and `shieldon:doctor` says so.

- The edge options (`shieldon.edge.drivers`, `dry_run`, `max_entries`,
  `never_block`, `skip_trusted_bots`, `sync_on_change` and the fields of
  each provider) are now run-time settings, edited on the panel's Edge
  firewalls page. Like every setting, their values in
  `config/shieldon.php` and `.env` are checked on every request: a
  malformed `never_block` address or a `max_entries` that is not a
  number from 1 to 1,000,000 now fails each request through the
  middleware, as a malformed `rules.ip.allow` does, instead of only the
  sync. `php artisan shieldon:doctor` names it. A list given to
  `drivers` must hold strings only.
- Credentials saved on the Edge firewalls page are encrypted with
  `APP_KEY`. If you rotate the key, list the old one in
  `APP_PREVIOUS_KEYS` (Laravel 11 and later) until you have entered them
  again; otherwise those providers stop syncing with "stored encrypted
  with another key" and `shieldon:doctor` lists the settings to enter
  again. Credentials kept in `.env` are not affected.

- `shieldon.trusted_proxies.ranges_path` is gone. `shieldon:edge-ranges`
  now stores the refreshed edge ranges in the database (the
  `shieldon_files` table, which the migrations already create), where
  every server reads the same copy, and the firewall no longer reads
  files from `storage/app/shieldon/edge-ranges`. Until the next refresh it
  uses the ranges Shieldon ships, which are as new as the release. To
  move over: remove `ranges_path` from your published
  `config/shieldon.php`, run `php artisan shieldon:edge-ranges` once (with
  `--file` for Azure), schedule it with
  `->weekly()->onOneServer()`, and delete the old directory.
  `shieldon:doctor` warns while `ranges_path` is still set. `--path`
  still writes a file, for plain PHP (`EdgeRanges::load()`) and for the
  shipped data.
