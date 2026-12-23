# Changelog

The Panel API contract's versions (`info.version` in `openapi.json`),
newest first. See "Versions" in `README.md` for what makes a major, a
minor or a patch change.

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
