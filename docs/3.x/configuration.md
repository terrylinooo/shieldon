# Configuration

[All documentation](README.md)

Shieldon is configured in `config/shieldon.php`, and many of its options
can also be changed at run time from the admin panel. This page maps the
file's sections to the pages that explain them, says which options the
panel can change and how stored values are cached, and covers the
visitor-facing pages and their translations.

## config/shieldon.php

Everything is in `config/shieldon.php`, documented section by section
(publish it with `php artisan shieldon:install`):

| Section | What it holds |
|---|---|
| `enabled` | Turn the firewall off without removing the middleware (`SHIELDON_ENABLED`). |
| `stages` | The rules and filters to run, in order. Add your own classes. See [How it works](how-it-works.md#the-inspection-pipeline). |
| `rules`, `filters`, `ipv6_prefix` | Lists and limits of each stage. |
| `bans` | Temporary ban length and escalation. See [Bans](how-it-works.md#bans). |
| `honeypot`, `probes` | The honeypot's trap file and ban; the scanner probes' catalogue, groups, patterns, exceptions and ban. See [Honeypot](honeypot.md) and [Scanner probes](scanner-probes.md#choosing-groups-and-patterns). |
| `captcha` | The CAPTCHA driver (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), its keys and the challenge route. See [CAPTCHA drivers](captcha.md). |
| `pages` | A contact link for people blocked by mistake; whether pages show the reason. See [below](#pages-and-translations). |
| `panel` | The admin panel's path, domain, middleware, sign-in mode, idle timeout, dashboard days and logo. See [Admin panel](admin-panel.md) and [Panel accounts](panel-accounts.md). |
| `api`, `mcp` | The REST API's keys and limits; the MCP server's switch and approvals. See [REST API](api.md) and [AI agents and MCP](mcp.md). |
| `settings` | How the run-time settings are cached. See [below](#run-time-settings). |
| `logs`, `audit` | Log retention and queue; audit log retention. |
| `notifications` | Where alerts go (mail, Slack, Discord, Telegram, any notification channel) and how often. See [Alerts](alerts.md). |
| `edge`, `trusted_proxies` | The edge firewalls and their credentials; reading the client's address behind an edge. See [Edge firewalls](edge-firewalls.md). |
| `database`, `counters`, `dns` | The connection and table names, and the cache stores for counters and DNS answers. See [Running on several servers](several-servers.md). |

The panel's [System page](admin-panel.md#system-page) lists every
environment variable the file reads, with its config key and the value in
force.

## Run-time settings

Many options can also be changed at run time, from the admin panel or with
`Shieldon::updateSettings()`: the lists of the rules, the filter limits
and windows, bans and escalation, the CAPTCHA driver, the page options,
the log retention, the notification events, the honeypot's and the
scanner probes' options, the pipeline's order and switches, and the edge
firewalls (`Shieldon\Core\Settings\SettingsSchema` lists the keys). A
stored value replaces the one in the file until it is reset ("Use config
value" in the panel). The stage list, connections and routes are only
read from the file, and so is every credential but the edge firewalls'.

![The Settings page: your own logo upload, and run-time settings for CAPTCHA driver, log retention, notification events and visitor pages, each showing its config value.](../images/panel-settings.png)

The options of a stage are on its card on the
[Rule components](rule-components.md) page rather than on the Settings
page; the edge firewalls' are on the
[Edge firewalls](edge-firewalls.md#the-edge-firewalls-page) page.

Stored settings are read from the settings table once and cached in
`settings.cache_store` (null for the default store) for
`settings.cache_ttl` seconds (an hour; 0 reads the table on every
request). A change writes the new settings into the cache at once, so
servers sharing the store see them on their next request; with a store
that is not shared (`file`), the other servers see a change when their
cache expires. Under Octane a worker keeps the settings it started with
until it restarts.

Every request through the `shieldon` middleware needs these settings,
whatever the stages: until the settings table exists, or while the cache
has expired and the database is down, those requests fail instead of
going through unchecked, and so does a stored value edited by hand that
does not fit. Setting `enabled` to false skips Shieldon without reading
them.

## Pages and translations

The challenge, rejection and queue pages are Blade views with translations
in English, Traditional Chinese, Simplified Chinese and Japanese. Publish
them to change them:

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

A published `layout.blade.php` must keep `@stack('styles')` inside its
`<style>`: the challenge page pushes a driver's styles there (the slider
puzzle's, or those of a driver of your own that implements `HasStyles`).
A layout published before the slider driver existed lacks it, and the
puzzle shows unstyled; publish it again, or add the line.
`php artisan shieldon:doctor` warns when the slider is the driver and a
published layout lacks the stack, or a published challenge view the
`@push('styles')` block.

`pages.contact_url` (`SHIELDON_CONTACT_URL`) adds a link for people
blocked by mistake: an `http(s)` or `mailto` URL, or a path; anything else
is left out and logged. `pages.show_reason` adds the reason code, such as
`minutely_limit`, to pages and JSON; see
[Verdicts](how-it-works.md#verdicts).

## See also

- [Installation](installation.md).
- [Artisan commands and the facade](artisan.md): `Shieldon::updateSettings()`.
- [Extending](extending.md#your-own-settings): settings of your own.
