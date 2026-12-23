# Changelog

The Panel API contract's versions (`info.version` in `openapi.json`),
newest first. See "Versions" in `README.md` for what makes a major, a
minor or a patch change.

## 1.3.0

The frontend's words about the PHP package, which each port words for
its own runtime:

- README, "The frontend's own words": the full list of the keys whose
  English speaks of the PHP package (`php artisan` and `shieldon:`
  commands, `config/shieldon.php`, `.env`, Laravel, TrustProxies,
  `laravel/mcp`, a Blade component, a PHP class, PHP itself, where the
  PHP package keeps its data), with the page that shows each. New in
  it: `edgePage.intro`, `edgePage.proxyHint`, `ranges.intro`,
  `settings.intro`, `stage.rule_list.description`,
  `stage.cookie.description`, `stage.multi_session.description`,
  `help.edge.sync_on_change`, `help.edge.skip_trusted_bots`,
  `help.edge.providers.google.credentials`,
  `apiDocs.mcp.limit.never_block`, and the labels about Laravel's
  cached routes and configuration, its container and its Gate
  (`mcp.status.not_routed`, `system.storage.custom`,
  `system.state.not_routed`, `system.state.auth_mode.gate`,
  `system.row.config_cached`, `system.row.routes_cached`,
  `apiDocs.status.not_routed`); and the three such texts the
  components write themselves (the login page's `php artisan
  shieldon:admin create`, the API keys page's `composer require
  laravel/mcp`, and `config/shieldon.php`, the file the System page
  names when `SystemInfo.config_file` is null). A port words these keys in its copy of
  the locale files, and changes nothing else of `resources/panel`.
- `screenshots/allowlist.json`: regions for those words where a
  baseline shows them, on `Components.png`, `Settings.png`, `Edge.png`
  and `EdgeRanges.png`. Each holds the main column from the first such
  text to the bottom, as a longer wording moves the rest of the page,
  and the sidebar below y 831, where its foot moves with the page's
  height; the sidebar's navigation stays compared. On `Edge.png` a
  third holds the page head's button, which an intro in fewer lines
  moves up (from y 128 to 148). The region of
  `ApiKeys.png` (the MCP status) is narrowed the same way, from the
  page's whole width. The other regions are unchanged, and so are the
  baselines.
- `PipelineStage.description` is `x-shieldon-ecosystem`: a built-in or
  an app stage's description is the server's own wording, and the PHP
  package's names `shieldon:ban`, `shieldon:honeypot generate`,
  `<x-shieldon::cookie-script />` and the session middleware. The cases
  are unchanged and keep the PHP package's as the reference; a port
  compares a built-in or an app stage's as any string, and a
  component's as recorded (README, "What is compared").

## 1.2.1

Corrections; nothing a port serves differently from what the contract
already asked:

- `resetEdgeRanges` no longer documents a 422: a reset takes no input
  and no request reaches one.
- A case's `content-security-policy` holds the policies of every such
  header, sorted and joined by `, ` (README, "Cases"). The logo's two
  policies were recorded as one: its cases now expect
  `default-src 'none'; style-src 'unsafe-inline'; sandbox, frame-ancestors 'none'`,
  as "every answer carries `frame-ancestors 'none'`" already said.
- The screenshots of the edge blocklist follow the frontend's English
  plurals ("1 change waits for the next sync").

## 1.2.0

Visual parity: `screenshots/` holds the baselines of the panel's 16 pages
(1440x900, and 390x844 for the login page, the dashboard and the rules),
taken by `scripts/panel-screenshots.mjs` from the PHP repository, with
`pages.json` (the pages, their paths and viewports, and the case each
takes its data from), `allowlist.json` (the regions a port may show
differently, each with the reason) and `browser.json` (the Chromium that
took them). `cases/`: one `--screen-` case per page
(`getLoginPage--screen-login`, `getShellHome--screen-dashboard`,
`getShellPage--screen-rules`...), with exactly the requests the frontend
sends as the page loads, its queries included (`/api/rules?page=1&per_page=25`).
The harness signs in as the seed's `client` (its `User-Agent` on every
request) and checks that the server recorded the sign-in so: a port must
see the browser at `127.0.0.1`. The edge networks' bundled range lists
(`src/Core/Http/EdgeRanges`) and their dates are part of the contract at
`UPSTREAM`. README: "Screenshots", "Updating from the PHP repository".

The API is unchanged.

## 1.1.0

The seed and the golden cases a port replays: `seed.json` (sample data
at a frozen instant, 2026-12-01T12:00:00+00:00, plaintext sample
passwords hashed on load), `cases/` (every operation's success and
failures, as steps with what the PHP panel answers and placeholders for
what varies) and `case-exceptions.json` (the documented statuses no case
can reproduce, and why). README: "The seed", "The cases". `case.schema.json` and
`seed.schema.json`: the JSON Schemas the case files and the seed fit.

The API itself is unchanged; these descriptions say more of what it
already does: `Throttled` (the sign-in throttle's 429 carries the route's
`X-RateLimit-*` on an operation with a route limit), `LogoState.url` and
`getLogo`'s `v` (the logo's version is the first 16 hexadecimal digits of
the SHA-256 of its bytes; Cache-Control's directives come in any order).

## 1.0.0

The first version: the 66 routes of the PHP package's panel as 67
operations (`GET /` and `GET /{page}` are one route), the shared error
answers, the session cookie and CSRF scheme, the shell bootstrap
(`ShellBootstrap`) and the `x-shieldon-*` extensions: `auth`,
`permission`, `sudo`, `state-changing`, `throttle` (with its shared
`bucket`), `path-catch-all` and `ecosystem`.
