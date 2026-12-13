# Admin panel

[All documentation](README.md)

The admin panel shows what Shieldon blocked and lets you change the rules,
limits and edge firewalls without a deploy. This page is a tour of its
pages, then covers the audit log, the System page and your own logo.
Signing in, accounts, roles and two-factor authentication are in
[Panel accounts](panel-accounts.md).

## Where it is

The panel lives at `/shieldon` (`shieldon.panel.path`,
`SHIELDON_PANEL_PATH`), on the app's own host unless
`shieldon.panel.domain` names another. Nothing in the panel opens without
signing in, in any environment.

- Its JSON API runs under `shieldon.panel.middleware` (`web`), so it uses
  your session and checks the CSRF token. That middleware must start a
  session and check the CSRF token, as `web` does: without the token
  check another site could ban addresses in your name.
- Every panel response forbids being shown in a frame
  (`X-Frame-Options` and CSP `frame-ancestors`).
- `shieldon.panel.path` must not be empty (the panel would take the app's
  home page); set `shieldon.panel.enabled` (`SHIELDON_PANEL_ENABLED`) to
  false to turn the panel off. With cached routes, run
  `php artisan route:cache` again after turning it on or off.
- The panel's built files are published by `shieldon:install`; republish
  them after every upgrade (see
  [Installation](installation.md#after-updating-shieldon-3x)).

The panel has one light design; it stays light on a system set to dark.

## The pages

| Page | Permission | What it shows |
|---|---|---|
| Dashboard | `dashboard:view` | Requests denied, challenged and queued over the last `panel.dashboard_days` days (7; 1 to 90), blocked requests per day, the active rules, the setup and the edge firewalls' last sync. |
| Rules | `rules:view` | The stored allows and bans, with where each ban stands at the edge; add, change and lift them. |
| Logs | `logs:view` | The requests the firewall stopped, filtered by IP address, action, reason and time. |
| [Rule components](rule-components.md) | `components:view` | The inspection stages in order, their options and switches, the components built in the panel, and a dry run. |
| [Edge firewalls](edge-firewalls.md#the-edge-firewalls-page) | `edge:view` | The providers, their settings and last sync, the addresses each holds, and the edge networks' ranges. |
| [Settings](configuration.md#run-time-settings) | `settings:view` | The run-time settings and your own logo. |
| [System](#system-page) | `system:view` | How the install is set up and whether it is healthy. |
| [Users](panel-accounts.md) | `users:view` | The panel's accounts, their roles and permissions. |
| [Audit log](#audit-log) | `audit:view` | Who changed what. |
| [Approvals](mcp.md#approvals) | `approvals:view` | What AI agents asked to change. |
| [API keys](api.md#keys) | `api_keys:view` | The keys for the REST API and the MCP server. |

![The Shieldon admin panel's dashboard: requests denied, challenged and queued in the last 7 days, blocked requests per day, the active rules and the setup.](../images/panel-dashboard.png)

![The Rules page: add an allow or a ban for an IP address, and the stored rules with where each ban stands at the edge.](../images/panel-rules.png)

![The Logs page: filters by IP address, action, reason and time, and the requests the firewall stopped.](../images/panel-logs.png)

The server checks the permission on every API call; the panel only hides
what an account may not use.

## The account menu

The account you are signed in with sits at the foot of the menu: its
button opens a menu with your **Account** (password and two-factor
authentication), the **API keys** (with `api_keys:view`), the language
(English, 繁體中文, 简体中文, 日本語, 한국어, Français, Deutsch, Español, Português (Brasil), Italiano, Русский, Türkçe, Tiếng Việt, Bahasa Indonesia, or العربية with right-to-left layout; the app's locale until you pick
one, which this browser remembers) and **Sign out**. The **API docs** link
at the top right (with `api_keys:view`) opens the [REST API](api.md#in-the-panel)
and [MCP](mcp.md#in-the-panel) reference.

In gate mode the menu shows the app's user and offers only the language;
see [Using your app's users instead](panel-accounts.md#using-your-apps-users-instead).

## Audit log

Every change made in the panel goes into an audit log (the
`shieldon_audit` table): rules, settings and edge credentials, the rule
components and the pipeline's order, the edge blocklists and ranges, a
sync asked for, the logo, accounts, roles and permissions, the two-factor
requirement, and each person's own password and second factor. So does:

- every sign-in and confirmation of a sensitive change (with the second
  factor used: an app code, or a recovery code and how many are left);
- every failed password or code (with the username tried, and a wrong
  code while setting up a second factor) and sign-out;
- what `shieldon:admin`, `shieldon:ban`, `shieldon:unban` and
  `shieldon:pipeline --reset` change, by "artisan" and the command's name;
- every API key made or revoked, every change made with one and every key
  refused (see [REST API](api.md)), and every request for approval and
  its decision (see [AI agents and MCP](mcp.md#audit-log)).

Each entry says who (the account, the API key and its account, or in
gate mode the app user's email, name or id), what, the address or
account it was about, the values before and after, and the address and
browser it came from. Changes with no one behind them (a filter's ban,
the facade called from your app's code, the scheduled commands) are not
recorded.

Secrets are never recorded: no password, code, TOTP secret or recovery
code, and an edge credential only as set, cleared or forgotten, by its
key. The name is copied into the entry, so it still reads after the
account is deleted.

![The Audit log page: filters by actor, area, event and time, and entries for sign-ins and rules added or changed by panel accounts and shieldon:ban on the command line, with the address and browser each came from.](../images/panel-audit.png)

The Audit log page (accounts with `audit:view`: Owners and Admins by
default) lists the entries newest first, filtered by who, area, event and
time; each opens to what changed. The log names every account's role
and permissions and the addresses people sign in from, including
accounts' details the Users page would hide, so grant `audit:view` with
that in mind. Saving an account or the two-factor requirement without a
change adds no entry. `shieldon:prune` deletes entries older than
`shieldon.audit.retention_days` (365 days; null keeps them all), or
`--audit-days`.

## System page

The System page (`system:view`: Owners and Admins by default) shows how
the install is set up and whether it is healthy, so you need not open
`.env` or run artisan to find out:

![The System page: the install card with Shieldon, PHP and Laravel versions, production environment, debug mode off, application key status, panel path, sign-in mode and cache status, showing the environment variable and config key for each configurable setting.](../images/panel-system.png)

- **Install:** the Shieldon, PHP and Laravel versions, `APP_ENV`, debug
  mode, whether `APP_KEY` is set, the panel's path, domain and sign-in
  mode, and whether the configuration and the routes are cached. When
  they are, a change to `.env` takes effect only after
  `php artisan config:cache` (or `config:clear`), and turning the panel,
  the REST API or the MCP server on or off only after
  `php artisan route:cache` (or `optimize`); the page says so.
- **Features:** each switch with its value now and the environment
  variable that sets it: the firewall, the log and its retention, the
  REST API, the MCP server (turned off with `SHIELDON_MCP_ENABLED=false`,
  `laravel/mcp` installed or not, missing from cached routes, its URL),
  the CAPTCHA driver, the trusted proxy preset, each edge firewall (not
  used, ready or with settings missing) and its dry run, each alert
  route, the two-factor requirement, the queue and the cache stores. A
  value stored from the panel is marked so, with a link to the Settings,
  Edge firewalls or Users page where it is changed.
- **Where data is kept:** the stores and tables, and whether every server
  shares each; see
  [Running on several servers](several-servers.md#what-state-lives-where).
- **Environment variables:** every variable `config/shieldon.php` reads,
  found in the file itself (your published copy, or the package's), with
  its config key and the value in force.
- **Health checks:** the checks of `shieldon:doctor`, run each time the
  page opens, with OK, warning, failed or skipped and the detail line.
  They make no network calls; **Run network checks** (with `edge:test`
  too, three a minute) also asks each edge firewall for its list, as
  `shieldon:doctor --edge` does. The pipeline in force, and the stages the
  Rule components page switched, are listed too.

The page only reads. A credential, `APP_KEY`, a token, a webhook URL, an
alert address or a URL with a password in it is only "set" or "not set",
and the text a check quotes from outside (an exception's message, a
provider's error) is scrubbed of the secret values held in the
configuration and of the credentials stored from the Edge firewalls page,
so a provider's error that quotes one shows `[hidden]`. The doctor's own
wording, and Shieldon's own message for a setting that does not fit
(which names its `shieldon.*` key and never quotes a credential), is
never touched. The [REST API](api.md) serves the same report at
`GET /system`, without the network checks.

## Your own logo

The Shieldon logo at the top left can be replaced from the Settings
screen (`settings:update`): pick a PNG, JPEG, WebP or SVG file of up to
256 KB, check the preview, and save it. "Restore the default logo" brings
back the one set in `config/shieldon.php`, or else the Shieldon logo.

The logo is kept in the `shieldon_files` table, so every server shows the
same one, and is drawn 40 pixels high in a box of its own at the top
left, above the menu and as tall as the top bar, scaled to fit and never
stretched; its alt text is the app's name (`app.name`). The Shieldon logo,
a vector file, is drawn in the same box and ships with the panel's built
files, as does the favicon, its shield and elephant.

To set one when you deploy instead, give `shieldon.panel.logo` (or
`SHIELDON_PANEL_LOGO`) a URL or a path under `public/`; a logo uploaded in
the panel wins over it.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

Uploads are judged by their content, never by their name or the type the
browser sends, and anything else is refused. An SVG with scripts, event
handlers, declarations or embedded documents is refused too, and logos are
only ever shown through `<img>`, where an SVG cannot run script. The logo
is served from the panel's own address (`/shieldon/logo`) with its
Content-Type, `X-Content-Type-Options: nosniff` and a sandboxing
Content-Security-Policy, so a Content-Security-Policy of your own needs
only `img-src 'self'` for it; the preview before saving uses a `blob:` URL.

## See also

- [Panel accounts](panel-accounts.md): signing in, roles, two-factor
  authentication and gate mode.
- [REST API](api.md) and [AI agents and MCP](mcp.md): the panel's actions
  for scripts and agents.
