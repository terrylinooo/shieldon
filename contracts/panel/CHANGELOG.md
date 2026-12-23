# Changelog

The Panel API contract's versions (`info.version` in `openapi.json`),
newest first. See "Versions" in `README.md` for what makes a major, a
minor or a patch change.

## 1.0.0

The first version: the 66 routes of the PHP package's panel as 67
operations (`GET /` and `GET /{page}` are one route), the shared error
answers, the session cookie and CSRF scheme, the shell bootstrap
(`ShellBootstrap`) and the `x-shieldon-*` extensions: `auth`,
`permission`, `sudo`, `state-changing`, `throttle` (with its shared
`bucket`), `path-catch-all` and `ecosystem`.
