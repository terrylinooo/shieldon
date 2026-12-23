# The Shieldon Panel API contract

This folder is the contract between the Shieldon admin panel's frontend
(`resources/panel`, React 19, TypeScript and Tailwind 4) and the server
behind it. The PHP package (`src/Laravel`) serves it today; the Python,
TypeScript and Go ports of Shieldon serve the same API, so the frontend,
copied unchanged into each port, works the same everywhere. What the
server answers about its own runtime, and a few words the frontend
itself writes about the PHP package, differ (see "What depends on the
runtime").

It says what the frontend sends and what it reads, not how a server does
it: a port implements it in its own language and framework.

## Files

| File | What it is |
| --- | --- |
| `openapi.json` | Every route of the panel as an OpenAPI 3.1.0 document: the JSON API, the HTML pages and the logo. |
| `README.md` | This file: the conventions the document leans on, and the shell bootstrap. |
| `CHANGELOG.md` | What changed in the contract, by `info.version`. |

## How a port uses it

1. Copy this folder verbatim into the port, at `contracts/panel/`. Do not
   edit the copy: a change to the contract is made here, in the PHP
   repository, first.
2. Record the commit of the PHP repository it was copied from, in
   `contracts/panel/UPSTREAM` in the port (one line, the full commit
   hash). Updating the contract is copying the folder again from a newer
   commit and changing that line.
3. Copy `resources/panel` with it, from the same commit.
4. Read `CHANGELOG.md` for what changed since the version the port
   had: it names the operations and schemas touched.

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

Every change to `openapi.json` or this file comes with a line in
`CHANGELOG.md` and, unless it is a patch, a new `info.version`. The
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
| 429 | `Throttled` | A route's rate limit (`Retry-After`, `X-RateLimit-Limit`, `X-RateLimit-Remaining`), or the sign-in throttle (`reason` "throttled", `retry_after`). |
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
clears nothing. Past any of them the answer is 429 with `reason` "throttled" and
`retry_after`.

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
commands, `config/shieldon.php`, `.env`, `laravel/mcp`, Laravel's
TrustProxies. In English, the keys are `edge.unreadable`,
`edgePage.proxyNone`, `blocklist.keepBanNote`, `ranges.manualList`,
`secret.hintConfig`, `components.how.config`, `components.stored`,
`components.fromConfig`, `components.resetConfirm`,
`components.resetDone`, `probes.intro`, `stage.honeypot.description`,
`stage.header.description`, `logo.configured`, `mcp.disabledHint`,
`mcp.notInstalledHint`, `mcp.notRoutedHint`, `mcp.install`,
`system.intro`, `system.configCached`, `system.routesCached`,
`system.healthIntro`, `system.healthNetworkIntro`, `system.envVar`,
`system.storageIntro`, `system.storage.settings.what`,
`system.storage.hint.per_request`, `system.storage.hint.undefined`,
`system.hint.restNotRouted`, `system.row.php`, `system.row.laravel`,
`system.row.environment`, `system.row.mcp_package`,
`apiDocs.disabledHint`, `apiDocs.notRoutedHint` and
`apiDocs.mcp.noSchemas`. A port copied today shows them as they are. A
later stage settles them: either the frontend takes these texts from the
server, or the contract gives each port's words for them.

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

## Not settled here

- The REST API v1 and the MCP server, and the endpoints that describe
  them (`GET /api/docs`, `GET /api/docs/openapi.json`) as far as a port
  without them goes: a later phase.
- The texts of the messages are English and stable, but not frozen: the
  frontend never matches on them, only on statuses, `reason`, `errors`
  keys, `stale` and `findings`.
- The data catalogues the frontend labels by id: the settings' keys
  (`GET /api/settings`, `Setting.key`), the pipeline's stage ids, the
  scanner probes' groups (`GET /api/components/probes`) and the System
  page's row ids. The document gives their shape and the PHP package's
  examples; a later stage fixes the lists a port serves.
- The frontend's words about the PHP package (above).
