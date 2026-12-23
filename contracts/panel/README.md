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
| `README.md` | This file: the conventions the document leans on, the shell bootstrap, the seed and the cases. |
| `CHANGELOG.md` | What changed in the contract, by `info.version`. |
| `seed.json` | The sample data every case starts from, as domain records (see "The seed"). |
| `seed.schema.json` | The JSON Schema `seed.json` fits. |
| `cases/` | The golden cases: requests, in order, and what the panel answers (see "The cases"). |
| `case.schema.json` | The JSON Schema every file of `cases/` fits. |
| `case-exceptions.json` | The statuses `openapi.json` documents that no case can reproduce, each with the reason. |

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
5. Replay every case of `cases/` against the port, each on a freshly
   loaded `seed.json` (see "Replaying the cases"): the port serves the
   contract when each answers as its file records.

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
  `no-cache, private`).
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

What is not a placeholder is the contract's, a port serves it as the
file records it. That includes the catalogues the frontend labels by id:
every setting of `GET /api/settings` with its type, constraints and
default, the pipeline's built-in stages with their ids and English
descriptions, and each component stage's id (`component:1`), and the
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
- The frontend's words about the PHP package (above).
