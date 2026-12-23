# Shieldon 3.x architecture

[All documentation](../README.md)

This is the design contract for 3.x. Code, reviews and architecture reviews
are judged against it. Change it only deliberately, in its own commit.

- [Goals](#goals)
- [Platform](#platform)
- [Layers](#layers)
- [Request flow](#request-flow)
- [Patterns](#patterns)
- [Directory layout](#directory-layout)
- [Security baseline](#security-baseline)
- [Performance baseline](#performance-baseline)
- [Frontend (admin panel)](#frontend-admin-panel)
- [Testing and quality](#testing-and-quality)

## Goals

- A web application firewall whose decision logic is plain PHP and can be
  embedded anywhere (Laravel, WordPress, plain PHP).
- First-class Laravel integration: middleware, config, migrations, Artisan,
  events, notifications, queue, and an admin panel.
- Secure by default, fast on the hot path, easy to extend at a few well-known
  points.

## Platform

- PHP `^8.2`. Laravel 12 and 13 (Laravel 13 needs PHP 8.3).
- Package `shieldon/shieldon`, one repository, two layers. The layers may be
  split into `shieldon/core` and `shieldon/laravel` later with a subtree split,
  so the boundary must stay clean from day one.

## Layers

```
src/Core      Shieldon\Core      framework-agnostic, depends only on PHP and psr/*
src/Laravel   Shieldon\Laravel   Laravel integration, depends on Core and illuminate/*
```

Rules, enforced by `tests/ArchTest.php`:

- `Shieldon\Core` never uses `Illuminate`, `Laravel`, `Symfony`, or
  `Shieldon\Laravel`. Core may depend on `psr/*` interfaces only.
- `Shieldon\Laravel` may depend on Core. Core never depends back.
- Every file declares `strict_types=1`.
- Nothing may use `Shieldon\Firewall`: the 2.x code was removed in phase 6, and `tests/ArchTest.php` keeps it out.

## Request flow

```
platform adapter (Laravel middleware, WordPress hook, plain PHP)
  → builds a Visitor (immutable snapshot: IP, UA, headers, session id, method, path)
  → Shieldon\Core\Firewall::inspect(Visitor): Verdict
       → InspectionPipeline runs Stages in order; the first non-null Verdict wins;
         a visitor that passes every stage is allowed
  → platform Responder turns the Verdict into a response
  → Core dispatches domain events (PSR-14); listeners log and notify off the hot path
```

The core never reads superglobals, never sends headers, never exits.

## Patterns

| Concern | Pattern | Notes |
|---|---|---|
| Inspection | Pipeline / chain of responsibility | `Stage::inspect(Visitor): ?Verdict`. The default order comes from config; the panel's order and switches go over it (`Pipeline\PipelineLayout`). Users can add their own stages (PHP) and build components (panel). |
| Pipeline order | Layout value object + judge | `PipelineLayout::arrange()` merges config, Shieldon's own stages, the panel's components and the stored `pipeline.order`/`pipeline.disabled`; `OrderJudge` returns errors (refuse) and warnings from each stage's `StageDescription` (kind, verdicts, cost); `ArrangePipeline` stores an order only when the judge finds no error. A `DescribedStage` describes itself statically, so a stage that is off is never built. |
| Panel components | Data-defined `Stage` | `Components\Component` (conditions, all/any, allow/deny/challenge) run by `ComponentStage`; no regular expressions: `Glob` matches `*` in linear time. Stored in `shieldon_components` behind `ComponentRepository` and cached with the settings. |
| Honeypot | Data file + side-effect-free rule + build plugin | `Honeypot\TrapGenerator` makes decoy paths into a `TrapSet`, kept as JSON by `TrapFile` (each instance reads it once while it is unchanged: once per request under PHP-FPM, once per worker under Octane; without `route:cache` the Laravel provider also reads it at boot to register the routes, on every request under FPM). `HoneypotRule` denies a request to a trap and asks for the ban in its verdict (`Verdict::deny(..., ban: BanRequest)`, described with `StageDescription::bans`); `Rules\RequestedBans`, general to any stage, stores it in the `Firewall` (never for an internal address), so the rule stays `StageCost::Memory` and the panel's dry run may run it and show the ban it would ask for. Laravel routes each trap through the firewall middleware (`Honeypot\TrapRoutes`); `resources/vite/honeypot.js` hides the traps in the built scripts. |
| Scanner probes | Catalogue shipped in Core + side-effect-free rule + router event and post-routing middleware | `Probes\DefaultCatalogue` holds the groups, versioned with the package (Laravel: `shieldon.probes.catalogue` defaults to it, `probes.extra` adds to it; `DefaultCatalogue::OFF` names the groups off by default and the settings `probes.disabled_groups` and `probes.enabled_groups` hold only the changes from it, so a group a release adds keeps its default and a site's saved choices stay). `Probes\ProbeCatalogue` compiles the groups switched on, the administrator's patterns and the exceptions, once per container, indexed by a star-free segment of each pattern: a request costs a hash lookup per segment of its path plus a Glob comparison with each pattern that has a star in every segment (about 30 shipped); `ProbePattern` is a glob-like syntax with no regular expression (`Components\Glob` for a segment with a star). `ProbeRule` asks for a ban that waits (`BanRequest::waitingFor()`, counted per client, an IPv6 one by its network, over the current window and the one before, by `RequestedBans` in the `CounterStore`, with one claim per address and window so requests arriving together store one ban), and asks `Contracts\AppRoutes` (Laravel: `Probes\RouterPaths`, which tests each route's `matches()` and never binds it, so the request in flight keeps its bound parameters, remembered for 256 paths; plain PHP: `Probes\StaticAppRoutes`) whether a route answers the path: the app's route wins, not a fallback or catch-all route (parameters only, one taking `/`, found by matching its `where` against sample paths), and a route that looks the path up (parameters only, or a prefix and a parameter taking `/` such as `storage/{path}`) unless it answers 404. `Http\Middleware\CatchProbes` runs the firewall where the route middleware cannot: on the router's `RouteMatched` event (the listener resolves it from `Container::getInstance()`, Octane's sandbox), before a fallback or catch-all route's handler, and at the end of the global middleware after a 404; where the firewall already let the request through to a lookup route that answered 404, only the probes stage looks again (`Firewall::inspectWith()`, `FirewallMiddleware::reinspected()`), so no filter counts the request twice. A request a fixed route answers costs a status read; one a catch-all route takes, a match of the catalogue. The Sec-Fetch and claimed-crawler logic the two stages share is `Inspection\Tripwire`. |
| Allow/deny rules (IP, UA, header, rDNS, trusted bot) | Rule objects implementing `Stage` | One class per rule, unit-testable alone. |
| Behaviour filters (frequency, JS cookie, referer, session) | Strategy implementing `Stage` | State through `CounterStore`, never through globals. |
| CAPTCHA | Driver manager | Core: `CaptchaInterface` + drivers (reCAPTCHA, Turnstile, image, proof of work, slider puzzle); a driver whose form needs styles also implements `HasStyles`. Laravel: `CaptchaManager extends Illuminate\Support\Manager` so apps can `extend()`. |
| Results | Value objects + enums | `Visitor`, `Verdict`, `Rule` etc. are `readonly`. `Action`, `Reason` are backed enums. |
| Persistence | Repository interfaces in `Shieldon\Core\Contracts` | Core ships PDO implementations of every contract and a PSR-16 `CounterStore`; rules, logs and settings have no PSR-16 store because a cache may evict them. Laravel ships Eloquent repositories (the edge sync state uses the query builder) and a cache `CounterStore`. Repositories return Core DTOs, never Eloquent models. |
| State-changing use cases | Action classes in `Shieldon\Core\Actions` | One class per use case (`BanIp`, `UnbanIp`, `UpdateSettings`, ...), invokable. Laravel controllers, Artisan commands and a WordPress admin all call the same Action. Actions depend only on Core contracts and PSR interfaces. |
| Reads for the panel | Query objects or repository read methods | No Action needed for reads. |
| Side effects | Domain events (PSR-14) | Actions and the Firewall dispatch events; logging, notifications and cache busting are listeners. In Laravel the logging and notification listeners run synchronously but only queue the work (a job, a queued notification) on the connection and queue named in config, and they never throw into the request; the settings cache refresh runs synchronously on purpose. Core's alert listener (`SendBanAlerts`) posts synchronously, inside the request, unless it is wrapped in `DeferredAlerts` and sent after the response. |
| Settings | Layered resolution | Laravel: `config/shieldon.php` for static settings, a `SettingsRepository` for values edited in the panel, merged into a typed, validated `Settings` object. Credentials that may be edited (`SettingType::Secret`, the edge firewalls' only) are stored sealed by a `SecretBox` (Laravel: the encrypter, `APP_KEY`), opened by `Settings::secret()` only where a driver is built, and never returned by the panel's API. |
| Responses | Responder per platform | Laravel: publishable Blade views for HTML, JSON for `expectsJson()` requests. |
| Alerts outside Laravel | Listener + senders in `Shieldon\Core\Alerts` | Throttled through `CounterStore`; see [Alerts](#alerts) below. |
| Several servers | Shared stores, no per-server state | Rules, logs, settings, the logo, the refreshed edge ranges and the edge sync state live in the database; counters, the settings cache and locks in a cache store every server must share. The honeypot's trap file is part of the app and ships with each deploy, like the code. A single server needs nothing more; `shieldon:doctor` warns about per-server stores. See [Running on several servers](../several-servers.md). |
| Edge firewalls | Reconciler + drivers in `Shieldon\Core\Edge` | Permanent bans synced to Cloudflare, AWS WAF, Google Cloud Armor or Azure WAF by diffing the desired set against the provider's; the `SyncEdge` action records each run through `EdgeStateRepository`; see [EDGE.md](EDGE.md). |
| Facade | Thin, Laravel only | `Shieldon::ban($ip)` resolves from the container; no static state. |

### Alerts

`Shieldon\Core\Alerts` turns the firewall's bans into messages for plain
PHP and WordPress. Laravel sends through Laravel Notifications, built on
the same pieces (see [Alerts in Laravel](#alerts-in-laravel)).

- **Contracts.** `AlertWriter` words an `Alert` (`AlertComposer`: English,
  or the messages it is given, keyed as `AlertComposer::MESSAGES`, the keys
  the Laravel translations follow too). `AlertSender` delivers it. The
  Slack, Discord and Telegram senders post through `WebhookPoster`, which
  Core implements on PSR-18 + PSR-17 (`Psr18WebhookPoster`); a framework
  layer implements it on its own HTTP client and reuses the senders, as
  `FormPoster` does for CAPTCHAs. Their payloads are static, and Laravel's
  Slack notification already takes `SlackWebhookSender::payload()`.
  `AlertWriter` has one method per kind of event (`forBan()` for
  `IpBanned` and `BanEscalated`); alerts about other events will come as
  new methods (in a major release, or with a default in a base class),
  never by widening `forBan()`.
- **Channels.** `AlertChannels::fromSettings()` maps the flat settings
  (`slack_webhook_url`, `discord_webhook_url`, `telegram_bot_token`,
  `telegram_chat_id`, `telegram_api_base`) to the built-in senders, so a
  framework layer passes its configuration instead of repeating the
  mapping. Channel names are non-numeric strings, so results are keyed by
  them as given.
- **Listener.** `SendBanAlerts` (built with `throttled()` or
  `unthrottled()`) listens to `IpBanned` and `BanEscalated`. An `Alert`
  about a ban has an `AlertKind`; a test or custom message has none.
- **Throttle.** `AlertThrottle` counts in `CounterStore` with `Clock`, so
  every worker shares it: one alert per kind and fixed window, then one
  summary of the rest, late windows summed into one and kept for
  `lookback` windows. A ban therefore sends at most two messages per
  channel, and the request waits at worst about 2 × channels × timeout;
  `DeferredAlerts` holds the events so a plain PHP site sends them from a
  shutdown function after `fastcgi_finish_request()`
  ([Without Laravel](../without-laravel.md#sending-alerts-after-the-response); the call
  that ends the response is the platform's, so it stays in user code),
  Laravel from a queue. The counts are keyed by the window's length and
  the scope, so changing either drops the summaries still waiting, and a
  scheduled `flush()` must be built with the same ones. `lookback` is at
  most 1000 windows and `window × (lookback + 1)` at most 366 days, which
  bounds the store reads per hit and keeps the TTL an integer.
  The one-first-alert, one-summary guarantee holds on stores that
  increment atomically (PDO, Laravel cache), not on the read-then-write
  PSR-16 store. Listeners that must count apart take their own `scope`.
- **Failures.** Nothing the listener calls throws into the request, and
  nothing is retried. A failure goes to the `report` closure, or to PHP's
  `error_log()` without one: that fallback is deliberate, so a plain PHP
  site with no logger still hears of a dead channel. With no channel, the
  listener does nothing and writes no counter.
- **Settings.** Every bad setting throws `InvalidAlertSetting`, whose
  `key` names it as `Settings\InvalidSetting::$key` does: the
  `fromSettings()` key for a sender's setting (`telegram_bot_token`), the
  constructor's argument otherwise (`window`, `kinds`), so checks such as
  `shieldon:doctor` need not parse messages. It stays a separate class
  because alert settings come from configuration, not the panel's
  settings store. `kinds` takes `AlertKind` cases or their values and
  refuses anything else, so a typo cannot silence the alerts.
  `AlertChannels::build()` takes each sender as a closure, and
  `fromSettings()` goes through it, so a malformed URL, token or channel
  name drops only its channel (reported). The
  constructors of the senders, `AlertComposer` (time zone) and
  `AlertThrottle` (window, lookback, scope) stay strict on purpose, so a
  typo is never quietly replaced and checks such as `shieldon:doctor` can
  report it; values from a user's settings are validated, or built in a
  `try`, by the caller.
- **Secrets.** Webhook URLs and bot tokens stay in the caller's
  configuration. The senders keep them in a `Secret`, so they never reach
  exceptions, logs, `var_dump()` or `serialize()` (refused), and a new
  sender gets the same protection by holding one; URLs with a user name or password are refused,
  since those would not be redacted; the error log quotes only Core's own exceptions
  (`AlertFailed`, `InvalidAlertSetting`) and names the class of any other,
  since a third-party HTTP client's message may quote a URL;
  `AlertLog::describe()` gives a report closure (a PSR-3 logger, say) the
  same safe text. `AlertFailed::$channel` is the service ("Slack"); the
  report and the log add the channel's own name ("ops").

### Alerts in Laravel

- **One mapping, one wording.** `Notifications\AlertRoutes` maps the
  `shieldon.notifications.routes` of Slack, Discord and Telegram to the
  flat settings of `AlertChannels::fromSettings()`, so which setting makes
  which channel is decided in Core only. `AlertNotifier` words every
  alert with Core's `AlertComposer`, its messages taken from the
  package's translations (whose keys are `AlertComposer::MESSAGES`).
- **Channels.** `SlackWebhookChannel`, `DiscordWebhookChannel` and
  `TelegramBotChannel` are notification channels that post through Core's
  senders (payloads, escaping, limits) on `HttpWebhookPoster`, a
  `WebhookPoster` on Laravel's HTTP client (`Http::fake()` works; no
  redirects; every failure an `AlertFailed`). `FirewallAlert::toAlert()`
  is what they send.
- **Throttle.** `SendFirewallAlert` (synchronous, never throws) hands the
  ban to `AlertNotifier`, which counts it in Core's `AlertThrottle` on the
  bound `CounterStore` (the shared cache store) with the scope `laravel`,
  then queues the notifications. When a window holds an alert back, one
  delayed `SendAlertSummaries` job per window (claimed in the same store)
  sends the summary a few seconds after the window ends; a later ban
  sends it first if it comes sooner. On a `sync` connection no job is
  queued (it would run before the window ends), so the next ban sends it.
  A store that fails sends nothing and is reported.
- **Secrets.** The listener routes the webhook channels to
  `AlertRoutes::CONFIGURED`, and the channel reads the URL or token from
  the configuration when it sends, so the queue and `failed_jobs` never
  hold them. The channels throw only Core's exceptions, whose messages are
  safe; `shieldon:alert-test` and `shieldon:doctor` show only those
  (`AlertRoutes::describe()`), and log anything else.

### Panel API docs and the MCP catalog

The panel's **API docs** page and the **Connect an AI agent (MCP)** card
on its API keys page are built from the same definitions the API and the
MCP server use, so they cannot drift (users: [REST API](../api.md#in-the-panel),
[AI agents and MCP](../mcp.md#in-the-panel)):

- The **REST API** tab reads `GET {panel.path}/api/docs/openapi.json`,
  built by `OpenApi::document()`, as the API's own copy and the committed
  [openapi.json](../openapi.json) are (`tests/Laravel/RestApiTest.php` fails
  when the committed copy is stale).
- The **MCP** tab reads `GET {panel.path}/api/docs`, built by
  `Shieldon\Laravel\Agents\McpCatalog` from `McpTool`, which holds each
  tool's title, description and input schema: the server's tools take
  theirs from it, so what the tab shows is what `tools/list` answers. It
  needs nothing from `laravel/mcp`, so the tools are listed before the
  package is installed; their input schemas are built with Illuminate's
  JSON Schema builder (Laravel 12.41 and later), and the tab says so on
  an older Laravel.
- Both tabs read in the panel's language: the panel asks with
  `?locale=`, and `Shieldon\Laravel\Http\Panel\DocsTranslator` puts each
  title, summary, description and the instructions into it from
  `resources/lang/{locale}/api_docs.php`, which maps each English text to
  its translation (override one in `lang/vendor/shieldon/{locale}/`). What
  an agent and a key read, and the downloaded `openapi.json`, stay
  English. A test fails when an English text has no translation, so
  changing a description means updating the three language files too.
- The card reads `GET {panel.path}/api/api-keys` (`api_keys:view`), whose
  `mcp` field holds `status` (`available`, `disabled`, `not_installed`, or
  `not_routed` when cached routes predate `/mcp`),
  `url` and `tools` (each with its `name`, `scopes` and whether it
  `writes`). The tool list comes from `Shieldon\Laravel\Enums\McpTool`,
  the same list the server registers its tools from.

Anti-patterns that must not appear in new code: service locators or static
containers, global helper functions holding state, traits used to compose
behaviour, test flags (`PHP_UNIT_TEST`) in production code, `exit`/`die`,
reading superglobals in Core (except in an explicit `fromGlobals()` factory),
`empty()` on configuration values.

## Directory layout

```
src/Core/
  Firewall.php
  Inspection/   Visitor, Verdict, BanRequest (a ban a stage asks for, at once or after several requests), Tripwire (deny and ban for a URL no visitor asks for, the Sec-Fetch checks), Stage, DescribedStage, StageDescription, InspectionPipeline
  Inspection/Rules/     IpRule, RuleListRule, UserAgentRule, HeaderRule, RdnsRule, TrustedBotRule, HoneypotRule, ProbeRule
  Inspection/Filters/   FrequencyFilter, CookieFilter, RefererFilter, SessionLimitFilter
  Http/         Visitor factories: fromGlobals() with trusted proxies, from PSR-7, forEdge() presets; RequestPath (the path as the router matches it, and resolved: the two readings components compare); EdgeRanges/ (shipped edge ranges)
  Captcha/      CaptchaInterface, drivers
  Contracts/    RuleRepository, CounterStore, LogRepository, SettingsRepository, Clock, FormPoster, AlertSender, AlertWriter, WebhookPoster, EdgeBlocklist, EdgeHttp, EdgeStateRepository, SecretBox, AppRoutes, ...
  Pipeline/     BuiltinStages, PipelineEntry, PipelineLayout (config, plus the stored order and the switches set against it), OrderJudge, OrderFinding, PipelineRefused, PipelineTrial (dry run), TrialStep
  Components/   Component, Condition, Glob, ComponentStage, InvalidComponent: rules built in the panel
  Rules/        Rule (stored decisions), Escalation, TemporaryBans, RequestedBans (stores the bans stages ask for)
  Honeypot/     Trap, TrapSet, TrapFile, TrapGenerator, InvalidTrapFile: the decoy URLs and their file
  Probes/       DefaultCatalogue, ProbePattern, ProbeCatalogue, ProbeMatch, InvalidProbePattern, StaticAppRoutes: the paths scanners try
  Logs/         LogEntry, LogQuery
  Storage/      in-memory fakes; Pdo/ (MySQL, PostgreSQL, SQLite), SimpleCache/ (PSR-16)
  Actions/      BanIp, UnbanIp, UpdateSettings, ArrangePipeline, SyncEdge, KeepOffEdge, ...
  Enums/        every enum: Action, Reason, RuleType, SettingType, ChallengeOutcome, Dialect, AlertKind, LogoFormat, LogoProblem, IpFamily, EdgeExclusion, AwsWafScope, AzureWafPolicyType, AzureMatchVariable, TrustedEdge, AccessResource, AccessAction, Role, StageKind, StageCost, StageSource, FindingSeverity, OrderProblem, ComponentAction, ComponentMatch, ConditionField, ConditionOperator, TrialOutcome
  Access/       Permissions: the panel's permission matrix (area x action) as an immutable set
  Auth/         Totp (RFC 6238), Base32, RecoveryCodes: the second factor, with no framework
  Branding/     Logo, InvalidLogo: a panel logo checked by its content
  Alerts/       Alert, AlertChannels, AlertComposer, AlertThrottle, SendBanAlerts, DeferredAlerts, Secret, Slack/Discord/Telegram senders, Psr18WebhookPoster
  Edge/         EdgeSync, DesiredBlocklist, EdgeSafety, EdgeEntry, EdgeSet, CloudflareIpList, AwsWafIpSets, GoogleAddressGroups, AzureWafPolicy, Psr18EdgeHttp, EdgeSyncRecord (see EDGE.md)
  Dispatch/     EventDispatcher, a minimal PSR-14 dispatcher for setups without one
  Queries/      read models for the panel: Dashboard (DashboardStats, DailyCount)
  Events/       VisitorBlocked, IpBanned, CaptchaPassed, EdgeSynced, ...
src/Laravel/
  ShieldonServiceProvider.php, Facades/
  Http/         Middleware (FirewallMiddleware, CatchProbes: the firewall for an unrouted probe, AuthorizePanel, RequirePermission, RequireConfirmation, RequireAccounts, AuthenticateApiKey, ApiResponses), VisitorFactory, VerdictResponder, Panel API controllers
  Http/Api/     the REST API v1's own endpoints (KeyController), its OpenAPI document (OpenApi) and where it is (ApiEndpoint); the rest are the panel's controllers (ApiDocsController serves the document and the MCP tools to the panel's API docs)
  Auth/         PanelAuth (session, gate or API key), Accounts, TwoFactor, TwoFactorPolicy, LoginThrottle, PanelActor, PermissionDenied, ClosedGate, ApiKeys, ApiKey, ApiKeyCheck
  Audit/        AuditTrail (writes the audit log, redacts secrets), AuditActor, AuditEntry, AuditQuery, AuditedValues (what an entry keeps of a rule or an account)
  Enums/        Laravel-only enums: PanelAuthMode, AuditEvent, AuditActorType, TwoFactorMethod, McpStatus, HealthStatus, ...
  Storage/      Eloquent models + repositories, DatabaseEdgeStateRepository, cache counter store, LogoStore, EdgeRangesStore, AccountStore, AuditStore, ApiKeyStore, ComponentStore
  Edge/         EdgeSetup (shieldon.edge to drivers), EdgeRunner (one locked run), HttpEdgeHttp, EdgeRangesEditor
  Honeypot/     TrapRoutes: a route per trap, through the firewall middleware, unnamed and marked _shieldon_trap
  Probes/       RouterPaths: the app's routes (Core's AppRoutes), which win over the probes' patterns; ProbeSettings: the probe settings' choices and checks
  Inspection/   PipelineCatalog: shieldon.stages, Shieldon's stages and the components as a PipelineLayout; PipelineChanges: the lock every change to the order or the components runs under, and the reset
  System/       Doctor (the checks of shieldon:doctor and the System page), HealthReport, HealthCheck, SystemReport (the System page: switches, variables, secrets only set or not), ConfigVariables (env() names read from config/shieldon.php)
  Console/      Artisan commands
  Listeners/    SendFirewallAlert, QueueLogEntry, RefreshCachedSettings, QueueEdgeSync
  Notifications/  FirewallAlert, AlertNotifier, AlertRoutes, HttpWebhookPoster, Slack/Discord/Telegram channels
  Jobs/         StoreLogEntry, SendAlertSummaries, SyncEdgeFirewall
config/shieldon.php
database/migrations/
resources/views/        Blade views for challenge, rejection, queue pages
resources/lang/         translations
resources/panel/        React + TypeScript + Tailwind CSS 4 source (Vite)
resources/vite/         honeypot.js: the Vite plugin that hides the traps in the built scripts
public/                 built panel assets, committed, published by shieldon:install
tests/Core  tests/Laravel  tests/ArchTest.php
```

## Security baseline

- IP: Laravel uses `Request::ip()` (TrustProxies decides). Core's
  `fromGlobals()` trusts proxy headers only from configured proxy CIDRs and
  validates every address.
- No default credentials anywhere, and nothing in the panel without signing
  in, in every environment. By default (`shieldon.panel.auth = "shieldon"`)
  the panel has accounts of its own in `shieldon_users`, a Laravel-only
  store like the logo's: passwords hashed with Laravel's `Hash`, TOTP
  secrets encrypted with its encrypter, recovery codes hashed, none ever
  returned or logged. The first Owner is created only with
  `shieldon:admin`. The signed-in account lives in a session key of its
  own (never the app's `Auth` guard); signing in regenerates the session
  ID, a session ends after `panel.session_minutes` idle or when the
  password changes, and attempts are throttled per username and address;
  codes also per account across every address (15 wrong in 15 minutes).
  In gate mode the app's users get in through `viewShieldon`, which
  refuses everyone until the app defines it.
- Permissions are a matrix of area x action (`Core\Access\Permissions`),
  checked on the server for every endpoint; the SPA only hides what the
  account cannot use. Only Owners hold `users:*`; the last Owner cannot
  be deleted or demoted (checked and written in one transaction that
  locks the Owners' rows).
- Where the permission is checked: in the Laravel layer, by one method,
  `PanelAuth::authorize()` (`PanelActor::authorize()` once the actor is
  known), which throws `PermissionDenied` (403, reason `forbidden`).
  `RequirePermission` calls it for the permission a route declares;
  a controller calls it for a permission that depends on the input
  (`SettingsController` for `edge_credentials:update`). This refines
  the design's "enforced in the Action layer": Core's Actions stay
  unaware of who calls them, because artisan, the facade and the
  firewall itself (a filter banning an address) call them with no one
  signed in, and because the same Action serves different permissions
  (`BanIp` is `rules:create` on the Rules page and `edge:create` on an
  edge blocklist). So the permission belongs to the entry point, not to
  the Action, and each entry point declares it once, next to itself.
  The REST API (P3) and the MCP tools (P4) are further entry points:
  each endpoint or tool names its permission and calls the same
  `authorize()` for its actor (a key's scopes) before the Action, so
  there is no second table of Actions and permissions to keep in step.
  The API's endpoints are the panel's own controllers on routes of
  their own, with `RequirePermission` as in the panel; only the actor
  differs.
- Audit log: every change made in the panel, by `shieldon:admin`,
  `shieldon:ban` or `shieldon:unban`, and every sign-in (failed or not)
  and sign-out is recorded in `shieldon_audit` (`AuditStore`, a
  Laravel-only store like the accounts it names) with who, the event,
  the target, the values before and after, the address and the user
  agent. Like the permission, it is recorded at the entry point, the one
  place that knows who is acting, right after the Core Action (or the
  Laravel store) succeeds; Core's Actions stay unaware of who calls them,
  and changes with no one behind them (a filter's ban, the facade from
  the app's code, the commands meant for the scheduler) are not audited. No secret
  is recorded: callers pass none, an edge credential is recorded only as
  set, cleared or forgotten, by key, and `AuditTrail::redact()` replaces
  any value under a secret's key as a second line. A failed write is
  reported and never undoes the change or fails the request. Entries are
  never changed; `shieldon:prune` deletes those older than
  `shieldon.audit.retention_days`. The REST API records through the
  same `AuditTrail`, with the key as the actor (its public id, its name
  and its account's username), and so do the MCP tools; a key
  refused is recorded too, when the key exists.
- Sudo mode: changes to accounts, permissions, edge credentials and the
  second factor answer 423 unless the password or a code was given in the
  last 15 minutes (`RequireConfirmation`).
- Panel API uses Laravel session auth with CSRF protection; state changes use
  POST/PUT/DELETE only.
- REST API v1 (`{panel.path}/api/v1`): stateless, outside the `web`
  group (no session, cookie or CSRF token), an API key on every request
  (`AuthenticateApiKey`). A key is `shd_` + a public id + a secret; only
  the secret's SHA-256 is stored (`ApiKeyStore`, Laravel-only like the
  accounts that own it), compared in constant time, and the key is shown
  once. Its scopes are a subset of its account's permissions and of the
  permissions the API serves (`ApiKeys::SCOPES`: no accounts, keys,
  settings changes or credentials, which need sudo mode), re-read on
  every request: the actor holds the key's scopes its account still
  holds; deleting an account deletes its keys. Expiry (only Owners may
  make or keep using one that never expires), an optional CIDR allow list, a rate limit
  per key, and a limit on refused keys per address. A refusal never says
  why. Every error has one shape (`ApiResponses`), and a server error
  never shows its exception. Keys belong to the panel's accounts, so the
  API is not found in gate mode.
- MCP server (`{panel.path}/mcp`, only with `laravel/mcp` installed):
  the same stateless key check as the REST API, with every scope of the
  key; each tool authorizes its own permissions. Write tools pass through
  `AgentRequests`: `dry_run`, a key's writes held for a person's approval
  (`ApprovalStore`, decided once, checked again before they run, as the
  person approving), and `BanGuard`'s hard limits, which hold for every
  ban made with a key on the REST API too: never a reserved range, an
  address in `edge.never_block`, an allowed address or a verified
  crawler, refused outright when those lists cannot be read, and at most
  the key's bans an hour. See [AI agents and MCP](../mcp.md).
- Cookies are `HttpOnly`, `SameSite=Lax`, `Secure` when the request is secure.
  Random values come from `random_bytes()`.
- File writes are atomic (temp file + rename) with restrictive permissions;
  file and table names built from input are validated against an allowlist.
- Visitors never see internal reason codes unless the app opts in.
- A custom panel logo is judged by its content (`Core\Branding\Logo`),
  never by its name or declared type, and shown only through `<img>`. It is
  served same-origin with its own Content-Type, `nosniff` and a sandboxing
  CSP, so an SVG opened directly runs nothing; refusing SVGs with scripts
  or embedded documents is a further layer, not the guarantee.
- The logo is the one deliberate exception to "state changes go through a
  Core Action and a Core contract": `LogoController` writes straight to the
  Laravel-only `LogoStore`. A logo is how the Laravel panel looks, not a
  firewall use case; no Firewall, Action or listener reads it, and nothing
  else would share it. Core owns only the content check (`Logo`). An
  integration with its own panel (a WordPress admin, say) keeps its logo in
  its own storage; if two ever need to share one, the store moves behind a
  `Core\Contracts` repository with `SetLogo`/`ForgetLogo` Actions.
- The stored copy of the edge networks' ranges is the same kind of
  exception: the panel and `shieldon:edge-ranges` change it through the
  Laravel-only `EdgeRangesEditor` on `EdgeRangesStore`. Core owns the
  checks (`EdgeRanges::canonical()`, `manual()`, `parse()`); plain PHP
  keeps its copy in files (`EdgeRanges::write()`, `load()`). If another
  integration needs the same database copy, the store moves behind a
  Core contract with its Actions.

## Performance baseline

- Hot path: at most one read and one atomic write per counter per request
  where the store allows it (Redis `INCR` + `EXPIRE`, cache `increment`).
- No full scans on the request path. Clean-up runs on a schedule.
- Logging is queued (a listener dispatches a job), never written synchronously
  in the middleware.
- The settings in force are one cache read per request (the settings table
  on a miss) and are resolved over the static configuration once per request.
- The pipeline's order and switches are settings, read with them. The
  panel's components are one more cache read, and only while one of them
  is switched on (`PipelineCatalog::running()`); a stage that is off is
  never built. A component's conditions are compared in memory, without
  regular expressions.
- The panel's logo is not a setting: it lives in its own table
  (`shieldon_files`, `LogoStore`) and is read only by the panel, so a
  256 KB image never reaches the settings cache on the request path.

## Frontend (admin panel)

- React 19, TypeScript (strict), Tailwind CSS 4, Vite, TanStack Query for
  server state, React Router. No jQuery, no Bootstrap.
- Talks only to the package's JSON API. Built assets live in `public/` and are
  published to the host app; the host app never needs Node.
- Accessible (labels, focus management, contrast), i18n strings. Light only:
  one light design, no dark mode or theme switcher; `color-scheme: light`
  keeps native controls light on a dark system.
- The same frontend runs in the Python, TypeScript and Go ports, copied
  unchanged, against the same HTTP API. That API is a language-neutral
  contract in `contracts/panel/`: the OpenAPI document, a seed, golden
  cases a port replays, and screenshot baselines of every page that
  `scripts/panel-screenshots.mjs` (Node and Chromium, dev-only) takes
  from a mock of the cases or from a port's running server, and compares
  pixel by pixel outside an allow-list of runtime-specific regions. A
  change to the panel's API or pages changes the contract here first;
  [contracts/panel/README.md](../../../contracts/panel/README.md) is the
  guide for ports: copying it, recording the PHP commit in `UPSTREAM`,
  replaying the cases, comparing the screenshots and updating.

## Testing and quality

- Pest. Core tests never boot Laravel. Repository implementations share one
  contract test suite. Laravel tests use Testbench.
- `composer check` (Pint, PHPStan level 8 with Larastan, Pest) passes on the
  whole matrix: `docker/test.sh composer check`.
- Frontend: `npm run build`, `npm run lint`, `npm run typecheck`, and component
  tests (Vitest + Testing Library) pass.
