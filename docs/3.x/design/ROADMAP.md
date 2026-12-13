# Shieldon 3.x roadmap

[All documentation](../README.md)

Phase 0 (tooling, Core and Laravel skeletons, Docker matrix) is done.
Each phase below must pass code review and architecture review at 9.5/10
before the next one starts. The legacy code in `src/Firewall`, `templates/`
and `localization/` is the reference for behaviour being ported.

Scope decisions: the XSS input filter and the HTTP basic-auth middleware from
2.x are not ported (Laravel escapes output and ships `auth.basic`). Framework
integrations other than Laravel are gone: plain PHP and WordPress use Core
directly. Notifications replace `shieldon/messenger`: Laravel sends them
through Laravel Notifications, and Core ships `Shieldon\Core\Alerts` (Slack,
Discord and Telegram over PSR-18, throttled through the `CounterStore`) for
setups without Laravel.

- [Phase 1: Core inspection](#phase-1-core-inspection)
- [Phase 2: Storage](#phase-2-storage)
- [Phase 3: Challenges and visitor-facing pages](#phase-3-challenges-and-visitor-facing-pages)
- [Phase 4: Actions, events, CLI, notifications](#phase-4-actions-events-cli-notifications)
- [Phase 5: Admin panel](#phase-5-admin-panel)
- [Phase 6: Cleanup and release preparation](#phase-6-cleanup-and-release-preparation)
- [Alerts (after 3.0)](#alerts-after-30)
- [Edge firewalls (after 3.0)](#edge-firewalls-after-30)
- [Panel accounts (done)](#panel-accounts-done)
- [API keys and REST API v1 (done)](#api-keys-and-rest-api-v1-done)
- [Audit log (done)](#audit-log-done)
- [AI agents and MCP (done)](#ai-agents-and-mcp-done)
- [System page (done)](#system-page-done)
- [API docs and the account menu in the panel (done)](#api-docs-and-the-account-menu-in-the-panel-done)
- [Several servers (done)](#several-servers-done)
- [Self-hosted CAPTCHAs](#self-hosted-captchas)
- [Rule components (done)](#rule-components-done)

## Phase 1: Core inspection

- Rules as `Stage`s: `IpRule` (allow/deny lists, IPv4/IPv6 CIDR),
  `UserAgentRule`, `HeaderRule`, `RdnsRule` (with a resolver interface so tests
  need no DNS), `TrustedBotRule` (search engines and social networks verified by
  reverse + forward DNS).
- Filters as `Stage`s backed by a `CounterStore` contract: `FrequencyFilter`
  (per second, minute, hour, day limits), `CookieFilter` (JS cookie check),
  `RefererFilter`, `SessionLimitFilter` (online visitor cap, returns `queue`).
- A `Clock` contract so time is testable.
- `Reason` enum covers every 2.x reason that still applies.
- `Shieldon\Core\Http\VisitorFactory::fromGlobals()` and `fromServerRequest()`
  (PSR-7) with trusted-proxy handling.
- In-memory `CounterStore` for tests and simple setups.
- Laravel: stages configurable in `config/shieldon.php` with sensible defaults
  and options per stage.
- Tests for every rule and filter, including edge cases (IPv6, malformed
  headers, spoofed proxy headers, counter windows).

## Phase 2: Storage

- Contracts: `RuleRepository` (manual and automatic bans with expiry and
  escalation count), `CounterStore`, `LogRepository`, `SettingsRepository`.
- Core implementations: PDO (MySQL, SQLite, PostgreSQL) and PSR-16, with safe
  identifiers and atomic operations; in-memory fakes.
- Laravel implementations: Eloquent repositories, cache-backed counter store
  using atomic `increment`, migrations under `database/migrations`.
- One contract test suite run against every implementation.
- Escalation: repeated temporary bans become a permanent ban (2.x behaviour).

## Phase 3: Challenges and visitor-facing pages

- `CaptchaInterface` with reCAPTCHA v2/v3, Cloudflare Turnstile, and an image
  CAPTCHA (GD) in Core; `CaptchaManager` in Laravel.
- Challenge flow: a `challenge` verdict shows a CAPTCHA page; passing it lifts
  the temporary ban (Action `ResolveChallenge`). Acceptance: a test proves that
  passing the challenge deletes the visitor's `TemporaryDeny` rule and the next
  request is allowed. Until then, a visitor who trips a filter stays challenged
  for `bans.temporary_seconds` (an hour by default) with no way out, as in 2.x
  without a CAPTCHA.
- Publishable Blade views: challenge, rejection, queue (online limit). Accessible
  (labels, `alt`, `aria-live`, focus, contrast), dark mode, no internal reason
  codes by default, an optional contact link for false positives.
- Translations: en, zh_TW, zh_CN, ja.
- JSON responses for API clients, with `Retry-After` where it applies.
  Acceptance: a test proves that responses (HTML and JSON) take only
  whitelisted keys such as `retry_after` from `Verdict::$context`; internal
  keys such as `RuleListRule::STORED_RULE` and the verdict detail never reach
  the visitor.

## Phase 4: Actions, events, CLI, notifications

- Actions: `BanIp`, `UnbanIp`, `UpdateSettings`, `ResetCounters`,
  `ResolveChallenge`, `PruneExpired`.
- Events and queued listeners: logging to `LogRepository`, notifications through
  Laravel Notifications (mail, Slack; others via standard channels). Outside
  Laravel, `Shieldon\Core\Alerts` turns the same events into Slack, Discord
  and Telegram alerts.
- Artisan: `shieldon:install` (publishes config and assets; the
  migrations run from the package),
  `shieldon:doctor` (checks storage, cache, config, and that the Shieldon
  tables exist and are migrated; with `RuleListRule` in the default stages,
  missing tables or an unreachable database fail every request closed, so the
  doctor must report it plainly; it also builds the configured CAPTCHA driver,
  so a missing GD extension for the default `image` driver, a missing
  `APP_KEY` or empty provider keys show up there and not as a 500 for the
  first challenged visitor), `shieldon:ban`,
  `shieldon:unban`, `shieldon:list`, `shieldon:prune` (schedulable).
- `ResetCounters` resets stages through `InspectionPipeline::reset()`, as
  `ResolveChallenge` does. Decided: `CounterStore::forgetPool()` empties a
  pool, so `MultiSessionFilter` is `Resettable` and a solved CAPTCHA starts
  the client's session count over. (Removing one member would not help: the
  client's other sessions still hold the places before it.)
- Facade `Shieldon`.
- Settings: `config/shieldon.php` merged with `SettingsRepository` into a typed,
  validated `Settings` object.

## Phase 5: Admin panel

- JSON API under a configurable path, behind the panel's own sign-in (or
  the `viewShieldon` Gate in gate mode) and Laravel session auth with CSRF: dashboard stats, rules CRUD, logs with
  filters and pagination, settings read and update.
- React 19 + TypeScript + Tailwind CSS 4 + Vite SPA in `resources/panel`:
  dashboard, rules, logs, settings. Accessible, light only (no dark mode), i18n.
- Built assets in `public/`, published by `shieldon:install`; a Blade shell
  view serves the SPA.
- API feature tests; frontend lint, typecheck, Vitest component tests, build.

## Phase 6: Cleanup and release preparation

- Delete `src/Firewall`, legacy tests, `templates/`, `assets/`,
  `localization/`, `autoload.php`, root `config.php` and `config.json`,
  `bin/`, `tests/Fixture`, and the legacy `shieldon/*` and `psr/http-*`
  dependencies; `phpcs.xml`.
- `shieldon:migrate-config` to convert a 2.x `config.json` into 3.x settings.
- README rewritten for 3.x (install, quick start, configuration, extending,
  WordPress / plain PHP usage of Core), `UPGRADE.md`, `CHANGELOG.md`. The
  README says that the default stages read the database on every request,
  so the migration must run before the middleware is enabled and a database
  outage fails requests closed.
- Consider keying temporary bans and escalation on the IPv6 /64 that
  `FrequencyFilter` counts by, so rotating addresses inside one /64 does not
  dodge a ban (2.x bans single addresses too).
- If the pool member format changes after 3.0, note in CHANGELOG that pool
  entries in the old format are counted until their TTL expires.
- Everything green on the full matrix; version constant and composer metadata
  updated.
- Revisit `Dialect::upsert()`: MySQL's `VALUES(col)` is deprecated since 8.0.20;
  move to the row alias (`INSERT ... AS new`) if MySQL 5.7 and MariaDB are no
  longer supported by then.

Phase 6 decisions:

- IPv6 bans stay per address. The filters already count a `/64` as one
  client, so a client rotating addresses inside it trips them again at
  once; keying the stored bans on the network would also ban everyone who
  shares it, and escalation would make that permanent. Listed under known
  limitations in the README and CHANGELOG.
- `Dialect::upsert()` keeps `VALUES(col)`: MariaDB is supported (Laravel
  supports it and the migration handles it), and it has no row alias.
- The pool member format did not change before 3.0.0, so the CHANGELOG has
  nothing to say about old pool entries yet. Keep the note for later
  releases.
- `psr/http-message`, `psr/http-factory` and `psr/http-client` moved to
  `require-dev` and `suggest` rather than being dropped: Core names them in
  `VisitorFactory::fromServerRequest()` and `Psr18FormPoster`, and only
  callers that already have them reach that code.

## Alerts (after 3.0)

P1 (done): `Shieldon\Core\Alerts` for plain PHP and WordPress. `Alert`,
the `AlertSender`, `AlertWriter` and `WebhookPoster` contracts, Slack,
Discord and Telegram senders on `Psr18WebhookPoster`, `AlertThrottle` on
`CounterStore` + `Clock` (one alert per kind per window, then one summary,
late summaries kept for `lookback` windows and summed into one),
`AlertChannels::build()` and `fromSettings()` (a malformed setting drops
its channel, not the request; empty settings leave theirs out), and `SendBanAlerts`, a PSR-14 listener for `IpBanned` and
`BanEscalated`. The three senders' payloads are static
(`TelegramBotSender::payload($alert, $chatId)` too), so a framework layer
can reuse them without building a sender. One piece of P2 was done early,
on purpose: Laravel's `FirewallAlert::toSlackWebhook()` already returns
`SlackWebhookSender::payload()`, so the two Slack payloads cannot drift
apart (a custom kind passes no `AlertKind`).

P2 (Laravel, done):

- Telegram and Discord routes in `shieldon.notifications`, through a
  `WebhookPoster` on Laravel's HTTP client so `Http::fake()` works and the
  Core senders, with their payloads and escaping, are reused as they are.
- `SendFirewallAlert` and `FirewallAlert` use `AlertKind` (and
  `AlertKind::fromEvent()`) instead of their own string constants and
  `match`, and `AlertThrottle` for flood protection, configurable window,
  with a scope of its own (`laravel`) so it never shares counts with a
  Core listener on the same store.
- `php artisan shieldon:alert-test`, on `AlertChannels::send()` and the
  test alert, reporting each channel's `AlertFailed` message; it and
  `shieldon:doctor` build the senders directly, so their strict
  constructors report a malformed setting (`InvalidAlertSetting`).
- `SlackWebhookChannel` posts through `SlackWebhookSender` and drops its
  own https check.
- The Laravel routes come from `AlertChannels::fromSettings()`, given the
  `shieldon.notifications` values, so the settings-to-channels mapping
  lives once, in Core.
- Alerts are sent from a queued job (or after the response), so the
  banned request does not wait for the channels.
- One set of wordings: the Laravel translations and
  `AlertComposer::MESSAGES` share their keys and English text (a test in
  `NotificationsTest` checks it); build the Core composer's messages from
  the translator so other languages follow too.

P2 decisions:

- The Laravel notification channels keep the routes' secrets out of the
  queue: the listener routes Slack, Discord and Telegram to
  `AlertRoutes::CONFIGURED` and the channel reads the configuration when
  it sends. A route given directly (`Notification::route('discord',
  $url)`) still works.
- Summaries go out by a delayed `SendAlertSummaries` job, queued once per
  window (claimed in the counter store) when a window first holds an
  alert back, so Laravel needs no scheduled command for them. On SQS the
  window must stay within its 15-minute delay limit (documented).
- `FirewallAlert`'s ban kind constants are gone (3.0 is unreleased): its
  `kind` is an `AlertKind` value, `summary.<kind>` or `test`.
  `toSlackWebhook()` is final, because the channel posts what Core writes
  from `toAlert()`, which subclasses override instead.
- `AlertComposer` gained an optional `url`, so Laravel's "Site" line keeps
  the app's URL ("Shop (https://shop.test)") without it in the subject.
- `shieldon.notifications.locale` null keeps meaning the app's current
  locale: `App::setLocale()` also rewrites `app.locale`, so the
  configured locale cannot be told apart from a visitor's. The config and
  README say to set it when a middleware switches the locale per visitor.

## Edge firewalls (after 3.0)

Design: [EDGE.md](EDGE.md); setup: [Edge firewalls](../edge-firewalls.md). Decided: only permanent bans are
pushed; the sync reconciles (desired set diffed against the provider's,
applied in batches, dry run) instead of streaming changes; no cloud SDK
dependencies; no system layer (nftables, iptables): it needs root, and
behind a proxy it would block the proxy. A single server reached
directly can use fail2ban ([fail2ban](../fail2ban.md)).

P1 (Core, done): the `EdgeBlocklist` and `EdgeHttp` contracts, `EdgeEntry`
and `EdgeSet`, `EdgeSafety` (special-purpose ranges, never-block
addresses, the allow list, verified crawlers through
`TrustedBotRule::isVerified()`), `DesiredBlocklist` (active `Deny` rules,
most recent first, capped), `EdgeSync` with per-provider
`EdgeSyncResult`s and redacted errors, `EdgeProviders::fromSettings()`,
`Psr18EdgeHttp`, and the Cloudflare driver (`CloudflareIpList`: Lists API,
cursor pagination, bulk operations polled one at a time).

P1 decisions:

- "Permanent bans" are the active `RuleType::Deny` rules, manual bans with
  an expiry included: they block at the firewall until they expire, and
  the next sync after that removes them from the edge.
- The sync owns the provider's list: entries it did not put there are
  removed, so a hand edit converges and the setup asks for a list of its
  own.
- A failure to read the bans or to run a safety check pushes nothing, so a
  half-read set never empties the edge.
- Removals are applied before additions, so a full list has room.
- `Alerts\Secret` is reused for the edge credentials; its refusal to
  serialize now speaks of secrets in general.

P2 (Core, done): the AWS WAF driver (`AwsWafIpSets`: one IPv4 and one
IPv6 IP set, `GetIPSet`/`UpdateIPSet` with the lock token, signed by
`AwsSigV4`, checked against the AWS SigV4 test suite), the Google Cloud
Armor driver (`GoogleAddressGroups`: one address group per address
version, `addItems`/`removeItems` with their operations polled, signed in
by `GoogleServiceAccount`'s JWT), the Azure WAF driver (`AzureWafPolicy`:
Front Door or Application Gateway policy, Shieldon's IPMatch rules split
600 or 540 ranges a rule, signed in by `AzureClientCredentials`), and
their keys in `EdgeProviders::fromSettings()`.

P2 decisions:

- AWS `UpdateIPSet` and the Azure policy PUT replace the whole list or
  policy, so `apply()` reads it again and applies the batch to what it
  holds then, rather than writing the set it read at the start of the
  run: a hand edit made meanwhile is kept for the next run to judge, and
  the AWS description, which `UpdateIPSet` would otherwise clear, is sent
  back. A stale lock token (AWS) or a conflict (Azure, 409 or 412) is
  read and tried again, three tries in all.
- Azure documents the policy's `etag` but no `If-Match` parameter; the
  driver sends it anyway and handles a refusal, and says in EDGE.md that
  without a check the last write wins until the next run.
- Front Door rules compare `SocketAddr` by default (the connecting
  address, which a client cannot forge, sent on as `X-Azure-SocketIP`;
  the P4 Front Door preset reads that header, not `X-Azure-ClientIP`);
  IPv6 is off on Front Door until asked for, since its reference does
  not say `IPMatch` takes it, and Application Gateway's `IPMatch` is
  IPv4 only.
- Access tokens (Google, Azure) are kept in memory in the driver and
  fetched again a minute before they expire; nothing is written to a
  cache, so a token never outlives the process.
- A Google key file's `token_uri` is not followed: the JWT goes to
  Google's documented endpoint only.
- `EdgeHttp::send()`'s body is a `#[SensitiveParameter]` now, since a
  sign-in carries the client secret in it.

P3 (Laravel, done): the `shieldon.edge` config and `.env` keys
(`EdgeSetup`), `HttpEdgeHttp`, `shieldon:edge-sync [--dry-run]`, the
queued `SyncEdgeFirewall` job behind `QueueEdgeSync`, one cache lock for
both (`EdgeRunner`), `shieldon:doctor [--edge]`, the `EdgeStateRepository`
contract (in memory, PDO, Laravel DB; the `SyncEdge` action and the
`EdgeSynced` event) behind the panel's edge card and per-rule badge, and
the trusted-proxy presets (`TrustedEdge`, `EdgeRanges`,
`VisitorFactory::forEdge()`, `shieldon.trusted_proxies`,
`shieldon:edge-ranges`).

P3 decisions:

- Only the last run of each provider and the entries it held are kept,
  not a history; a dry run is not recorded. A rule's state at the edge is
  those entries plus a live safety check, so a ban added to
  `never_block` shows as kept off at once.
- The busy lock is not a failure (exit 0, or the job queues a new one
  30 seconds later instead of releasing itself, which a job of one try
  cannot do), and the job is never retried: the next scheduled run
  converges anyway.
- A rule's state on the Rules page asks each built driver's
  `normalize()`, so a ban a provider cannot hold (an IPv6 ban without an
  IPv6 set) shows as kept off it ("unsupported"), not as waiting.
- One preset at a time, since the edges send different headers; `gcp`
  is accepted for `google`, the driver's name, in the presets and in
  `shieldon.edge.drivers`. Laravel's `TrustProxies` is left alone: the
  preset changes only the address Shieldon sees.
- The Google preset skips the load balancer's appended address only after
  a hop from Google's ranges, so a reverse proxy in front of PHP does not
  shift the client.
- Azure publishes its service tags behind a download page, so
  `shieldon:edge-ranges azure` takes `--file`; Google documents its
  ranges in prose, so they change with a release.
- No system layer (nftables): fail2ban reading a log of bans covers a
  single server reached directly ([fail2ban](../fail2ban.md)).

## Panel accounts (done)

The panel signs in with accounts of its own: a permission matrix with
Owner, Admin, Operator and Viewer presets, TOTP two-factor authentication
with recovery codes, sudo mode for sensitive changes, and
`shieldon:admin`. Gate mode keeps the app's users as an option.

Future work:

- Passkeys (WebAuthn) as a second factor, and as a way to sign in
  without a password.
- A logs export endpoint for `logs:export`, which is in the matrix ahead
  of it.

## API keys and REST API v1 (done)

API keys made on the panel's API keys page (`api_keys:*`), and a REST
API at `{panel.path}/api/v1` for scripts and agents: the dashboard, the
rules, the logs, the edge firewalls (status, sync, test, blocklists),
the settings in force and the audit log, with an OpenAPI 3.1 document
(`/api/v1/openapi.json`, committed as [openapi.json](../openapi.json)).

Decisions:

- A key is `shd_` + a 16-character public id + `_` + a 40-character
  secret. The prefix and the fixed shape let secret scanners match it;
  the public id finds the row and names the key in the audit log, so the
  secret is compared once, in constant time, against its SHA-256 hash.
  A fast hash is enough for 238 bits of randomness; a password hash
  would only slow every request.
- The scopes a key can hold are the permissions the API serves
  (`ApiKeys::SCOPES`), intersected with its maker's permissions when it
  is made and again on every request. Accounts, keys, settings changes
  and edge credentials are not among them: they need sudo mode, which a
  key cannot give. So no key can make another key, and a leaked key
  cannot change who gets in.
- A key acts as its account would, through the same `PanelActor`: if
  the account must set up a second factor first, its keys can do
  nothing until it does. Deleting an account deletes its keys in the
  same transaction, so no key can come back for a later account given
  the same id (some databases reuse the highest id after a restart). A
  key that never expires needs its account to be an Owner on every
  request, not only when it is made.
- The API's endpoints are the panel's controllers on routes of their
  own, so a change made with a key runs the same validation, Core
  Action and audit entry as one made in the panel. Its responses are
  the panel's; only errors are reshaped into one form.
- Every key can be seen (`api_keys:view`, never its secret) and revoked
  (`api_keys:delete`) by those allowed to, not only by its maker: in an
  incident anyone who may revoke keys should be able to. Revoking
  deletes the row; the audit log keeps what it was. `api_keys:update`
  has no endpoint yet.
- The last use is written at most once a minute per key (or when the
  address changes), so a busy script does not write on every request.
- Keys belong to the panel's own accounts: in gate mode the API and the
  page are not found. A key per app user would need the app's user
  provider on every request.
- A refused key is recorded only when its id exists (wrong secret,
  expired, wrong address, account gone), so made-up tokens cannot fill
  the log; refusals are limited per address (20 a minute).

Future work:

- Endpoints for `logs:export`, the edge ranges (`edge:update`) and
  settings changes, with a way to confirm sensitive ones.
- Renaming a key or changing its allow list (`api_keys:update`), and
  rotating one without a gap.

## Audit log (done)

Who changed what: every change made in the panel and by `shieldon:admin`,
`shieldon:ban` and `shieldon:unban`, and every sign-in, failed or not, in
`shieldon_audit`, read on the panel's Audit log page (`audit:view`) and
pruned by `shieldon:prune` (`shieldon.audit.retention_days`, 365).

Decisions:

- The log is Laravel's own (`AuditStore`), as the accounts it names are:
  it records who used the Laravel panel and its commands. If another
  integration needs one, it moves behind a Core contract.
- It is written at the entry points, next to the permission each one
  declares, after the change succeeds; Core's Actions stay unaware of who
  calls them. Changes with no person behind them are not audited: a
  filter's ban (in the logs), the facade called by the app's code, and
  the commands meant for the scheduler (`shieldon:edge-sync`,
  `shieldon:edge-ranges`, `shieldon:prune`).
- Synchronous, one insert per change: the panel is not the hot path, and
  a queued write could be lost. A failed write is reported, never undoing
  a change already made or locking administrators out.
- Secrets never reach it: an edge credential is recorded only as set,
  cleared or forgotten, by key, and any value under a secret's key is
  redacted as a second line. A failed sign-in records the username tried,
  never the password.
- A sign-in or sudo confirmation records the second factor used: an
  app code, or a recovery code and how many are left (a recovery code
  in use means a lost phone or a leaked code). Never the code itself.
- Saving an account or the two-factor requirement without a change
  writes no entry, as settings already do: the log holds changes, not
  clicks on Save.
- What the log keeps of a rule or an account is in one place
  (`AuditedValues`), shared by the panel, the commands and later the
  API and MCP, so every entry point records the same shape.
- A sign-in throttled before the password is checked is not recorded
  (its earlier failures are); the throttle itself limits how many there
  can be.

Future work:

- An export of the audit log, and sending entries to a SIEM.

## AI agents and MCP (done)

An MCP server at `{panel.path}/mcp` for AI agents, on the same API keys
as the REST API, with guardrails: `dry_run` on every write tool, keys
whose writes wait for a person's approval on the panel's Approvals page
(`approvals:*`), hard limits on what a key may ban, and a cap on bans an
hour per key. See [AI agents and MCP](../mcp.md).

Decisions:

- Built on the official `laravel/mcp` (suggested, in `require-dev` for
  the tests, never required): it brings the Streamable HTTP transport,
  JSON-RPC, tool schemas and per-request tool listing
  (`shouldRegister()`), and it takes Shieldon's own middleware, so the
  key check (`AuthenticateApiKey`, with the `mcp` surface) sits in front
  of it unchanged. Without the package there is no route; nothing of it
  is loaded.
- The tools are entry points like the REST API's endpoints: each names
  its permissions and calls `PanelAuth::authorize()` for the key's actor,
  and the read tools call the panel's own controllers, so an agent reads
  what the panel shows. The write tools go through `AgentRequests`
  (validate, preview, dry run, limit, then run or hold) and
  `AgentWrites` (the one place that knows what `ban_ip`, `unban_ip` and
  `sync_edge` do), shared by the tool and by the person approving.
- `ban_ip` bans only an address with no rule yet: replacing an allow or
  shortening a ban is a person's call, in the panel. `unban_ip` lifts a
  person's ban or the firewall's own.
- Approval is a property of the key, not of the tool or the call: an
  agent cannot opt out of it. Such a key only reads on the REST API
  (`ApiKeys::forRest()`), since a write there could not wait for anyone.
  Approving takes `approvals:update` and the change's own permission,
  and makes the change as the person approving (the audit entry names
  the request). The request is claimed in one statement before it runs,
  so two people approving at once cannot both run it; it is checked
  again first (the key still there and holding the scope, the change
  still possible), and marked failed if not.
- The hard limits (`BanGuard`) are the edge sync's exclusions
  (`EdgeSafety`: reserved ranges, `never_block`, the allow list), plus
  allow rules and verified crawlers whatever `skip_trusted_bots` says,
  and they hold for every ban made with a key, on the REST API too.
  People in the panel are not held to them. A list that cannot be read
  refuses every key's ban. The hourly cap counts in the cache store's
  rate limiter, shared by the REST API and MCP; a dry run does not count, and a request for approval counts when it is asked for, approved or not.
- A key may have 50 requests waiting; requests expire after a day by
  default and are pruned with the rest by `shieldon:prune`.
- The panel's API keys page shows how to connect an agent (endpoint,
  status, tools, client setup), with the new key filled in only on the
  card that shows it once. The tools, their names and scopes are listed
  once, in the `McpTool` enum, which the server registers from and the
  panel reads; naming the classes there loads nothing, so the panel can
  list the tools and say `laravel/mcp` is missing without it.
- Every refusal by a hard limit, request, decision and change is in the
  audit log; a dry run is not.

Future work:

- MCP resources and prompts (a log entry or a rule as a resource), and
  notifications when a request waits.
- A tool for allows and for the edge blocklists, with their own limits.
- Approval by more than one person for some changes.

## System page (done)

A read-only System page in the panel (`system:view`, ticked for Owners
and Admins) and `GET /api/v1/system`: the versions, the environment, the
switches of `config/shieldon.php` with the environment variable that
sets each, cached configuration and routes, and the checks of
`shieldon:doctor`.

Decisions:

- One source of truth for the checks: `System\Doctor` runs them and
  returns lines (`HealthReport`); `shieldon:doctor` prints them as
  before, and the page lists them. The checks that make network calls
  (asking each edge firewall for its list) run only on request:
  `--edge`, or the page's "Run network checks", which needs `edge:test`
  as well and is throttled to three a minute.
- The variables are read from the configuration file's text
  (`ConfigVariables`: each `'key' => env('NAME')`), the app's published
  copy first, so the list follows the file and is never a copy kept by
  hand. The file is never included, and no environment variable is read.
- Secrets never leave: a key that names a credential, the alert routes,
  `APP_KEY` and any URL with a password are "set" or "not set", a row
  whose whole value is a secret shows `[hidden]`, and the text a check
  quotes from outside (exception messages, providers' errors) is
  scrubbed of the secret values the configuration holds (the database,
  Redis and cache passwords and the stored credentials too), so it
  cannot leak one. The doctor's own wording, and the validation message
  of a setting that does not fit (`InvalidConfig`, `InvalidSetting`,
  `InvalidEdgeSetting`, `InvalidAlertSetting`, `UnreadableSecret`, which
  name the `shieldon.*` key and never a credential), is left as is, so a
  password that is an ordinary word ("shieldon") neither garbles it nor
  shows where it is; only a provider's or a service's error is scrubbed.
- With cached routes, whether `/mcp` and the REST API are there is read
  from the route collection, not the configuration, since the cache
  decides.
- On the REST API, read only and without the network checks, because it
  fits the read endpoints and lets monitoring read the health checks with
  a key. Not an MCP tool: an agent has no need for the install's
  configuration, and a smaller surface is safer.

Future work:

- Queue workers' and the scheduler's last run, which need a heartbeat
  the app does not keep yet.

## API docs and the account menu in the panel (done)

An **API docs** page in the panel, from a link at the top right, with a
**REST API** tab (the OpenAPI document, read in the panel's own design)
and an **MCP** tab (the server's tools, from their own definitions); and
the signed-in account, its pages, the language and Sign out moved from
the top bar and the menu into an account menu at the foot of the menu.

Decisions:

- Shown to accounts with `api_keys:view`: the docs reveal no secret, but
  they are of use only to someone who can make or see keys, and the
  REST API and the MCP server exist only for the panel's own accounts,
  so the page is not there in gate mode (the routes answer 404, as the
  API keys page does).
- One source of truth each. The REST API's document comes from
  `OpenApi::document()`, served to the panel's session at
  `/api/docs/openapi.json` with this install's URL; the API's own copy
  and the committed `docs/3.x/openapi.json` come from the same call, and
  a test keeps the panel's equal to the committed one but for the
  server. The MCP tools' titles, descriptions and input schemas moved
  from the tool classes into `McpTool`, which the tool classes and the
  panel (`McpCatalog`) both read, so the tab shows what `tools/list`
  answers (a test compares them) and works without `laravel/mcp`.
- Docs in the panel's language, translated where they are shown. The
  English stays the one source; `DocsTranslator` maps its prose to the
  panel's language for the panel only (`?locale=`), keyed by the English
  text, so a changed text falls back to English and a test asks for the
  new translation. Agents, keys and the download keep the English.
- A small viewer of our own (about 18 kB, 5 kB gzipped, loaded only when
  the page opens) instead of Swagger UI, Redoc or Scalar, which weigh
  hundreds of kilobytes, bring their own styles (and dark themes) and
  offer "try it out", which the panel must not have: a request from the
  page would carry the person's session, not a key.
- The language is the app's locale until one is picked in the account
  menu; the pick is kept in the browser's storage, not on the server, so
  it needs no migration and follows the browser, not the account. The
  server's own words (the document's summaries, the tools' descriptions,
  error messages) stay in English.
- In gate mode the account menu names the app's user and offers only the
  language: the panel cannot sign out of the app's session.

Future work:

- The language kept with the account, so it follows a person to another
  browser.

## Several servers (done)

Running behind a load balancer is documented in
[Running on several servers](../several-servers.md):
what lives in the database and the cache store, what must be shared, queue workers, `onOneServer()` and trusted proxies.

Decisions:

- A single server keeps working with no extra setup. What only works on
  one server (counters, the settings cache or the edge lock in a file or
  array store) is a
  `shieldon:doctor` warning, never a failure.
- The refreshed edge ranges live in the database (`EdgeRangesStore`, a
  row of `shieldon_files`) instead of a per-server file, cached in the
  settings cache store and kept a minute in memory by long-running
  workers; the shipped ranges stay the fallback, and nothing is fetched
  on a request. `ranges_path` is gone; `--path` still writes files for
  plain PHP.
- The session driver is not warned about: the session filters count by
  the id in the session cookie, never by the session's data, and
  Laravel's session store keeps a valid id from the cookie whether or not
  its driver has data for it. Any driver works on several servers with
  one `APP_KEY` and the shared counter store. The CAPTCHA
  needs no session (its token is signed and its use recorded in the
  counter store), so it needs the shared counter store and key instead.

## Self-hosted CAPTCHAs

Two more drivers that need no third party, written here without outside
packages.

1. **Proof of work (`pow`, done).** `ProofOfWorkCaptcha`, in the spirit
   of ALTCHA: the form publishes a salt (the token's nonce), a maximum and
   `sha256(salt . n)` for a secret n; an inlined script finds n and
   submits the form; the server checks it with one hash.
2. **Slider puzzle (`slider`, done).** `SliderCaptcha`: a GD picture
   (drawn, or cropped from the app's own files) with a jigsaw gap, and
   the piece as a PNG with alpha, after the UX of rc-slider-captcha; the
   server checks the x position within a tolerance and that the drag's
   duration and trail look like a hand.

Decisions:

- Stateless like the image CAPTCHA: the token is
  `nonce.expires.max.challenge.mac`, one HMAC over every value and the
  visitor's IP, refused before the counter store is touched when forged,
  and spent on the first answer, right or wrong, so the server cannot be
  asked whether a number is right.
- A driver's browser script is a readable file next to the class
  (`src/Core/Captcha/scripts/`) that sets
  `module.exports.start(element, lib)`. `Html::script()` fills the
  template `inline.js` with the shared `challenge-form.js` (lib: block
  sending until done, switch the submit buttons, submit) and the driver,
  each in a module scope of its own, inlines it with the CSP nonce and
  starts it on the element before the `<script>` once the page is
  parsed: no file to serve, no global names, no `blob:` worker for a CSP
  to refuse. The panel's Vitest suite tests the scripts in jsdom, in
  parse order too, and counts them in its coverage. The slider uses the
  same path and the same lib, which also finishes for the drivers: send
  the form with the buttons off, or after a failed try wait for the
  visitor; restore the buttons on failure; a status line for screen
  readers; refresh by loading the page that was asked for. The
  template's own names are prefixed, and a driver uses only start()'s
  arguments. Each file's leading comment is left out of the page.
- The search yields through a MessageChannel, which background tabs do
  not throttle as they do timers: every 40 ms while the page is shown,
  every second while it is hidden, so it neither outlasts its token nor
  freezes the page.
- SHA-256 runs in plain JavaScript rather than `crypto.subtle`, which is
  missing on HTTP pages and, measured in Chromium, about three times
  slower for inputs this short (a promise per digest).
- The default maximum, 250,000: worst case about 0.3 seconds in desktop
  Chrome (measured), 1 to 1.5 seconds on a mid-range phone and about 3 on
  an old low-end one (estimated); the average is half of that.
- Proof of work proves the client runs JavaScript, no more. A native
  solver pays milliseconds, and a solved challenge starts the counts
  over, so the challenge route's throttle is what holds a scripted client
  back; the docs say so and point scraper-heavy sites to the throttle or
  another driver.
- The wrapper starts a script once the page is parsed, since the form's
  button comes after the CAPTCHA. The buttons stay off while the form is
  sent; after a failed try the driver waits for the visitor rather than
  sending itself, so a check that keeps failing (a changed IP address,
  servers with different keys) does not loop.
- Translated texts are keyed by driver (`pow.working`, `image.label`,
  `slider.hint`); the Laravel layer passes every string under
  `shieldon::pages.challenge.captcha`, so a driver, an app's own
  included, needs only language-file entries.
- Tokens may be dated up to five seconds beyond their lifetime, for
  servers whose clocks differ (image, proof of work and slider).
- The slider's token is `nonce.expires.tokenmac.answermac`: the answer
  HMAC covers the nonce, expiry, IP and x; the token HMAC covers the rest
  and the answer HMAC, so a forged token is refused before the store is
  written. Verifying spends the token, then compares the answer HMAC of
  every x within the tolerance: 2 × tolerance + 1 HMACs, no encryption,
  and nothing to test offline without the key.
- The slider's drawn picture is a 256-colour PNG (a full-colour PNG of a
  grainy picture is three times the size); a photo of the site's is a
  JPEG (quality 70) when GD has JPEG, else the same PNG. The piece's
  shape is worked out once per size and process and its pixels are
  packed by hand: about 3.6 ms per `form()` against 1.0 ms for the image
  CAPTCHA (measured without a coverage extension, which tripled both).
- Blind guessing passes (2 × tolerance + 1) / positions of the tries, so
  the constructor refuses settings above 6% (the defaults give 5.3%),
  and a per-client miss limit (3 wrong answers per 10 minutes, counted
  in the counter store by client key; a pass clears it) caps the tries.
  Each answer with an authenticated token reserves its try with one
  atomic increment before it is checked: reading the count and adding
  the miss after the verdict let answers posted at once all through
  (about 42% of windows instead of 16%). Measured: 5.4% per try, 15.8%
  of ten-minute windows for a bot trying ten times each.
- The miss limit locks out everyone behind a shared address (CGNAT, an
  office, a school /64) when one of them misses three times. The driver
  does not fall back to another driver; `max_misses = 0` turns the limit
  off, the locked message says how many minutes to wait at most, and the
  docs name the trade-off and the knobs. If a second driver needs a miss
  limit, it may move out of SliderCaptcha into ResolveChallenge, to
  count every driver's misses in one place.
- The gap's shading (darkening, tint, grain, rim) and the piece's outline
  change with every render, and a fainter decoy of another shape (the
  piece upside down) is cut right of the gap when there is room, never
  left of it, where a visitor dragging from the start would meet it
  first and miss. The randomized shading defeats a fixed-multiple
  comparison; normalized template matching (one OpenCV call), edge
  detection or a vision model still find the gap. The decoy is for
  people and adds nothing against machines: the darkest gap or the
  leftmost one is still the real one.
- Background files are refused above 12 MP from their header (GD needs
  about 7 bytes a pixel to decode), decoded once, scaled to twice the
  puzzle, and kept in the process and, when the driver is given a cache
  directory, on disk, so PHP-FPM decodes them once per server. The core
  writes no file by default (it used to use the shared temporary
  directory); the Laravel layer passes `slider.cache_path`
  (`storage/framework/cache/shieldon`) when serving pages, never from
  Artisan, so a command run as another user leaves no directory or copy
  the web server cannot use. The directory is made on the first write
  with the default mode less the umask, as Laravel's file cache does. A
  copy is written as 0600 under a name keyed with the secret, half for
  the file, half for its version and the puzzle's size, and replaces
  the file's other copies (found with scandir(), not glob(), whose
  patterns a path may contain); it is read only if this process's user owns it and
  it is a PNG of exactly the scaled size, so nothing planted or huge is
  decoded. The doctor warns when the directory cannot be written.
- The slider's browser side: pointer events with document listeners, a
  cancelled pointer puts the piece back without sending, a short neutral
  "sending" state before sending (never green before the server has
  checked the answer), keyboard moves that fill the answer and turn the
  button on, and the piece movable again on the page after a failed try.
  Its styles reach the page through `HasStyles` and the layout's
  `@stack('styles')`; touch-action is also set from the script, which a
  CSP does not govern.
- The drag checks are lenient: at least 300 ms and no longer than the
  token; for a pointer, at least five points, time never going back, the
  last point at the answer, and some drift up or down or some change of
  speed. A keyboard answer says so and is checked on its duration alone,
  so keyboard users are not turned away; a bot can claim the same, which
  the docs say: the checks raise the cost of a script, no more.


## Rule components (done)

The inspection stages moved from the Settings page to a Rule components
page of their own: each stage a card that says what it decides and costs,
with its options, a switch and its place, and components built in the
panel without code.

Decisions:

- `shieldon.stages` stays the default order. The page stores only what
  differs from it: the order once it moved (`pipeline.order`, positions
  only) and the switches set against the configuration
  (`pipeline.enabled`, `pipeline.disabled`), only through
  `PUT components/pipeline` (`components:update`); the settings endpoint
  refuses them, so `settings:update` cannot go round the order check.
  Storing overrides rather than a whole switch list keeps a later change
  to `shieldon.stages` working after a save, both ways. `PipelineLayout`
  merges them with the configuration
  ([Rule components](../rule-components.md#where-the-order-comes-from)).
  `DELETE components/pipeline` and `shieldon:pipeline --reset` forget
  them; the Doctor and the System page name the stages switched there.
- Every change to the order or to the components runs under one cache
  lock and is judged against the state read inside it, so two saves at
  once cannot add up to what neither check allows; the lock holds only
  as far as the settings store does (the Doctor says when it does not).
  Each change also sends back the version it was made against (a hash of
  the stored settings and components), so a change made meanwhile by
  someone else is a 409, not a lost update.
- A change that loosens the firewall (everything off, the stored rules
  off while bans are on, a component or app stage allowing above the
  stored rules or the IP rule) asks for the password again (423), from
  an order, a component change or the reset; the CLI reset asks, or
  needs `--force`.
- Components read the path two ways (`RequestPath`): as the router
  matches it (decoded, outer `/` trimmed, `//`, `.` and `..` kept) and
  resolved. A deny or challenge matches on either, an allow only on
  both, so neither `/x/../admin` nor `/x/../webhooks` can walk around a
  rule. "Starts with" stops at a segment, and `GET` also matches `HEAD`.
- A stored component that no longer fits keeps the request path failing
  closed while it is switched on; the page lists it and can delete it,
  and the Doctor fails on it.
- Shieldon's own stages that the configuration leaves out are listed,
  switched off, so they can be switched on from the page; an app's own
  PHP stages still come only from `shieldon.stages`.
- `DescribedStage::describe()` is static: a stage is described by its
  class, so a stage that is off is never built and a broken option of
  one cannot break the page or a request. A plain `Stage` is listed by
  its class name and never judged.
- The order judge (`OrderJudge`) works from each stage's kind, verdicts
  and cost, not from its class, so an app's described stage is judged
  like Shieldon's, plus rules that name Shieldon's own stages by id (the
  stored rules, the IP rule, the trusted crawlers). Errors refuse the
  order; warnings only say so. A component or an app stage gets a
  warning where Shieldon's own would get an error, since it may mean it.
- Components live in their own table, not in a setting: the settings'
  value column is TEXT (64 KB), and a component is a row with an id
  that the order names. They are cached with the settings, and read on a
  request only while one is switched on. A new component starts
  switched off; a change to one that is on is judged like an order.
- Conditions have no regular expressions, so none can be made slow
  (ReDoS): path is, starts with, or a pattern whose `*` is matched in
  linear time (at most 8); header is sent, is, contains; user agent
  contains, is; address in a range; each can be negated. At most 20
  conditions a component and 100 components.
- The dry run runs only the stages checked in memory, and says which it
  skipped, so trying a request counts, stores and looks up nothing.

Later:

- The REST API and the MCP server neither read nor change the pipeline.
  A read-only `GET /api/v1/components` (`components:view`) and MCP tools
  to build a component, held for approval like a ban, are the next step;
  writes need the order check's 422 findings in the REST error shape
  first.
- Conditions on the query string and on cookies need `Visitor` to carry
  them.
- Export and import of the components and the stored order, to move them
  from staging to production (a JSON file, judged on import like a
  save).
- A component for rate limits of its own (a counter per component) would
  make it a filter: the judge already reads the kind, but the dry run
  would have to skip it.
