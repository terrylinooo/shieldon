# Changelog

The Panel API contract's versions (`info.version` in `openapi.json`),
newest first. See "Versions" in `README.md` for what makes a major, a
minor or a patch change.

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
