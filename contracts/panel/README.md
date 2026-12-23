# The Shieldon Panel API contract

This folder is the contract between the Shieldon admin panel's frontend
(`resources/panel`, React 19, TypeScript and Tailwind 4) and the server
behind it. The PHP package (`src/Laravel`) serves it today; the Python,
TypeScript and Go ports of Shieldon serve the same API, so the frontend,
copied into each port, works the same everywhere. What the
server answers about its own runtime, and a few words the frontend
itself writes about the PHP package, differ (see "What depends on the
runtime").

It says what the frontend sends and what it reads, not how a server does
it: a port implements it in its own language and framework.

## Files

| File | What it is |
| --- | --- |
| `openapi.json` | Every route of the panel as an OpenAPI 3.1.0 document: the JSON API, the HTML pages and the logo. |
| `README.md` | This file: the conventions the document leans on, the shell bootstrap, the seed and the cases. |
| `CHANGELOG.md` | What changed in the contract, by `info.version`. |
| `seed.json` | The sample data every case starts from, as domain records (see "The seed"). |
| `seed.schema.json` | The JSON Schema `seed.json` fits. |
| `cases/` | The golden cases: requests, in order, and what the panel answers (see "The cases"). |
| `case.schema.json` | The JSON Schema every file of `cases/` fits. |
| `case-exceptions.json` | The statuses `openapi.json` documents that no case can reproduce, each with the reason. |
| `screenshots/` | The baselines of the panel's pages, `pages.json` (which pages, viewports and cases), `allowlist.json` (what a port may show differently) and `browser.json` (the Chromium that took them); see "Screenshots". |

## How a port uses it

1. Copy this folder verbatim into the port, at `contracts/panel/`. Do not
   edit the copy: a change to the contract is made here, in the PHP
   repository, first.
2. Record the commit of the PHP repository it was copied from, in
   `contracts/panel/UPSTREAM` in the port (one line, the full commit
   hash). Updating the contract is copying the folder again from a newer
   commit and changing that line.
3. Copy `resources/panel` with it, from the same commit, and
   `scripts/panel-screenshots.mjs` (the screenshot harness, one file).
   The frontend is copied unchanged, but for its words about the PHP
   package, which the port words for its runtime (see "The frontend's
   own words"), and built as the port ships it; the
   harness finds the contract at `../contracts/panel` from its own
   folder, so keep the two side by side as here.
4. Read `CHANGELOG.md` for what changed since the version the port
   had: it names the operations and schemas touched.
5. Replay every case of `cases/` against the port, each on a freshly
   loaded `seed.json` (see "Replaying the cases"): the port serves the
   contract when each answers as its file records.
6. Take the screenshots of the port's panel and compare them (see
   "Screenshots"): the port looks like the PHP panel when they match,
   outside the allow-list.

### Versions

`info.version` is the contract's version, apart from the PHP package's,
under semantic versioning:

- **major**: a change a port or the frontend has to follow, or it
  breaks: an operation, field, enum value or status taken away or
  renamed; a type, a required field or a constraint tightened; a
  different meaning for a field, a status or a `reason`; a different
  `x-shieldon-permission`, `x-shieldon-sudo` or rate limit; a
  different shell bootstrap.
- **minor**: something a port has to add, while the frontend keeps
  working with a port that has not: a new operation, an optional
  field, an enum value, a status, a schema.
- **patch**: wording, examples and descriptions; nothing a port serves
  differently.

Every change to `openapi.json`, this file, `seed.json`, `cases/` or
`case-exceptions.json` comes with a line in `CHANGELOG.md` and, unless
it is a patch, a new `info.version`. The
port's copy is checked by its `UPSTREAM` commit: `git diff
<UPSTREAM> -- contracts/panel` in the PHP repository against the port's
copy shows any edit made to it.

Ports do not share accounts, sessions or data with the PHP package. The
REST API (`/api/v1`) and the MCP server (`/mcp`) are not part of this
contract; they come in a later phase.

In the PHP repository, `tests/Laravel/PanelContractTest.php` holds the
document to the registered routes (both ways: a route added without its
operation fails, and so does an operation no route serves), to the
schema check its examples use, to the enums of the PHP code, and to the
answers the server really gives on a tour of the panel.

## Paths

Paths in the document are relative to the panel's path, `/shieldon` by
default (`servers[0]` and its `panelPath` variable). The path is
configurable (`shieldon.panel.path` in the PHP package) and never empty;
the panel may also be bound to a domain of its own. Under it:

- `/api/...`: the JSON API the frontend calls;
- `/login`, `/` and `/{page}`: the SPA's pages, all the same HTML shell;
- `/logo`: the uploaded logo, for an `<img>`.

`GET /` and `GET /{page}` are one route in the PHP package, `{page?}`, so
the document has 67 operations for its 66 routes. A `HEAD` request is
answered as its `GET` is.

`{page}` may hold slashes (`edge/blocklist/cloudflare`), which an
OpenAPI path parameter cannot, so `getShellPage` carries
`"x-shieldon-path-catch-all": true`. Route it as a catch-all, and hold
the value to its `pattern`, which lists the pages (anything else is
404): `{page:path}` in Starlette or FastAPI, `<path:page>` in Flask or
Django, `/*page` in Express 5 or Fastify (`/*` and `req.params['*']`),
`/{page...}` in Go 1.22's `net/http`. Register it after every other
route, `/api/...` and `/logo` included, so that it never takes theirs.

## Operation ids

Each operation has an `operationId`, such as `listRules` or
`approveApproval`: camelCase letters and digits, unique, stable. Later
parts of the contract use them as file names, so they are frozen: the
PHP tests hold the whole list (method, path, id), and renaming one is a
major change.

## Signing in

The panel signs in with its own accounts (`Session.mode` "shieldon").
The PHP package also has a "gate" mode, where the host app's own users
come in through its `viewShieldon` gate; there the account endpoints
answer 404 and `Session.user` is null. A port without such a host
integration always runs in "shieldon" mode.

`x-shieldon-auth` says who may call an operation:

| Value | Who |
| --- | --- |
| `guest` | Anyone: the login page, `GET /api/auth/session` and signing in and out. |
| `setup` | Someone signed in, even while a second factor the role requires is not set up yet: sudo mode and the account's own two-factor setup. |
| `signed_in` | Someone signed in and set up. A JSON request from an account that must set up two-factor authentication first is refused with 403, reason `two_factor_setup`. |

A guest gets 401 (`reason` "unauthenticated") on a request that expects
JSON, and a 302 to `{panel path}/login` otherwise. The frontend always
sends `Accept: application/json` and `X-Requested-With: XMLHttpRequest`
on API calls, and goes back to its login page on a 401.

Sign-in is a password, then, with two-factor authentication on, a TOTP
code or a recovery code (`Session.state` "two_factor" in between, for 5
minutes at most). A sign-in ends after `session_minutes` without a
request. Signing in renews the session id; changing one's password
renews it too and ends the account's other sessions.

### Sudo mode

`x-shieldon-sudo: true` marks a change that needs the password, or a
code, confirmed within the last 15 minutes (signing in counts). Without
it the answer is 423, `reason` "confirm": the frontend asks for the
password, posts it to `POST /api/auth/confirm`, and sends the request
once more. A few operations need sudo mode only for some changes, and
say so in their description: changing a credential in `PUT
/api/settings`, and a pipeline change that loosens the firewall.

### Session cookie and CSRF token

`securitySchemes` names both. The session is a cookie the server sets on
the first request (HttpOnly; its name is the framework's, `laravel_session`
by default in the PHP package). Every request other than `GET` carries
the session's CSRF token in the `X-CSRF-TOKEN` header; without it, or
with a wrong one, the answer is 419 `{"message": "CSRF token mismatch."}`.

The frontend reads the token from:

- the shell's bootstrap (`csrfToken`), when the page loads;
- `Session.csrf_token`, in the answers of `GET /api/auth/session`,
  `POST /api/auth/login`, `POST /api/auth/two-factor` and
  `POST /api/auth/logout` (signing out gives a new token);
- `PUT /api/account/password`'s answer (`csrf_token`).

The logo upload is multipart and carries the same header.

## Permissions

`x-shieldon-permission` is the permission an operation needs, as
"resource:action" (`rules:create`), a list of permissions all needed
(`POST /api/system/network-checks` needs `system:view` and `edge:test`),
or null. Without it the answer is 403 with `reason` "forbidden" and the
missing `permission`. Some operations check one more inside, and say so:
`PUT /api/settings` (`edge_credentials:update` for a credential) and
`POST /api/approvals/{id}/approve` (the permission of the change
approved). `Permission` lists them all; the roles' presets are in
`GET /api/users`.

## Requests and answers

- Bodies are JSON (`Content-Type: application/json`), but the logo
  upload, which is `multipart/form-data` with the file under `logo`.
- Query booleans are "1"/"0" or "true"/"false".
- Times are ISO 8601 in UTC, as `2026-12-01T08:30:00+00:00`. Filters
  take an ISO 8601 date, or date and time with an optional offset.
- Paged lists answer `{"data": [...], "meta": Paging}`; some add to
  `meta`. `last_page` is at least 1.
- 204 has no body. Every answer carries `X-Frame-Options: DENY` and
  `Content-Security-Policy: frame-ancestors 'none'`.

`x-shieldon-state-changing` is true when an operation may change what
the server stores, the audit log or the session; a `GET` never does.
Some `POST`s only read (`testEdgeProvider`, `checkPipeline`,
`trialPipeline`, `testProbe`, `runNetworkChecks`); they carry the CSRF
token all the same.

### Schemas

The schemas use a small part of JSON Schema 2020-12: `$ref`, `anyOf`,
`type`, `enum`, `format`, `properties`, `required`,
`additionalProperties`, `items`, `minimum`, `maximum`, `minItems`,
`maxItems`, `maxLength` and `pattern`, beside `description`, `default`
and `examples`. A standard validator (`jsonschema`, Ajv, a Go
validator) reads them as meant, with these held to:

- Every object that names its properties says
  `"additionalProperties": false`: an answer holds those properties and
  nothing else, so a field that should not be there (a password hash, a
  TOTP secret) fails the check. A map has an `additionalProperties`
  schema; an object that names none of its properties is free.
- `"format": "date-time"` is always `2026-12-01T08:30:00+00:00`: UTC,
  seconds, no fraction, `+00:00` and not `Z`. Turn format checks on, and
  hold times to that form too.
- `integer` is a JSON number without a fraction or exponent: answer
  `3`, never `3.0`.
- `pattern` is unanchored, as in JSON Schema; the patterns that must
  match the whole value say `^...$`. They keep to what ECMAScript, PCRE,
  Python's `re` and Go's RE2 read alike.
- Nothing sits beside a `$ref`.

The PHP tests check every example, and every answer of a tour of the
panel, with a checker of exactly these rules
(`tests/Laravel/Fixtures/JsonSchemaSubset.php`).

Every password, one-time code, TOTP secret, recovery code, API token and
secret in the examples is made up and was never valid anywhere: do not
reuse them as defaults or seed data.

### Errors

Errors are Laravel's JSON: `{"message"}`, with more on some statuses.
The frontend shows `message`, or the HTTP status text when there is
none, and on a 422 `errors[field][0]` next to the field.

| Status | Body | When |
| --- | --- | --- |
| 302 | (redirect) | A guest, on a request that does not expect JSON. |
| 401 | `Unauthenticated` | No one is signed in; `reason` "unauthenticated", or "expired" for a two-factor step that waited too long. |
| 403 | `Forbidden` | A permission is missing (`reason` "forbidden", `permission`), or two-factor setup comes first (`reason` "two_factor_setup"). |
| 404 | `Message` | Nothing there; `message` may be empty. In gate mode, every account endpoint. |
| 409 | `Conflict` | A rule exists already; a request was decided already; the pipeline changed since it was read (`stale` true) or another change holds its lock. |
| 419 | `Message` | The CSRF token is missing or wrong. |
| 422 | `ValidationError` | The input is refused: `errors` by input, `addresses.2` or `conditions.0.value` for an item of a list. The pipeline's changes may add `findings` (`PipelineRefused`). |
| 423 | `ConfirmationRequired` | Sudo mode: confirm the password first. |
| 429 | `Throttled` | A route's rate limit (`Retry-After`, `X-RateLimit-Limit`, `X-RateLimit-Remaining`), or the sign-in throttle (`reason` "throttled", `retry_after`, `Retry-After`; and the route's `X-RateLimit-*` when the operation has a route limit too, see "Rate limits"). |
| 500, 502 | `Message` | An edge sync that could not be queued; a store, cache or provider that failed while edge ranges changed. |

### Rate limits

`x-shieldon-throttle` is a route's limit, `{"limit": 30, "minutes": 1,
"bucket": "edge-blocklist"}`, or null for none. The operations with the
same `bucket` share one counter: `addToEdgeBlocklist` and
`removeFromEdgeBlocklist` allow 30 a minute between them, not 30 each,
and so do `addEdgeRanges`, `removeEdgeRanges` and `resetEdgeRanges`
(`edge-ranges`), and `approveApproval` and `rejectApproval`
(`approvals`, 60). Each caller has a counter of its own in each bucket:
the host app's signed-in user when the request has one (in either sign-in
mode), otherwise the client address. A port without a host app's users
counts by client address.

The sign-in throttle is apart from them, and counts only failures:

| Counter | Limit | What counts |
| --- | --- | --- |
| username and client address | 5 a minute | Wrong passwords at `POST /api/auth/login`, a username that does not exist included (trimmed, lower-cased). |
| client address | 20 a minute | The same, every username together. |
| account and client address | 5 a minute | Wrong codes at `POST /api/auth/two-factor`, wrong passwords or codes at `POST /api/auth/confirm`, wrong current passwords at `PUT /api/account/password`, wrong codes at `POST /api/account/two-factor/confirm`. |
| account | 15 in 15 minutes | The same, from every address together. |

The username is counted with the address, not alone, so that nobody can
lock an account out of signing in by failing its password from
elsewhere; the address counter stops one address from trying many
usernames. The account counter is per account alone because a code
guesser already knows the password, and must not spread guesses over
many addresses. A right password at sign-in clears its
username-and-address count (not the address count). A right code at
`POST /api/auth/two-factor` or `POST /api/account/two-factor/confirm`,
or a right password or code at `POST /api/auth/confirm`, clears both of
the account's counts; a changed password at `PUT /api/account/password`
clears nothing. Past any of them the answer is 429 with `reason` "throttled",
`retry_after` and `Retry-After`.

The two limits stack. An operation with a route limit counts every
request against the route's counter, those the sign-in throttle refuses
included, and every answer it gives carries `X-RateLimit-Limit` and
`X-RateLimit-Remaining` (this request counted): so the sign-in
throttle's 429 at `POST /api/auth/confirm` (20 a minute) after five
wrong passwords says `X-RateLimit-Limit: 20` and
`X-RateLimit-Remaining: 14`, and at `PUT /api/account/password` (10 a
minute) `10` and `4`. `POST /api/auth/login`, `POST /api/auth/two-factor`
and `POST /api/account/two-factor/confirm` have no route limit, and
their 429 has no `X-RateLimit-*`.

## What depends on the runtime

Some fields describe the server's runtime rather than the firewall: the
language and framework versions, commands, configuration keys,
environment variables, class names and paths. Each is marked
`"x-shieldon-ecosystem": true`, and its description says what a port
puts there. A port fills them with its own values; the frontend shows
them as they come. They are, mainly:

- `SystemInfo`: the System page. Its rows (`SystemRow`) are the PHP
  package's: `install` has `shieldon`, `php`, `laravel`, `environment`,
  `debug`, `app_key`, `panel_path`, `panel_domain`, `auth_mode`,
  `session_minutes`, `config_cached` and `routes_cached`; `features` has
  `firewall`, `logs`, `log_retention`, `audit_retention`, `rest_api`,
  `rest_api_url`, `mcp`, `mcp_enabled`, `mcp_package`, `mcp_url`,
  `captcha_driver`, `pipeline`, `pipeline_overrides`, `trusted_proxy`,
  `edge_drivers`, `edge_cloudflare`, `edge_aws`, `edge_google`,
  `edge_azure`, `edge_dry_run`, `alert_mail`, `alert_slack`,
  `alert_discord`, `alert_telegram`, `alert_throttle`, `two_factor` and
  `queue`; `variables` has one row per environment variable. A port
  keeps the ids that mean the same to it, drops those that do not, and
  adds its own (`python`, `django`...): the frontend labels the ids it
  knows and shows any other id as it is. `value`, `config`, `env` and
  `command` are the port's own, as are the storage entries and the
  health checks' details (which quote `php artisan ...` here).
- `PipelineStage.class` and an app stage's `id`, and the stage names of
  `Dashboard.status.stages`: the PHP package's class names.
- `PipelineStage.description` of a built-in or an app stage: the PHP
  package's English quotes its runtime (`shieldon:ban`,
  `shieldon:honeypot generate`, `<x-shieldon::cookie-script />`, the
  session middleware), and a port says the same of its own. A
  component's (`source` "panel") is the text stored with it, the
  contract's (see "What is compared").
- `ProbeTestResult.route`: the host app's route, as its framework names it.
- `ApiDocs.mcp.installed`, and the `not_installed` and `not_routed`
  values of `McpInfo.status` and `ApiDocs.mcp.status` (about
  `laravel/mcp` and cached routes), and the `not_routed` and `gate`
  values of `ApiDocs.api.status`.
- `ShellBootstrap.appName` and the session cookie's name.

Everything else a port answers the same: the statuses, `reason`, the
keys of `errors`, `stale`, `findings` and every field and value not
marked. The texts of the messages are informative. Those of the
examples are the PHP package's, many of them Laravel's own validation
texts (`The per page field must not be greater than 200.`), which a port
words as its own validator does; the logo upload's refusal comes in the
server's locale. The frontend never matches on a message, and translates
its own words, not the server's.

### The frontend's own words

The frontend's translations (`resources/panel/src/i18n`) are copied
with it, and some of them speak of the PHP package: `php artisan ...`
and `shieldon:...` commands, `config/shieldon.php` and its keys, `.env`
and its `SHIELDON_...` variables, Laravel, its TrustProxies and its
session middleware, `laravel/mcp`, a Blade component, a PHP class, PHP
itself, and where the PHP package keeps its data. A port words these
keys for its own runtime, in every locale file of its copy, and changes
nothing else of `resources/panel` (see "Updating from the PHP
repository"). They are, in English, with the page that shows each; a
baseline that shows one allows a port's wording there (see "What may
differ"):

| Key | Page | What it names |
| --- | --- | --- |
| `edge.unreadable` | Dashboard and Edge firewalls (the sync status card), when the sync state cannot be read | `php artisan migrate` |
| `edgePage.intro` | Edge firewalls, `Edge.png` | `config/shieldon.php`, `.env` |
| `edgePage.proxyNone` | Edge firewalls, `Edge.png` (no trusted-proxy preset) | Laravel's TrustProxies |
| `edgePage.proxyHint` | Edge firewalls, `Edge.png` | `config/shieldon.php`, `shieldon.trusted_proxies.preset`, `SHIELDON_TRUSTED_PROXY_PRESET` |
| `blocklist.keepBanNote` | Edge blocklist, removing addresses ("How to remove them") | the database, `config/shieldon.php` |
| `ranges.intro` | Edge ranges, `EdgeRanges.png` | where the PHP package keeps the ranges (its database, its cache read again within a minute) |
| `ranges.manualList` | Edge ranges of Azure (`/edge/ranges/azure`) | `php artisan shieldon:edge-ranges` |
| `secret.hintConfig` | Edge firewalls, a provider's tab, for a credential the configuration gives | `.env`, `config/shieldon.php` |
| `settings.intro` | Settings, `Settings.png` | `config/shieldon.php` |
| `components.how.config` | Rule components, its About tab (`/components/about`) | `config/shieldon.php` |
| `components.stored` | Rule components, `Components.png` (an order or a switch saved) | `config/shieldon.php` |
| `components.fromConfig` | Rule components, nothing saved | `config/shieldon.php` |
| `components.resetConfirm` | Rule components, "Back to the configuration" | `config/shieldon.php` |
| `components.resetDone` | Rule components, after "Back to the configuration" | `config/shieldon.php` |
| `probes.intro` | Rule components, the scanner probes' "Paths it looks for" (closed on `Components.png`) | `config/shieldon.php`, `probes.catalogue`, `probes.extra` |
| `stage.rule_list.description` | Rule components, `Components.png` | `shieldon:ban` |
| `stage.honeypot.description` | Rule components, `Components.png` | `php artisan shieldon:honeypot generate` |
| `stage.header.description` | Rule components, `Components.png` | `shieldon.rules.header.deny`, `config/shieldon.php` |
| `stage.cookie.description` | Rule components, `Components.png` | `<x-shieldon::cookie-script />`, a Blade component |
| `stage.multi_session.description` | Rule components, `Components.png` | Laravel's session middleware, before Shieldon's |
| `logo.configured` | Settings, for a logo the configuration gives | `config/shieldon.php` |
| `help.edge.sync_on_change` | Edge firewalls, `Edge.png` | `shieldon:edge-sync` |
| `help.edge.skip_trusted_bots` | Edge firewalls, `Edge.png` | `TrustedBotRule`, a PHP class |
| `help.edge.providers.google.credentials` | Edge firewalls, the Google tab | `config/shieldon.php` |
| `mcp.status.not_routed` | API keys, MCP status `not_routed` | Laravel's cached routes |
| `mcp.disabledHint` | API keys, MCP status `disabled` | `shieldon.mcp.enabled`, `SHIELDON_MCP_ENABLED`, `.env`, `php artisan config:clear` |
| `mcp.notInstalledHint` | API keys, MCP status `not_installed` | `laravel/mcp`, `php artisan route:cache` |
| `mcp.notRoutedHint` | API keys, MCP status `not_routed` | `php artisan route:cache` |
| `mcp.install` | API keys, MCP status `not_installed` | `laravel/mcp` |
| `system.intro` | System, `System.png` | `.env`, artisan |
| `system.configCached` | System, `System.png` (configuration cached) | `.env`, `php artisan config:cache` |
| `system.routesCached` | System, routes cached | `php artisan route:cache` |
| `system.healthIntro` | System, `System.png` | `php artisan shieldon:doctor` |
| `system.healthNetworkIntro` | System, after the network checks | `php artisan shieldon:doctor --edge` |
| `system.envVar` | System, `System.png` | `.env` |
| `system.storageIntro` | System, `System.png` | `php artisan cache:clear` |
| `system.storage.custom` | System, a store the app binds in place of Shieldon's | a class bound in Laravel's container |
| `system.storage.settings.what` | System, the storage entries | `config/shieldon.php` |
| `system.storage.hint.per_request` | System, a counter store that forgets each request | PHP-FPM, `shieldon.counters.cache_store`, `CACHE_STORE` |
| `system.storage.hint.undefined` | System, a store or connection not defined | `config/cache.php`, `config/database.php` |
| `system.hint.restNotRouted` | System, the REST API not in the cached routes | `php artisan route:cache` |
| `system.state.not_routed` | System, the REST API or the MCP server not in the cached routes | Laravel's cached routes |
| `system.state.auth_mode.gate` | System, the sign-in row in gate mode | `viewShieldon`, a Laravel Gate ability |
| `system.row.php` | System, `System.png` | PHP |
| `system.row.laravel` | System, `System.png` | Laravel |
| `system.row.environment` | System, the `environment` row | Laravel's environment (`APP_ENV`) |
| `system.row.config_cached` | System, the `config_cached` row | Laravel's configuration cache |
| `system.row.routes_cached` | System, the `routes_cached` row | Laravel's route cache |
| `system.row.mcp_package` | System, `System.png` | `laravel/mcp` |
| `apiDocs.status.not_routed` | API docs, the REST API or the MCP server not in the cached routes | Laravel's cached routes |
| `apiDocs.disabledHint` | API docs, the REST API off | `shieldon.api.enabled`, `SHIELDON_API_ENABLED` |
| `apiDocs.notRoutedHint` | API docs, the REST API not in the cached routes | `php artisan route:cache` |
| `apiDocs.mcp.limit.never_block` | API docs, the MCP tab | `shieldon.edge.never_block` |
| `apiDocs.mcp.noSchemas` | API docs, the MCP tab, without a JSON Schema builder | Laravel, `illuminate/json-schema`, `laravel/mcp` |

Three such texts are written in the components, not in the
translations, and a port's copy shows them as they are:

- `php artisan shieldon:admin create` on the login page before the first
  Owner exists (`Session.setup_required`), which every port shows until
  its first Owner is made; no baseline shows it (`Login.png` is taken
  with the seed's Owners);
- `composer require laravel/mcp` on the API keys page when
  `McpInfo.status` is `not_installed`, which only the PHP package
  answers; `ApiKeys.png` allows the MCP status already;
- `config/shieldon.php` in `system.variablesIntro` on the System page,
  the file the page names when `SystemInfo.config_file` is null (a port
  may answer null); `System.png` is allowed whole.

A later stage settles them all: either the frontend takes these texts
from the server, or the contract gives each port's words for them.

## The shell bootstrap

Every page of the panel, the login page included, is one HTML shell (GET
`/login`, `/` and `/{page}`, `x-shieldon-auth` as listed: the login page
is open to guests, the others send a guest to it). The shell loads the
built frontend and hands it its settings. A port serves a page that
holds:

1. `<html lang="..." dir="...">`: the locale as a language tag (`zh-TW`
   for `zh_TW`) and its direction (`rtl` for Arabic, `ltr` otherwise),
   until the frontend sets both for the language picked.
2. `<meta name="robots" content="noindex, nofollow">` and
   `<meta name="color-scheme" content="light">` (the panel is light only).
3. The favicons, from the built files: `favicon.svg`,
   `favicon-32.png` and `apple-touch-icon.png`.
4. The stylesheets and the entry script of the built frontend, as Vite's
   `manifest.json` names them for `src/main.tsx`; the script is
   `<script type="module">`. With a Content Security Policy nonce, every
   `<script>`, `<style>` and stylesheet `<link>` carries it.
5. `<div id="shieldon-panel">`, where the frontend mounts, holding a
   "Loading" note until it does, and a `<noscript>` note.
6. The bootstrap: `<script type="application/json"
   id="shieldon-panel-config">` holding one JSON object,
   `ShellBootstrap` in the document:

| Field | What it is |
| --- | --- |
| `basePath` | The panel's path, `/shieldon`: React Router's basename. |
| `apiPath` | `basePath` and `/api`: where the frontend sends its API calls. |
| `csrfToken` | The session's CSRF token; null without a session. |
| `locale` | The server's locale, such as `en` or `zh_TW`; the frontend speaks the `Locale` values and falls back to English. |
| `appName` | The host app's name, the alt text of a custom logo; `Shieldon` when there is none. Runtime-specific. |
| `logo` | `LogoState`: the logo's URL (null for Shieldon's own), whether one was uploaded, and the largest file taken. A guest always gets `{"url": null, "custom": false, "max_bytes": 262144}`. |
| `auth` | The sign-in mode, `shieldon` or `gate`. The server sends it, but the current frontend takes the mode from `Session.mode` (`GET /api/auth/session`) and ignores this field; a port gives it all the same. |

The frontend reads each field defensively (`resources/panel/src/config.ts`)
and falls back to `/shieldon`, `/shieldon/api`, `en` and `Shieldon`, so
a missing field does not break it, but a port gives them all.

The shell is answered with `Cache-Control: no-store, private` and
`X-Robots-Tag: noindex, nofollow`. When the built files are missing, or
older than the package's, the PHP package adds an alert above the mount
point with the command that publishes them
(`php artisan vendor:publish --tag=shieldon-assets --force`); a port says
the same in its own words and command, or nothing when its files cannot
go missing.

## The seed

`seed.json` is the sample data the cases run against: enough of
everything that every page of the panel has something to show (and to
take screenshots of). It holds domain records, not a framework's tables:
a port loads each section into its own stores, the way it stores such a
record, and the PHP tests load it through the PHP package's stores
(`tests/Laravel/Fixtures/PanelSeed.php`).

Everything in it happens at, or before, one frozen instant: `now`,
`2026-12-01T12:00:00+00:00`. A port's clock reads that instant while a
case runs (and moves only where a case says so, see `advance`). Times
are in the contract's form (`2026-12-01T09:00:00+00:00`).

Ids are fixed: each list is in order of its `id`, from 1, and a store
that numbers its records gives them those ids. A record a case creates
takes the next id of its kind, as an auto-increment after the seed
would: the next audit entry is 28 (usually the actor's own sign-in), the
next account 6, API key 4, component 3 and approval 5.

Every password, passphrase, TOTP secret, recovery code, API key secret
and provider credential in the seed is a made-up sample, never valid
anywhere: never reuse them as defaults.

| Section | What it holds | How a port loads it |
| --- | --- | --- |
| `version` | The seed's format, 1. | |
| `now` | The frozen instant. | The clock, for loading and for every case. |
| `client` | The address (`127.0.0.1`) and `User-Agent` every request of a case comes from. | The test client's. Audit entries and sign-ins record them. |
| `users` | Five panel accounts, by `id`: `ada` (Owner, two-factor on), `alan` (Admin, no two-factor: the policy requires it of Admins, so he must set it up first), `otto` (Operator, two-factor set up but not confirmed), `vera` (Viewer) and `nora` (a Viewer with no permission at all, `permissions: []`). `permissions` null is the role's preset. | `password` is **plaintext**: hash it on load as the port hashes passwords (PBKDF2-SHA256 in the ports; the PHP package uses its framework's hasher). `two_factor.secret` is the base32 TOTP secret: seal it as the port seals secrets; `confirmed_at` null is a setup begun and not confirmed. `recovery_codes` are plaintext: store them as the port stores recovery codes (hashed). `last_login_*`, `created_at` and `updated_at` as given. |
| `two_factor_policy` | The roles that must use two-factor authentication: `["admin"]`. | |
| `rules` | Allow and deny rules, for good and for a while, IPv4 and IPv6. | As given: `expires_at` null is for good, `attempts` and `last_attempt_at` the escalation's count. |
| `logs` | 360 firewall log entries over the week before `now`, oldest first, with varied actions, reasons, paths and agents. | In order: their ids are 1 to 360. |
| `audit` | 27 audit entries: sign-ins, changes, an agent's requests and their decisions. | As given; `before` and `after` are free-form objects. |
| `api_keys` | Three keys: an agent's key whose writes wait for approval (`otto`'s), a deploy key, an expired one. | `secret` is the plaintext secret: the key's token is `shd_{key_id}_{secret}`. Store it as the port stores key secrets (hashed). |
| `approvals` | Four requests of the agent's key: approved (with its `result`), rejected and two pending. | As given; `decided_by` is the account that decided. |
| `components` | Two components, both switched on, by `id`. | As given, `created_at` and `updated_at` included. |
| `pipeline` | The pipeline's order and switches: `component:1` first, `component:2` before `frequency`, `frequency` off, `cookie` and the components on. | The `pipeline.order`, `pipeline.enabled` and `pipeline.disabled` settings. |
| `settings` | Stored settings, by key, with the values `PUT /api/settings` takes: Cloudflare is the edge provider, with fake credentials. | As `PUT /api/settings` stores them: credentials sealed. |
| `edge.syncs` | The last edge sync's record, by provider name. | As the port records a sync; `held` is what the provider held after it. |
| `edge.cloudflare.items` | What the fake Cloudflare list holds when a case starts. | The fake provider's (see "Replaying the cases"). |
| `edge.published_ranges` | What the edge networks' published range lists answer: Cloudflare's list, and `aws` null for an address that answers 503. | The fake network's (see "Replaying the cases"). |
| `logo` | null: no logo uploaded, Shieldon's own. | |

The edge networks' own range lists are not in the seed: the PHP package
ships a snapshot of each (`cloudflare`, `aws`, `google` and `azure`, in
`src/Core/Http/EdgeRanges/*.php`, each with the date it was taken), and a port ships the same snapshot. The counts and
the "Shipped with Shieldon" dates of `getEdgeRanges`, `listEdgeRanges`,
`Edge.png` and `EdgeRanges.png` come from it, so the snapshot at
`UPSTREAM` is part of the contract: copy its addresses and dates as they
are (see "Updating from the PHP repository").

The addresses are those set aside for documentation (RFC 5737, RFC
3849), but the bans meant for the edge firewall. An edge provider is
never sent a reserved address (documentation ranges included: they are
excluded as `reserved`), so those bans need public addresses, and they
are in `1.0.0.0/24`. That block is **real, allocated address space**
(APNIC's, used by Cloudflare; `1.0.0.1` is a public resolver), chosen
only because the edge refuses every reserved range. In the cases it goes
nowhere: the edge provider is a fake and nothing reaches the network.
Do not reuse these bans outside the cases, and keep them out of
screenshots or documents meant to show real traffic.

## The cases

`cases/` holds one file per case, `{operationId}.json` for an
operation's main case and `{operationId}--{variant}.json` for the
others (`createRule--exists.json`). Every operation has at least one
case that succeeds, and the failures that matter: a guest (401, or a
redirect for a page), a missing CSRF token (419), a missing permission
(403), two-factor setup first (403), sudo mode (423), refused input
(422), nothing there (404), a conflict (409) and the rate limits (429).
A documented status no case reproduces is in `case-exceptions.json`,
with the reason (gate mode, a fault of the server's own storage or
queue, two requests at once).

A case is one JSON object:

```json
{
    "operationId": "createRule",
    "variant": "default",
    "description": "A ban for good; it is there afterwards.",
    "actor": {"user": "ada", "sudo": true},
    "steps": [
        {
            "operationId": "createRule",
            "request": {"method": "POST", "path": "/api/rules", "body": {"ip": "192.0.2.44", "type": "deny"}},
            "expected": {"status": 201, "headers": {"content-type": "application/json"}, "body": {"data": {"ip": "192.0.2.44"}}}
        },
        {
            "operationId": "getRule",
            "request": {"method": "GET", "path": "/api/rules/192.0.2.44"},
            "expected": {"status": 200, "headers": {"content-type": "application/json"}, "body": {"data": {"ip": "192.0.2.44"}}}
        }
    ]
}
```

(shortened: a file holds every header and the whole body). Every case
file fits `case.schema.json`, and `seed.json` fits `seed.schema.json`;
both use the subset of JSON Schema described in "Schemas", so a port
can check its inputs with the validator it uses for `openapi.json`. A change and
what it leaves behind are steps of one case, in order: the later steps
read the state the earlier ones made (the rule just created, the
session just ended, the audit entry just written). Every step names the
operation it calls, so a case's steps may call several.

### The actor

`actor.user` is a seed username, or null for a guest. Before the first
step the actor signs in through the API itself, as a person would:

1. `GET /api/auth/session`, as a guest: the session's cookie and its CSRF
   token (`csrf_token`). Every case starts with it, a guest's too.
2. `POST /api/auth/login` with the username and the seed's password;
   when the answer's `state` is `two_factor`, `POST /api/auth/two-factor`
   with the TOTP code of the seed's secret at the clock's time.

With `sudo` true (the default) the sign-in happens at `now`, so sudo mode
is on; with `sudo` false it happens 20 minutes before `now`, and the
clock is set to `now` afterwards: still signed in (a session lasts 30
minutes without a request), out of sudo mode (15 minutes). These
requests are not steps: nothing of theirs is compared, but what they do
(`last_login_at`, the `session.login` audit entry, a TOTP step used up)
is part of the state the steps see.

### Requests

A step's `request`:

| Field | What it is |
| --- | --- |
| `method`, `path` | The call. `path` is under the panel's path, which is `/shieldon` while the cases run; the query is not in it. |
| `query` | The query, by name (values are strings), when there is one. |
| `headers` | Headers to send on top of the defaults, or in their place (`Accept`). |
| `body` | A JSON body, sent as `Content-Type: application/json`. |
| `multipart` | A `multipart/form-data` body instead, by field: `{"filename", "base64"}` of a file. |
| `csrf` | false to leave out the CSRF token (the 419 cases). |

The defaults: `User-Agent` from the seed's `client`; under `/api/`,
`Accept: application/json` and `X-Requested-With: XMLHttpRequest`, as
the frontend sends them; elsewhere `Accept: text/html,application/xhtml+xml`,
as a browser does. Every request but a `GET` carries the session's
latest CSRF token in `X-CSRF-TOKEN`: the one the last answer gave, from
`csrf_token` (`Session`, or the password change's answer) or the shell's
bootstrap (`csrfToken`). The session's cookie goes with every request.

A step may also have:

- `advance`: seconds the clock moves forward before the step (a sign-in
  challenge that waited too long).
- `repeat`: how many times the request is sent; each answer is compared
  with `expected` (the rate limits: the requests before the 429).
- `capture`: values of the answer kept for later steps, by name: a dot
  path into the body (`"secret": "secret"`; a list index is a number).

and a request value may be a placeholder, the whole string:
`<capture:name>` is the value captured under that name, `<totp:name>` the
current TOTP code of the secret captured under it (a new two-factor
setup, confirmed in the next step).

### What is compared

A step's `expected`:

- `status`: the HTTP status.
- `headers`: by lower-case name, the headers of this list the answer
  carries, and only those: `content-type`, `location`, `cache-control`,
  `x-robots-tag`, `x-content-type-options`, `x-frame-options`,
  `content-security-policy`, `retry-after`, `x-ratelimit-limit` and
  `x-ratelimit-remaining`. Headers outside the list are not looked at.
  Of the list, the answer must carry every header `expected` names, with
  that value, and none it does not name, with these exceptions, which
  are not looked at even when the answer has them:
  - `content-type` on an answer without a body and on a redirect;
  - `x-ratelimit-limit` and `x-ratelimit-remaining` but on a 429;
  - `cache-control`, `x-robots-tag` and `x-content-type-options` but on
    a 200 HTML shell or a 200 logo image.

  The values compare as strings, after these: `content-type` is the
  media type alone, lower-case (`application/json`, no `charset`);
  `location` is the path and query alone, without scheme and host;
  `cache-control` is a set of directives, each trimmed and lower-cased,
  in any order (a case holds them sorted and joined by `, `:
  `no-cache, private`); `content-security-policy` is the set of
  policies of every such header the answer carries (a browser enforces
  each), in any order (a case holds them trimmed, sorted and joined by
  `, `: the logo's
  `default-src 'none'; style-src 'unsafe-inline'; sandbox, frame-ancestors 'none'`).
- One of: `body`, the JSON body; `html`, for an HTML shell, `bootstrap`
  the shell's `ShellBootstrap`; `bytes`, for an image, the `sha256` and
  `length` of its bytes; `empty`: true for no body. A 302 and an HTML
  error page have none of them: their body is not compared.

Bodies compare as JSON: an object has the same keys, in any order, each
with a matching value; a list the same items in the same order; an
integer is not a number with a fraction (`1` is not `1.0`). A port whose
JSON parser cannot tell the two apart (JavaScript's `JSON.parse`) checks
this on the answer's raw text, or with a parser that keeps the
difference; no case expects a number with a fraction today. A string of
the form below in `expected` is a placeholder, not a value:

| Placeholder | Matches |
| --- | --- |
| `<any>` | Any value. |
| `<any:string>`, `<any:integer>`, `<any:number>`, `<any:boolean>`, `<any:object>`, `<any:array>`, `<any:null>` | Any value of that type (`number` takes an integer too); `<any:string\|null>` either. |
| `<ecosystem>` | Any value: a field `openapi.json` marks `x-shieldon-ecosystem`, which the port fills with its own (see "What depends on the runtime"). |

The placeholders stand for what legitimately varies:

- the CSRF token (`csrf_token`, `csrfToken`), and what the server makes
  at random: a new TOTP secret and its URI, recovery codes, a new API
  key's prefix and token;
- the pipeline's `version`, wherever an answer gives it, which is opaque:
  a port computes its own;
- every text meant for a person, `message` and `error`, and the messages
  of a 422's `errors` (each field's list is `<any:array>`; its keys are
  compared): the server's words are its own (see "Requests and
  answers");
- the fields of the runtime: those marked `x-shieldon-ecosystem` (a
  pipeline stage's `class`, an app stage's `id`), and on the System page
  the rows, the storage entries and the health checks with their counts;
- what `GET /api/docs` says of the REST API and the MCP server
  themselves, a later phase: `api.version`, and `mcp.instructions`,
  `mcp.schemas`, `mcp.tools` and `mcp.hard_limits` (any value of their
  type); the rest of its answer, the URLs included, is compared;
- the REST API's own document (`getRestOpenApi`), a later phase too.

A case records `<ecosystem>` for every field marked
`x-shieldon-ecosystem` but two of `PipelineStage`, where it records the
PHP package's value. Its `id` is the contract's but for an app stage: a
built-in stage's (`ip`) and a component's (`component:1`) compare as
recorded. Its `description` is recorded as the reference wording: a
component's (`source` "panel", the text stored with it) compares as
recorded, and a built-in or an app stage's is the port's own, compared
as `<ecosystem>` (any string). So in `Pipeline.stages`, the answers of
`getPipeline`, `arrangePipeline` and `resetPipeline`, a port's replay
skips the `description` of a stage whose `source` is not "panel".

What is not a placeholder is the contract's, a port serves it as the
file records it. That includes the catalogues the frontend labels by id:
every setting of `GET /api/settings` with its type, constraints and
default, the pipeline's built-in stages with their ids (their English
descriptions are the reference, above), and each component stage's id (`component:1`), and the
scanner probes' groups and patterns (`GET /api/components/probes`). It
includes the logo's URL too: `/shieldon/logo?v=` and the first 16
lower-case hexadecimal digits of the SHA-256 of the bytes uploaded,
which are stored and served unchanged (the cases compare the bytes'
`sha256` and `length`).

Every answer is also checked against `openapi.json`: its status must be
one the operation documents, and its body must fit the schema given for
that status (an HTML shell's bootstrap, `ShellBootstrap`).

### Replaying the cases

Each case runs on its own, against a fresh state:

1. Empty stores, then `seed.json` loaded; the clock at `now`. The app
   is at `http://localhost`: every request is sent there, plain HTTP,
   `Host: localhost`, no port, the panel at `/shieldon`. Absolute URLs
   in the answers start with it (`http://localhost/shieldon/mcp`), so a
   port whose test client listens elsewhere (`127.0.0.1:<port>`) sends
   `Host: localhost` and, when its URLs come from configuration rather
   than the request, configures `http://localhost`.
2. CSRF checks on, as in production.
3. The edge provider's API is a fake: the Cloudflare Lists API (the
   calls the port's own Cloudflare driver makes, as Cloudflare documents
   them), for the seed's account `0123456789abcdef0123456789abcdef`,
   list `fedcba9876543210fedcba9876543210` and token
   `cf-token-AbC123_secret-value-xyz0987654321`, holding
   `edge.cloudflare.items`; a bulk operation completes at once. Any other
   token is answered 403.
4. The edge networks' published lists are fakes too:
   `https://api.cloudflare.com/client/v4/ips` answers
   `{"result": {"ipv4_cidrs": [...], "ipv6_cidrs": [...], "etag": "seed"},
   "success": true, "errors": [], "messages": []}` with
   `edge.published_ranges.cloudflare`, and
   `https://ip-ranges.amazonaws.com/ip-ranges.json` answers 503. Nothing
   else goes to the network.
5. A queued job (an edge sync) runs at once, before the answer.
6. The actor signs in, then the steps run in order.

Rate limits count from zero in each case, by the actor's address (the
seed's `client`), and the clock does not move between steps but where a
step says so.

### Writing the cases

The cases are written from the PHP panel: `tests/Laravel/Fixtures/PanelCases.php`
says who acts and what each step sends, and `tests/Laravel/PanelCasesTest.php`
runs each against the panel and records what it answers, the values
above made placeholders:

```sh
docker compose run --rm -T \
  -v "$PWD/contracts/panel/cases:/out" -e SHIELDON_PANEL_CASES_OUT=/out \
  php84-l13 vendor/bin/pest tests/Laravel/PanelCasesTest.php
```

Written so, a case the catalogue no longer has is deleted from the
folder. Without `SHIELDON_PANEL_CASES_OUT` the same test replays the files, as
a port does, and holds them to the catalogue (no file missing, none
left over, each request as `PanelCases` sends it) and to the document
(every operation and documented status covered, or in
`case-exceptions.json`). A case changed is a change to the contract:
it comes with a line in `CHANGELOG.md`.

## Screenshots

The cases say what the API answers; the screenshots say what the panel
looks like with those answers. `screenshots/` holds a baseline of each
page of the panel on the seed, taken in Chromium:

| Page | Path | Phone too |
| --- | --- | --- |
| Login | `/login` (a guest) | yes |
| Dashboard | `/` | yes |
| Rules | `/rules` | yes |
| Logs, Audit, Components, Settings, System | `/logs`, `/audit`, `/components`, `/settings`, `/system` | |
| Edge, EdgeBlocklist, EdgeRanges | `/edge`, `/edge/blocklist/cloudflare`, `/edge/ranges/cloudflare` | |
| Account, Users, ApiKeys, ApiDocs, Approvals | `/account`, `/users`, `/api-keys`, `/api-docs`, `/approvals` | |

`Rules.png` is the desktop one (1440 by 900 CSS pixels),
`Rules--mobile.png` the phone's (390 by 844, a touch screen); both are
the whole page, as tall as it is, at one device pixel per CSS pixel.
`pages.json` lists them, with the case each page takes its data from.

### The page cases

Each page has a case of its own, `getShellPage--screen-{page}` (the
login page's is `getLoginPage--screen-login`, the dashboard's
`getShellHome--screen-dashboard`): the page's shell, then exactly the
requests the frontend sends as the page loads, as it sends them, with its
queries (`GET /api/rules?page=1&per_page=25`, `GET
/api/approvals?page=1&per_page=25&status=pending`, `GET
/api/docs?locale=en`). They replay like every other case. A port that
answers them as recorded answers the pages as the PHP panel does, so the
screenshots match.

When the frontend asks for something else on load (a new query, a new
call), the screenshot harness's mock fails the page with "no case for
...", and `PanelCases::screens()` gets the request (see "Writing the
cases").

### The harness

`scripts/panel-screenshots.mjs`, in the PHP repository and copied into
each port, takes and compares the screenshots. It needs Node 22 or later
and a Chromium (`chromium`, `chromium-browser` or `google-chrome` on the
PATH, `$CHROMIUM` or `--chromium <path>`; Playwright's
`chrome-headless-shell` works too). It installs nothing: it drives
Chromium through the DevTools protocol over Node's own WebSocket, and
reads and writes PNG with `node:zlib`. That is why it is one file with no
`package.json`: nothing of it reaches the Composer package (`scripts/` is
export-ignored) or a port's runtime.

```sh
node scripts/panel-screenshots.mjs              # the mock, compared with the baselines
node scripts/panel-screenshots.mjs --update     # new baselines (PHP repository only)
node scripts/panel-screenshots.mjs --base-url http://127.0.0.1:8000 --out shots/port
node scripts/panel-screenshots.mjs --compare shots/port
node scripts/panel-screenshots.mjs --serve      # the mock alone, to click through
```

(`--help` lists the options: `--pages Login,Rules`, `--assets <dir>`,
`--baseline <dir>`, `--threshold`, `--fuzzy`, `--no-compare`.)

Without `--base-url` it serves the panel itself, from a mock server: the
shell as `resources/views/panel.blade.php` writes it, the built frontend
(`public/`, or `--assets <dir>` for a port's build, a folder with Vite's
`manifest.json`) under `/vendor/shieldon/`, and the API from `cases/`:
every successful `GET` a case sends on the fresh seed, as `ada` or as a
guest, before the case changes anything, by method, path and query (the
page cases first). Placeholders in those answers take the value
`openapi.json`'s example gives at the same place (a list item with an
`id`, the example's item of that id), or a plain value of their type.
Signing in is `verifyTwoFactor.json`'s: ada's password, then the code of
her TOTP secret at the seed's `now`. A request no case records is a miss:
the page fails. So is a request that does not come with the seed's
`client.user_agent` (below), and two cases answering one request
differently fail the run, rather than the first answer winning.

To make the screenshots the same from run to run and machine to machine,
every page runs with:

- the seed's client: every request, the page's own and the frontend's
  calls, sends `User-Agent: ShieldonContract/1.0` (`client.user_agent`),
  as the cases do, since the server records it at the sign-in;
- the clock frozen at the seed's `now` (`Date` does not move), the time
  zone UTC, the locale `en-US`, the panel in English;
- the light colour scheme, reduced motion, and no animation, transition
  or caret;
- the fonts pinned: the panel's `Inter` is Liberation Sans and its
  monospace (`SFMono-Regular`) Liberation Mono, DejaVu when they are
  missing (`fonts-liberation` on Debian and Ubuntu), all local, nothing
  downloaded; the run stops at once, naming the face, when Chromium has
  none of a face's fonts, rather than drawing every page in another;
- a fresh browser profile, no cache, hidden scrollbars, sRGB, no LCD
  text.

A page is taken once the network has been idle for half a second, no
spinner is left (`.animate-spin`, `aria-busy`), the frontend has replaced
the shell's "Loading" note and the fonts are loaded. A page fails when a
request answers 400 or more, a script throws, an alert (`role="alert"`)
shows, it ends on another path, or (the mock) a request has no case.

`node --test scripts/` runs the harness's own tests (the PNG code, the
comparison, the mock and the sign-in check), which need no Chromium.

### A port's screenshots

1. Start the port's panel as the cases run (see "Replaying the cases"):
   `seed.json` freshly loaded, the clock frozen at `now`, CSRF checks
   on, the fake edge provider, at `/shieldon`. The port must see the
   browser as the seed's client, `127.0.0.1`: listen on the loopback
   address and run the harness on the same machine (the same container,
   or a published port the server sees as `127.0.0.1`), or, behind a
   proxy or Docker's port mapping, make the port trust that proxy so it
   takes the client address from it. Its sign-in shows on `Audit.png`
   (the newest entry, address and `User-Agent`) and `Account.png` ("from
   127.0.0.1").
2. Take its screenshots:

   ```sh
   node scripts/panel-screenshots.mjs --base-url http://127.0.0.1:8000 --out shots/port --no-compare
   ```

   The browser asks for `http://localhost/shieldon/...` and Chromium
   resolves `localhost` to the address and port of `--base-url`, so the
   port sees `Host: localhost`, as in the cases, and its absolute URLs
   (`http://localhost/shieldon/mcp`) are those of the baselines.

   Signing in is a step of the harness, not of a case: it opens
   `/shieldon/login` as a guest (the login page's screenshots), then,
   from the page, `GET /api/auth/session` for the CSRF token, `POST
   /api/auth/login` with ada's username and password from `seed.json`
   and, as her answer is `two_factor`, `POST /api/auth/two-factor` with
   the code of her secret at the seed's `now` (it computes it: 676219).
   That is one sign-in for the whole run, as the cases' actor signs in:
   the TOTP step is used up once. Each request sends the seed's
   `User-Agent` (`ShieldonContract/1.0`), so when the port sees the
   browser at `127.0.0.1` it records the sign-in as the cases do: audit
   entry 28 (`session.login`, `127.0.0.1`, `ShieldonContract/1.0`) and
   `last_login_at` and `last_login_ip` (`now`, `127.0.0.1`). The harness
   checks that right after signing in, from the newest entry of `GET
   /api/audit`, and fails the run ("the server recorded the sign-in
   from ...") when the address or the `User-Agent` is another. The other
   pages follow, signed in.
3. Compare them with the mock's, taken in the same Chromium:

   ```sh
   node scripts/panel-screenshots.mjs --out shots/mock --no-compare
   node scripts/panel-screenshots.mjs --compare shots/port --baseline shots/mock
   ```

   or with the committed baselines, `--compare shots/port`, in the
   Chromium `browser.json` names. Another Chromium build anti-aliases
   text a little differently: against the committed baselines from
   another build, add `--fuzzy` (a pixel whose match is one pixel away is
   forgiven; it can miss a one-letter change, so the mock in the same
   Chromium is the better baseline).

The comparison is pixel by pixel. A pixel differs when a channel differs
by more than 16 of 255, or when it is in one image and not the other (a
page taller than the baseline). A screenshot fails when the share of
differing pixels outside the allow-list is above `--threshold`: 0 by
default (the mock in one Chromium gives the same pixels every time),
0.002 with `--fuzzy`. Each screenshot that differs has a diff image in
`<dir>/diff/`: the baseline faded, the differing pixels red, the regions
allowed blue.

### What may differ

`allowlist.json` lists what a port may show differently, each entry a
screenshot, its regions (CSS pixels from the top left, `x`, `y`, `width`
and, but for one that runs to the bottom, `height`) or `"all"`, and the
reason:

- `System.png`, all of it: the System page is the runtime's (its rows,
  storage entries and health checks are `x-shieldon-ecosystem`), and the
  mock fills it from `openapi.json`'s example.
- `ApiDocs.png`, all of it: the REST API's document and the MCP
  catalogue are a later phase ("Not settled here").
- The inspection stages on the dashboard (`Dashboard.status.stages`,
  the runtime's class names), and on the phone what follows them. On
  the desktop the region is the Setup card's right column, with room for
  five rows of stages (the seed shows two): a port whose stages take
  more rows grows the card and moves what follows, and that needs the
  region widened here.
- Whether the MCP server is ready, on the API keys page
  (`McpInfo.status`), and everything below it: the seed's `available`
  is a one-line badge, but `disabled` (a port without an MCP server
  yet) draws a taller notice that moves the rest of the page down, so
  the region runs from that line to the bottom, in the main column.
- The frontend's own words about the PHP package (see "The frontend's
  own words"), which a port words for its runtime, where a baseline
  shows them: `Settings.png` (`settings.intro`), `Edge.png`
  (`edgePage.intro`, `help.edge.sync_on_change`,
  `help.edge.skip_trusted_bots`, `edgePage.proxyNone`,
  `edgePage.proxyHint`), `EdgeRanges.png` (`ranges.intro`) and
  `Components.png` (`components.stored` and the descriptions of the
  stages `rule_list`, `honeypot`, `header`, `cookie` and
  `multi_session`). Each region starts at the top of the first such
  text, as the page draws it on the seed (on `Components.png`, of the
  row `components.stored` shares with a button centred on it). Each of
  these texts sits in the page's flow: a wording that takes more lines
  moves everything below it down, so each region runs to the bottom.

  A region that runs to the bottom of a desktop baseline holds the main
  column only (`x` 240, 1200 wide), and comes with a second one for the
  sidebar's foot (`x` 0, `y` 831, 240 wide, to the bottom). The
  sidebar's navigation does not move and stays compared; its foot is
  pinned to the bottom of a sidebar as tall as the page, so it moves
  with the page's height, and 831 (the screen's 900 less the foot's 69)
  is the highest it can sit, whether a port's wording makes the page
  longer or shorter. On `Edge.png` a third region holds the right end
  of the page head (`x` 1296 to the edge, `y` 128 to 148): its button
  sits at the bottom of the head, beside `edgePage.intro`, and an intro
  in fewer lines moves it up, as high as `y` 132. No other baseline shows
  one outside a region allowed already (`System.png`, `ApiDocs.png`,
  the MCP status of `ApiKeys.png`): `EdgeBlocklist.png` has none
  (`blocklist.keepBanNote` is in the removal dialog), and the scanner
  probes' `probes.intro` is closed on `Components.png`.

Everything else is the contract's: the same data, the same frontend, the
same pixels. A difference that is meant (a field marked
`x-shieldon-ecosystem` that a page shows, a word of the frontend's
about the PHP package) is added to the allow-list here, in the PHP
repository, with its reason; never in a port's copy.

### Taking new baselines

In the PHP repository, after a change to the frontend, the seed or a
page case: rebuild the frontend (`npm run build` in `resources/panel`),
write the cases again, then

```sh
node scripts/panel-screenshots.mjs --update
```

takes every screenshot and `browser.json` in a temporary folder and
copies them over the baselines only when every page rendered cleanly
(a failed run leaves the baselines as they were and says where its
screenshots are). Look at each one (a page
fully drawn, the seed's data, no spinner, no error), and note the change
in `CHANGELOG.md`. `tests/Laravel/PanelScreenshotsTest.php` holds the
folder together: a screenshot for each page and viewport of `pages.json`
at its width and nothing else, each page's case there and asking for the
page first, and every allow-list entry naming a screenshot, with regions
inside it and a reason, and the sign-in the baselines show being the
seed's client, as the harness presents it.

## Updating from the PHP repository

A port records the PHP commit it copied in `contracts/panel/UPSTREAM`.
What changed since then, in the PHP repository:

```sh
UPSTREAM=$(cat ../shieldon.py/contracts/panel/UPSTREAM)   # the port's
git log --oneline "$UPSTREAM"..HEAD -- contracts/panel resources/panel scripts/panel-screenshots.mjs src/Core/Http/EdgeRanges
git diff --stat "$UPSTREAM" HEAD -- contracts/panel resources/panel scripts/panel-screenshots.mjs src/Core/Http/EdgeRanges
git diff "$UPSTREAM" HEAD -- contracts/panel/openapi.json contracts/panel/CHANGELOG.md src/Core/Http/EdgeRanges
```

and whether the port's copy was edited since, which it must not be (run
from the PHP repository; `PORT` is the port's checkout):

```sh
PORT=../shieldon.py
for path in contracts/panel resources/panel scripts/panel-screenshots.mjs; do
  git ls-tree -r --name-only "$UPSTREAM" -- "$path" | while read -r file; do
    git show "$UPSTREAM:$file" | cmp -s - "$PORT/$file" || echo "differs: $file"
  done
done
```

That covers the whole of `resources/panel` as committed (`package.json`
and its lock file, the Vite, TypeScript and ESLint configuration,
`public/`, `src/` and `test/`), not `node_modules/` or a build, which
git does not hold. (`git
archive` would leave the folders out: `/contracts`, `/resources/panel`
and `/scripts` are export-ignored for Composer.) To update: read
`CHANGELOG.md` from the port's version up, copy the three again from
`HEAD`, take over any change to `src/Core/Http/EdgeRanges` (the bundled
range lists and their dates, see "The seed") into the port's own
snapshot, word the keys of "The frontend's own words" again for the
port in its copy of `resources/panel/src/i18n`, write `HEAD`'s full
hash to `UPSTREAM`, replay the cases and take the screenshots.

The locale files of `resources/panel/src/i18n` are the one place the
check above finds a port's copy different by design: they may differ
from `UPSTREAM` in the values of those keys, and in nothing else.

## Not settled here

- The REST API v1 and the MCP server: a later phase. Of the endpoints
  that describe them, `GET /api/docs` is settled but for their
  catalogues (the REST API's version, the MCP server's instructions,
  tools and limits, placeholders in the cases), and
  `GET /api/docs/openapi.json` is any object.
- The texts of the messages are English and stable, but not frozen: the
  frontend never matches on them, only on statuses, `reason`, `errors`
  keys, `stale` and `findings`.
- The System page's rows, storage entries and health checks: each
  runtime has its own (see "What depends on the runtime"). The other
  catalogues the frontend labels by id, the settings, the pipeline's
  stages and the scanner probes, are settled: the cases fix them (see
  "What is compared").
- Where the frontend's words about the PHP package come from (see "The
  frontend's own words"): for now each port words them in its copy.
