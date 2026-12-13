# Changelog

All notable changes to this package are listed here. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the package
uses [Semantic Versioning](https://semver.org/).

## [3.0.0] - Unreleased

A rewrite. 3.x keeps what 2.x did (IP, user agent, header, rDNS and
trusted crawler rules; frequency, JavaScript cookie, referer, session and
online limits; CAPTCHA challenges; temporary bans that can become
permanent; an admin panel; notifications) on a new code base. See
[UPGRADE.md](UPGRADE.md) to move a 2.x site.

### Added

- A Rule components page in the panel (`components:view`): every
  inspection stage as a card in the order it runs, with what it decides
  and costs, its options (moved from the Settings page), a switch and up
  and down buttons that a screen reader announces. Only what differs
  from `shieldon.stages`, which stays the default, is stored: the order
  once it moved (`pipeline.order`) and the switches set against the
  configuration (`pipeline.enabled`, `pipeline.disabled`)
  (`components:update`). "Back to the configuration" on the page, and
  the new `shieldon:pipeline [--reset] [--force]` command, forget them.
  An order the server's order check finds an error in is refused, with
  the findings; a change that loosens the firewall (everything off, the
  stored rules off while temporary bans are on, a component allowing
  above the stored rules or the IP rule) asks for the password again.
  Changes run one at a time under a cache lock, and one made against a
  pipeline someone else has changed since is refused (409). Shieldon's own stages left out of
  `shieldon.stages` are listed switched off. A stage that is off is never
  built.
- A honeypot: decoy URLs that look like payment, order and account
  endpoints, which no person requests. `php artisan shieldon:honeypot
  generate [--count=] [--keyword=*] [--force]` writes them to a trap file
  (`shieldon.honeypot.file`, `shieldon-honeypot.json`), never a path a
  route, the panel or the challenge form answers; `list` shows them and
  `check` fails on one a route took since. A zero-dependency Vite plugin
  (`resources/vite/honeypot.js`) hides them in the built scripts as code
  that never runs, at the start, middle and end of the first, middle and
  last chunk, keeping source maps correct. `HoneypotRule`, on by default
  after the trusted crawlers and inert without the file, denies a request
  to a trap (any method) and bans the address for
  `honeypot.ban_seconds` (a day; 0 for good, which reaches the edge
  firewalls): logged as `honeypot`, alerted as `honeypot_ban`. A
  browser's cross-site or subresource request (Sec-Fetch headers) is
  denied without a ban, and so is an internal address; a client claiming
  a crawler's user agent the trusted crawlers stage could not verify is
  banned for 10 minutes at most. Each trap gets a route of its own,
  unnamed (so Ziggy and Wayfinder never list it), through the firewall
  middleware, which now inspects a request once however often it is
  listed. `list --json` prints the paths for a build without Vite. The
  order check warns when a stage that can allow runs below the honeypot,
  and `shieldon:doctor` reports the trap file, traps a route took, a
  stale or missing route cache in production and a TrustProxies that
  trusts every address.
- Scanner probes: `ProbeRule`, on by default after the honeypot, denies a
  request (any method) for a path vulnerability scanners try and bans the
  client at the 3rd within 10 minutes for a day (`probes.ban_after`,
  `probes.ban_window`, `probes.ban_seconds`; 0 for good, which reaches
  the edge firewalls): logged as `scan_probe`, alerted as `probe_ban`
  (off in `notifications.events` by default). The probes are counted over
  the current window and the one before, so spreading them across windows
  does not dodge the count, and an IPv6 client by its network
  (`ipv6_prefix`, /64); requests arriving together store one ban. The
  paths come in groups in `Shieldon\Core\Probes\DefaultCatalogue`,
  versioned with the package (dotfiles, WordPress, database admin tools,
  server information, other CMSs, framework debug tools, configuration
  files, backups, web shells, devices, and `php_files`, off by default):
  `shieldon.probes.catalogue` defaults to it, `probes.extra` adds groups
  and patterns to it. `DefaultCatalogue::OFF` names the groups off by
  default, and the settings hold only the changes from it
  (`probes.disabled_groups`, `probes.enabled_groups`), so a group a later
  release adds keeps its default, on, or off when it ships in `OFF`,
  while the choices a site saved stay. The
  administrator's own patterns (`probes.patterns`) and exceptions
  (`probes.exceptions`) are added on the Rule components page, which
  lists each group's patterns, says whether the stage is on and tests a
  path. Patterns are not regular expressions: `/path`, a trailing `/` for
  everything below, `**/` at the start for any depth, `*` within a
  segment, letter case ignored; a setting that does not compile, or would
  take the catalogue past 5000 patterns, is refused. Paths are compared
  decoded and resolved (`/%2eenv`, `//.env`, `/.ENV`, `/.env.` are
  `/.env`), against an index by segment: a request costs a hash lookup
  per segment of its path, plus a Glob comparison with each pattern that
  has a star in every segment (about 30 shipped).
  `Shieldon\Core\Probes\StaticAppRoutes` lists the app's own paths
  outside Laravel. A route of the app always wins over a pattern; a
  fallback, a catch-all route (parameters only, one taking `/`) or a
  honeypot trap does not count, and a route that looks the path up
  (`/{slug}`, `/{user}/{repo}`, `storage/{path}`) counts unless it
  answers 404. Since most probes match no route, the provider adds
  `CatchProbes` to the end of the global middleware
  (`probes.catch_unrouted`): it runs the firewall after a request no
  route served (a 404) whose path is a probe, or only the probes stage
  (`Firewall::inspectWith()`) where the firewall had already let the
  request through to a lookup route that answered 404; and, through the
  router's `RouteMatched` event (resolved from the request's container,
  for Octane), before a fallback or catch-all route's handler runs. A
  request a fixed route answers costs a status read, the homepage
  included; one a catch-all route takes, a match of the catalogue. The
  route lookup never binds a route,
  so the request in flight keeps its bound models, and it uses the
  scheme and host the app sees. `shieldon:doctor` reports the catalogue,
  a stage that cannot be built, the catalogue's paths a route answers and
  a setup where the stage cannot see unrouted requests.
- **Breaking:** when no stage decides, `InspectionPipeline` (and the panel's
  pipeline trial) return `Verdict::undecided()`, an allow that says no stage
  decided, rather than `Verdict::allow()`. Its action is still `Allow`: test a
  verdict with `isAllowed()` or its `action`, not by comparing it with
  `Verdict::allow()`.
- `honeypot.ban_cross_site` and `probes.ban_cross_site` (*Ban requests
  made for other sites*, off by default): on, a request whose
  `Sec-Fetch-Site` is `cross-site` or `same-site` bans too, catching a
  naive scanner that forges the header, at the cost of letting any page
  get its visitors banned by embedding the URL. A scanner that sends what
  a typed address sends (`Sec-Fetch-Site: none`, `Sec-Fetch-Dest:
  document`) is denied but never banned, whatever the switch says. The
  Sec-Fetch and claimed crawler logic the two stages share is
  `Shieldon\Core\Inspection\Tripwire`.
- A ban a stage asks for can wait for several requests:
  `BanRequest::for($seconds)->waitingFor($count, $withinSeconds)`, counted by
  `RequestedBans` in the counter store (new optional argument; without
  one, the first request bans). The panel's dry run says how many.
- Bans a stage asks for: `Verdict::deny(..., ban: BanRequest::for($seconds))`
  (or `BanRequest::forGood()`) and `RequestedBans` in the `Firewall`
  store them, so the stage stays free of side effects and the ban
  dispatches `IpBanned` like any other. `StageDescription::bans` marks
  such a stage: the order check reports `ban_before_allow` when it runs
  above a stage that can allow. A ban a stage asked for is alerted as
  `stage_ban` (`honeypot_ban` for the honeypot's); the panel's dry run
  says the ban it would ask for and stores none.
- The edge firewalls get only the bans that do not expire, and the manual
  bans first: an automatic ban that expires (a honeypot's, a stage's)
  stays in the app, so it never pushes a manual ban past the cap. They
  are read with `RuleRepository::edgeBans()` and `countEdgeBans()` (new
  in the contract; a migration adds two indexes on the rules table), so
  a sync reads what it pushes, not every ban. `PdoSchema::create()` adds
  the indexes a table there is lacks, on MySQL too, so running it again
  after an upgrade is enough.
- `shieldon:doctor` warns when TrustProxies trusts every address (`*`),
  set with `trustProxies(at: '*')` or an app's own TrustProxies: a forged
  `X-Forwarded-For` then picks the address every automatic ban falls on.
- Components built in the panel without code (`components:create`,
  `components:update`, `components:delete`): conditions on the path,
  method, headers, user agent or address, all or any, then allow, deny or
  challenge; no regular expressions. The path is read as the router
  matches it and resolved; a deny matches on either reading, an allow
  only on both, so dot segments cannot walk around a rule. "Starts
  with" stops at a segment, and `GET` also matches `HEAD`. Logged as `custom_rule` with the
  component's name; created, changed, deleted and reordered in the audit
  log. A dry run on the page says which stage would decide a sample
  request without counting or storing anything. **Run `php artisan
  migrate`**: they live in the new `shieldon_components` table
  (`shieldon.database.tables.components`).
- The path a visitor is logged with is the request's own path as the
  router reads it, so a trailing slash or a doubled one stays
  (`/admin/` is no longer logged as `/admin`); searches by path match it
  as sent.
- `DescribedStage`: a stage that says its id, name, description, kind,
  verdicts, cost and options (`StageDescription`), read statically. The
  built-in stages implement it. A plain `Stage` still works, listed by
  its class name.
- `shieldon:doctor` and the System page report the pipeline: how many
  stages are on, whether the stored order differs from
  `shieldon.stages`, the stages switched on the page, the stages it
  names that are gone, the stored components that no longer fit, and
  what the order check finds. The settings API gives each setting its `stage`.
- `Shieldon\Core`: a framework-agnostic firewall that depends only on PHP
  8.2 and `psr/*` interfaces. A `Firewall` runs an `InspectionPipeline` of
  `Stage`s and returns a `Verdict` (allow, deny, challenge or queue); it never
  reads superglobals, sends headers or exits.
- Rules as stages: `IpRule` (IPv4/IPv6 CIDR allow and deny lists),
  `RuleListRule` (stored allows and bans), `TrustedBotRule` (search engines
  and social networks verified by reverse and forward DNS, with lookup
  budgets), `UserAgentRule`, `HeaderRule`, `RdnsRule`.
- Filters as stages: `FrequencyFilter`, `CookieFilter`, `RefererFilter`,
  `MultiSessionFilter`, `SessionLimitFilter`. IPv6 clients are counted per
  network (`/64` by default), so rotating addresses inside one network does
  not reset a count.
- Storage contracts (`RuleRepository`, `CounterStore`, `LogRepository`,
  `SettingsRepository`) with PDO implementations for MySQL, PostgreSQL and
  SQLite, a PSR-16 counter store and in-memory stores, all checked by one
  contract test suite.
- CAPTCHA drivers: an image CAPTCHA (GD, no third party), a proof-of-work
  check (`pow`: the browser finds a number by hashing, no third party, no
  typing), a slider puzzle (`slider`: drag a piece into the gap of a GD
  picture, or use the arrow keys; no third party; a per-client miss
  limit, which `max_misses = 0` turns off, and scaled backgrounds kept
  in `slider.cache_path`), reCAPTCHA v2 and v3, Cloudflare Turnstile. Solving one lifts the temporary ban and starts
  the visitor's counts over.
- `HasStyles`: a CAPTCHA driver whose form needs styles hands them to
  the page, which puts them in its nonce'd `<style>`. Shieldon's challenge
  layout does so through `@stack('styles')`; a layout published before
  this release lacks the line and shows the slider unstyled, which
  `shieldon:doctor` points out.
- Actions shared by every platform: `BanIp`, `UnbanIp`, `AllowIp`,
  `RevokeAllow`, `ResetCounters`, `ResolveChallenge`, `UpdateSettings`,
  `PruneExpired`; PSR-14 events for each of them and for blocked visitors.
- Run-time settings: `SettingsSchema` names what may be edited without a
  deploy, and `Settings` layers the stored values over the static
  configuration, validated.
- Laravel 12 and 13 integration: the `shieldon` middleware, Eloquent
  repositories, a cache counter store, migrations that `php artisan
  migrate` runs from the package (nothing to publish; an upgrade brings
  its new ones, and a copy the app published runs instead of the
  package's), publishable Blade pages
  for challenges, rejections and the online queue (15 locales: en, zh_TW,
  zh_CN, ja, ko, fr, de, es, pt_BR, it, ru, tr, vi, id, and ar with RTL
  support; dark mode, accessible), JSON answers with `Retry-After`, queued logging,
  Laravel Notifications (mail, Slack, Discord, Telegram), the `Shieldon` facade, a
  `CaptchaManager` apps can extend, and `php artisan about` support.
- Alerts without Laravel: `Shieldon\Core\Alerts` sends ban alerts to
  Slack and Discord webhooks and Telegram bots through any PSR-18 client
  (`Psr18WebhookPoster`, or your own `WebhookPoster`). `SendBanAlerts`
  (`throttled()` or `unthrottled()`) listens to `IpBanned` and
  `BanEscalated`, and `Shieldon\Core\Dispatch\EventDispatcher` is a
  minimal PSR-14 dispatcher to register it with. `AlertComposer` words the
  alerts in English or in the messages you give it, now or lazily.
- `AlertThrottle` sends at most one alert per kind every 10 minutes,
  shared by every worker through the `CounterStore`, then one "N more
  bans during this period" summary, kept for an hour if no job sends it
  sooner. Late windows are summed into one, so a ban sends at most two
  messages per channel. A `scope` keeps the counts of two listeners apart.
- `AlertChannels::fromSettings()` builds the Slack, Discord and Telegram
  channels from flat settings (`slack_webhook_url`, `telegram_bot_token`,
  ...), leaving out the empty ones.
- `DeferredAlerts` holds a request's ban events and sends their alerts
  when you call `send()`, from a shutdown function after the response.
- `SendBanAlerts` takes its kinds as `AlertKind` cases or their values
  (`'manual_ban'`) and refuses an unknown one. `InvalidAlertSetting::$key`
  names the setting at fault. `AlertThrottle` refuses a `lookback` above
  1000 windows and a `window × (lookback + 1)` above 366 days.
- The senders keep their webhook URL or bot token in a `Secret`, which
  hides it from `var_dump()` and refuses `serialize()`; senders of your
  own can use it too. `AlertLog::describe()` gives a logger of your own
  the same safe failure text as the error log.
- Alert failures never reach the request: `AlertChannels::fromSettings()`
  and `build()` leave out a channel whose setting is malformed, and a channel that fails is
  reported, by name, with the kind of error but never the URL or token.
  The messages show no link previews and cannot ping anyone or format
  themselves (Slack gets plain text blocks). The Laravel Slack
  notification now uses the same payload.
- Laravel alerts on Discord and Telegram, with no extra package, next to
  mail and Slack: `SHIELDON_NOTIFY_DISCORD_WEBHOOK`,
  `SHIELDON_NOTIFY_TELEGRAM_TOKEN` and `SHIELDON_NOTIFY_TELEGRAM_CHAT_ID`.
  The Slack, Discord and Telegram channels post Core's payloads through
  Laravel's HTTP client. Their URLs and tokens are read from the
  configuration when an alert is sent, so they never reach the queue or
  `failed_jobs`, nor the errors and the logs.
- Laravel alerts are throttled: one per kind every 10 minutes
  (`shieldon.notifications.throttle`, `SHIELDON_NOTIFY_THROTTLE_WINDOW`),
  counted in the counters' cache store so every worker shares it, then
  one "N more bans during this period" summary, sent by a delayed queued
  job when the window ends (by the next ban on a `sync` connection).
  A window of `null` or `0` sends every alert.
- `php artisan shieldon:alert-test` sends a test alert to every route and
  reports each one, with what the service answered; `shieldon:doctor`
  checks the routes and the throttle without sending.
- `AlertComposer` takes the site's `url`, shown in the "Site" line.
- Edge firewalls: `Shieldon\Core\Edge\EdgeSync` pushes the permanent bans
  to a Cloudflare IP list blocked by one WAF custom rule, so those clients
  are dropped before they reach the server. It reconciles: each run diffs
  the active bans (most recent first, up to a cap) against the list and
  applies the difference in batches, so lifted and expired bans and hand
  edits converge, and `run(dryRun: true)` only reports it. Special-purpose
  ranges, never-block addresses, the allow list and verified crawlers
  (`TrustedBotRule::isVerified()`) are never pushed; the API token is
  kept in a `Secret` and redacted from every error. See
  [docs/3.x/edge-firewalls.md](docs/3.x/edge-firewalls.md).
- Edge firewalls in Laravel: a `shieldon.edge` config section (drivers,
  credentials from `SHIELDON_EDGE_*` keys in `.env`, cap, `never_block`,
  dry run, queue), `php artisan shieldon:edge-sync [--dry-run]` (one line
  per provider, exit code 1 when one failed), a queued
  `SyncEdgeFirewall` job a few seconds after a permanent ban, an unban,
  an allow, a change to the allow list in the settings, an escalation or
  a prune, and one lock so the two never run at once. `HttpEdgeHttp`
  sends through Laravel's HTTP client.
- Each edge sync is recorded (`EdgeStateRepository`, with in-memory, PDO
  and database implementations; the `SyncEdge` action dispatches
  `EdgeSynced`). The panel's dashboard shows the last sync of each
  provider, and the Rules page says where each permanent ban stands at
  the edge (synced, partly, waiting, or kept off and why), in all four
  locales. `GET {panel}/api/edge` returns the same.
- `shieldon:doctor` checks the edge drivers, the exclusions, the cap and
  the last sync; `--edge` asks each provider for its list to prove the
  credentials and permissions.
- An Edge firewalls page in the panel: the sync status, the options
  every sync follows (dry run, sync on change, verified crawlers, cap,
  `never_block`), and one card per provider with its switch, its fields,
  a link to its least-privilege setup in `docs/3.x/edge-firewalls.md`, a "Test
  connection" button (reads the provider's list, changes nothing) and
  "Sync now" (queues the usual job; the dry run applies). Both actions
  are POST, CSRF-checked, behind `viewShieldon` and rate limited. The
  values are run-time settings (`edge.*` in `SettingsSchema`), so a value
  saved there replaces the `config/shieldon.php` one at the next sync and
  "Use config value" brings it back; a change queues a sync. The
  trusted-proxy preset is shown read-only. All four locales.
- The addresses each edge provider blocks, in the panel: what it held
  after its last sync (`EdgeStateRepository::entries()` and
  `countEntries()`, paged and searched on the server, a whole address
  searched in its canonical form; the provider is never asked), the bans waiting for the next sync and those kept off it,
  each with its ban and a link to it on the Rules page, and the entries
  the next sync removes. Changes go through the permanent bans, which
  stay the one source of what is pushed: adding an address bans it
  (`BanIp`), removing lifts the ban (`UnbanIp`) or keeps it and adds the
  address to `edge.never_block` (the new `KeepOffEdge` action). The Rules
  page takes `?ip=`.
- The edge networks' ranges in the panel: for each trusted-proxy preset,
  whether it is in use, where its ranges come from, their counts, an
  address check, and edits to the database copy every server reads (add,
  remove, refresh from Cloudflare's or AWS's list, reset to the shipped
  ranges, which also clears a copy that cannot be read) through `EdgeRangesEditor`, which `shieldon:edge-ranges` now
  uses too. Ranges added by hand go through `EdgeRanges::manual()`, which
  also refuses private and special-purpose ranges. A refresh replaces
  hand edits.
- `SettingType::Secret` for credentials stored as settings:
  `UpdateSettings` stores them only sealed by a `SecretBox` (in Laravel,
  the encrypter, keyed by `APP_KEY`), the settings API answers only
  whether one is set, and `Settings::secret()` opens one where it is
  used. `UnreadableSecret` names a stored credential that cannot be
  opened, and `shieldon:doctor` lists them. `SettingType::Names` reads a
  list of names, or names separated by commas as an environment variable
  gives them.
- Trusted-proxy presets for the client IP behind an edge network:
  `TrustedEdge` (`cloudflare`, `aws`, `google` or `gcp`, `azure`) with
  each edge's header and its published ranges, shipped as data;
  `VisitorFactory::forEdge()` in Core and
  `shieldon.trusted_proxies.preset` (`SHIELDON_TRUSTED_PROXY_PRESET`) in
  Laravel. `php artisan shieldon:edge-ranges` refreshes the ranges into
  the database (`shieldon_files`), where every server reads the same
  copy through the settings cache; `--path` writes a file instead
  (`EdgeRanges::write()`, read by `EdgeRanges::load()` in plain PHP), and
  `EdgeRanges::toArray()`/`fromArray()` keep them in a store of your
  own. `VisitorFactory` can skip the entries a proxy appends after
  the client's address (Google's load balancer).
- [docs/3.x/several-servers.md](docs/3.x/several-servers.md): running on several servers
  behind a load balancer (what lives in the database and the cache store;
  what must be shared; queue workers; `onOneServer()`;
  trusted proxies; plain PHP). `shieldon:doctor` warns, without failing,
  when the counter, settings or edge lock cache store uses the file or
  array driver. The session filters count by the id in the session
  cookie, which Laravel keeps on every server with the same `APP_KEY`, so
  the session driver needs no sharing and is not warned about. Every
  schedule example uses `->onOneServer()`.
- Artisan: `shieldon:install`, `shieldon:doctor`, `shieldon:ban`,
  `shieldon:unban`, `shieldon:list`, `shieldon:prune`, and
  `shieldon:migrate-config` to convert a 2.x `config.json`.
- An admin panel (React, TypeScript, Tailwind CSS) behind a login of its
  own: dashboard, rules, logs and settings, with a JSON API protected by
  Laravel's session and CSRF checks. It has one light design,
  with no dark mode or theme switcher. The built files ship in `public/`;
  the host app needs no Node.
- Panel accounts of Shieldon's own (`shieldon_users` table), separate
  from the app's users: a login page at `{panel.path}/login` with
  throttled attempts that never say whether a username exists, a session
  key of its own, a new session ID on sign-in, an idle timeout
  (`shieldon.panel.session_minutes`) and sign-out by POST. Nothing in the
  panel opens without signing in, in any environment.
- A permission matrix (area by action) enforced by the server on every
  panel endpoint, with Owner, Admin, Operator and Viewer presets editable
  per account. Only Owners manage accounts; the last Owner can be neither
  deleted nor demoted. The panel hides what an account may not use.
- Two-factor authentication with TOTP (RFC 6238, in `Shieldon\Core\Auth`),
  a QR code drawn in the panel, 10 hashed single-use recovery codes and
  replay protection; Owners can require it per role and reset it.
  Sensitive changes ask for the password again after 15 minutes.
- An audit log (`shieldon_audit` table) of every change made in the
  panel or by `shieldon:admin`, `shieldon:ban` and `shieldon:unban`, and
  of every sign-in and sudo confirmation (with the second factor used,
  so a recovery code in use stands out), failed password or code, and
  sign-out: who, what, the
  target, the values before and after (secrets never recorded), the
  address and the user agent. The panel's Audit log page (`audit:view`)
  filters it by who, area, event and time; `shieldon:prune` deletes
  entries older than `shieldon.audit.retention_days` (365) or
  `--audit-days`.
- A REST API v1 under `{panel.path}/api/v1` (rules, logs, dashboard, edge
  status, sync, test and blocklists, settings, audit log) with an OpenAPI
  3.1 document, taking API keys (`shd_...`, new `shieldon_api_keys`
  table) made on the panel's API keys page: scopes out of the maker's own
  permissions (read only by default) and re-checked on every request,
  shown once and stored as a SHA-256 hash, an expiry, an optional CIDR
  allow list and a rate limit per key, revoked at once and with the
  account that made them. Stateless (no
  session or CSRF), errors in one JSON shape, every change and refused
  key in the audit log. `shieldon.api` configures it.
- An MCP server for AI agents at `{panel.path}/mcp` when `laravel/mcp`
  is installed, on the same API keys: `get_dashboard`, `search_logs`,
  `list_rules`, `check_ip`, `explain_ip`, `get_edge_status`, `ban_ip`,
  `unban_ip` and `sync_edge`, each under the key's scopes. Write tools
  take `dry_run`; a key can be made so its writes wait for a person on
  the panel's new Approvals page (`approvals:view`, `approvals:update`,
  new `shieldon_approvals` table), where they are approved, rejected or
  expire. Each request goes out to the alert routes as it comes in
  (`approval_requested`, on by default in `shieldon.notifications.events`)
  with a link to that page. No key, through MCP or the REST API, may ban a private or
  reserved range, an address in `edge.never_block`, an allowed address or
  a verified crawler, or more than its bans an hour
  (`shieldon.api.bans_per_hour`, 20). `shieldon.mcp` configures it; see
  [docs/3.x/mcp.md](docs/3.x/mcp.md). The panel's API keys page
  shows how to connect an agent: the endpoint URL, whether the server is
  ready, turned off or missing `laravel/mcp`, the tools and their scopes,
  and the client setup to copy, with the key filled in right after it is
  made.
- API docs in the panel, from a link at the top right (`api_keys:view`):
  the REST API's OpenAPI document read in the panel (this install's base
  URL, sign-in, errors, pages, each endpoint with its scope, parameters,
  body, answers and a curl example, and a download of `openapi.json`;
  every answer, shared error and request body with a JSON example, which
  the tests hold to its schema and to what the endpoint answers) and
  the MCP server's tools from their own definitions (parameters, scopes,
  writes, `dry_run`, approval), served to the panel's session at
  `{panel.path}/api/docs`.
- An account menu at the foot of the panel's menu: the account, the API
  keys, the language (15 languages including Arabic with RTL layout, kept in the
  browser) and Sign out; in gate mode, the app's user by name.
- `shieldon:admin create|password|delete|list|reset-2fa`;
  `shieldon:install` offers to create the first Owner; `shieldon:doctor`
  checks the panel's sign-in.
- `shieldon.panel.auth = "gate"` lets the app's users in through the
  `viewShieldon` gate instead, with optional `shieldon:<area>:<action>`
  gates per permission.
- A custom logo for the panel, uploaded on its Settings screen (PNG, JPEG,
  WebP or SVG, up to 256 KB, kept in the new `shieldon_files` table) or set
  with `shieldon.panel.logo`. `Shieldon\Core\Branding\Logo` checks a file
  by its content and refuses SVGs that could run script.
- The panel shows the official Shieldon logo (the shield, the elephant and
  the wordmark) as a vector file when no custom logo is set, sharp on any
  screen. The logo, the custom one too, has a box of its own at the top
  left, above the menu: it is as tall as the top bar, so the two form one
  header row, and stays in place while the page or the menu scrolls. The
  browser tab shows the shield and elephant as an SVG favicon, with a
  32-pixel PNG for older browsers and a 180-pixel icon on white for a
  phone's home screen. All ship with the panel's built files, so a
  Content-Security-Policy with `img-src 'self'` allows them.

### Changed

- PHP 8.2 or later is required.
- Settings live in `config/shieldon.php` and the `shieldon_settings` table
  instead of `config.json`; rules, logs and settings live in the app's
  database, counters in its cache.
- The pages are Blade views that show no internal reason code unless
  `pages.show_reason` is on.
- `psr/http-message`, `psr/http-factory` and `psr/http-client` are only
  suggested: Core names them in `VisitorFactory::fromServerRequest()`,
  `Psr18FormPoster` and `Psr18WebhookPoster`, whose callers have them already.
- Reasons are named codes (`Shieldon\Core\Inspection\Reason`) instead of
  numbers; a stage of your own reports `Reason::CustomRule` with its own
  detail.
- Laravel alerts are worded by Core's `AlertComposer` with the package's
  translations, so mail, Slack, Discord, Telegram and plain PHP share one
  set of messages. `FirewallAlert`'s `BAN_ESCALATED`, `TEMPORARY_BAN` and
  `MANUAL_BAN` constants are gone: its `kind` is an `AlertKind` value,
  `summary.<kind>` or `test`. `FirewallAlert::toSlackWebhook()` is final;
  override `toAlert()` to change what the webhooks get.

### Removed

- The 2.x code (`Shieldon\Firewall`), its templates, assets, translations,
  `autoload.php`, the `config.json` panel and its password, and the
  `shieldon/psr-http`, `shieldon/event-dispatcher`,
  `shieldon/messenger` and `shieldon/web-security` dependencies.
- Integrations for frameworks other than Laravel. Other platforms use
  `Shieldon\Core` directly (see [Without Laravel](docs/3.x/without-laravel.md)).
- The XSS input filter, the CSRF check and HTTP basic authentication:
  Laravel provides all three.
- The iptables bridge (it needed a root helper, and behind a proxy it
  blocked the proxy; [fail2ban.md](docs/3.x/fail2ban.md) shows fail2ban reading a log of bans
  instead), and the 2.x storage drivers (file, Redis, MySQL,
  SQLite) with their data formats: 3.x stores through PDO, Eloquent and
  caches, and 2.x data is not imported.
- The messenger modules (LINE Notify, Rocket.Chat, SendGrid, Mailgun and
  others): use Laravel's mail or a notification channel. Slack, Discord
  and Telegram are built in, in Laravel and in `Shieldon\Core\Alerts`.

### Known limitations

- Temporary bans and escalation are kept per IP address, as in 2.x, while
  the filters count IPv6 clients per `/64`. A client rotating addresses
  inside its `/64` trips the filters again at once, because the count is
  shared, but each new address starts its own ban and its own escalation
  count. Keying bans on the network would also ban everyone sharing it, and
  a permanent ban on a `/64` is too blunt to be a default.
- The MySQL upsert uses `VALUES(column)`, deprecated since MySQL 8.0.20 but
  still supported, because MariaDB and MySQL 5.7 have no row alias.
