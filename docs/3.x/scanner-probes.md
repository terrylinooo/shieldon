# Scanner probes

[All documentation](README.md)

Vulnerability scanners try the same paths on every site: `/.env`,
`/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`,
`/vendor/phpunit/.../eval-stdin.php`, a web shell's name. The `ProbeRule`
stage denies those requests and bans a client that keeps trying. This
page covers the ban, the catalogue of paths, how to choose groups and
write patterns, why your own routes always win, and how the stage sees
requests that no route answers. Outside Laravel, see
[Without Laravel](without-laravel.md#scanner-probes).

## What it does

`ProbeRule` denies a request for a probe path, with any method, logged
with the reason `scan_probe`, and bans the client once it has made
`probes.ban_after` such requests within `probes.ban_window` seconds (3
within 10 minutes by default) for `probes.ban_seconds` (a day; 0 or null
for good, which also pushes it to the [edge firewalls](edge-firewalls.md)).
Each probe is denied either way: the count only spares a person who
followed one stale link, where a scanner tries dozens.

- The count is kept in the counter store, so it is shared by your
  servers when the store is (an `array` store forgets it after each
  request, so nothing is banned while `ban_after` is above 1; the doctor
  warns of it).
- It adds up the current window and the one before, so a scanner pacing
  its probes to the window's edge is still counted.
- It counts an IPv6 client by its network (`ipv6_prefix`, /64 by
  default), as the frequency filter does; each address the count catches
  is banned.
- Requests arriving together store one ban.
- The ban is [alerted](alerts.md) as `probe_ban`, which is off in
  `notifications.events` by default, as probes are the background noise
  of any public site.

## The catalogue

The paths come in groups, kept in `Shieldon\Core\Probes\DefaultCatalogue`
and updated with the package:

| Group | Examples |
|---|---|
| `dotfiles` | `.env`, `.env.*`, `.git/`, `.svn/`, `.aws/`, `.ssh/`, `.htpasswd`, `.DS_Store`, `.idea/`, at any depth |
| `wordpress` | `wp-login.php`, `xmlrpc.php`, `wp-config.php*`, `wp-admin/`, `wp-includes/`, `wp-content/plugins/` (not `wp-content/uploads`) |
| `db_admin` | `phpmyadmin*/`, `adminer*.php` at any depth; `/pma/`, `/adminer/` from the root |
| `server_info` | `phpinfo.php`, `info.php`, `server-status` |
| `cms` | Drupal, Joomla, Magento, TYPO3 and other CMS paths |
| `frameworks` | `_ignition/`, `telescope/`, `horizon/`, `_debugbar/`, `vendor/phpunit/`; `/actuator/` from the root |
| `config_files` | `config.json`, `config.php.bak`, `web.config`, `docker-compose.yml`, `composer.json` |
| `backups` | `*.sql` and its archives, `backup.zip`, `site.tar.gz`, `*.php.bak` and other editor copies; `/backup/`, `/backups/` from the root |
| `webshells` | `shell*.php`, `c99.php`, `wso*.php`, `alfa*.php` |
| `devices` | router, VPN gateway, Exchange, Tomcat, WebLogic and Solr paths |
| `php_files` | any `.php`, `.asp`, `.aspx` or `.jsp` URL; off by default, for an app that serves none |

A pattern that is an ordinary word (`backups`, `adminer`, `actuator`)
matches from the root only, so `/settings/backups` stays yours.

## Choosing groups and patterns

In `config/shieldon.php`:

| Key | What it holds |
|---|---|
| `probes.catalogue` | `DefaultCatalogue::GROUPS`. Keep it, so updates bring the paths scanners took up since; replace it to keep a list of your own. |
| `probes.extra` | Groups of your own, or patterns added to a group of the same name. |
| `probes.disabled_groups` | Groups switched off. |
| `probes.enabled_groups` | Groups of `DefaultCatalogue::OFF` switched on. |
| `probes.patterns` | Patterns of your own. |
| `probes.exceptions` | Paths that are never probes: those your site serves without a route, or used to serve (a site that moved off WordPress keeps old links to `/wp-content/...`). |
| `probes.ban_seconds`, `ban_after`, `ban_window` | The ban. |
| `probes.ban_cross_site` | Whether a request made for another site bans too; see [Hits that do not ban](#hits-that-do-not-ban). |
| `probes.catch_unrouted` | Whether the global `CatchProbes` middleware runs; see [below](#reaching-the-probes-no-route-answers). |

`DefaultCatalogue::OFF` names the groups off unless you switch them on
(`php_files`), and the two group settings hold only your changes from
that. A group a later release adds is on, unless the release ships it in
`OFF` because it may take paths an ordinary app serves; either way, the
choices you saved stay as they were.

On the panel's [Rule components](rule-components.md) page, the stage's
card switches the groups off and on, takes your own patterns and
exceptions, sets the ban, lists each group's patterns and tests a path
against the options saved, with the route that answers it if any (and
whether that route only looks the path up, see below); it says when the
stage is switched off, which denies nothing. The panel's settings
override the configuration, as everywhere.

## Writing a pattern

A pattern is written the way the catalogue's are, with no regular
expression:

| Pattern | Matches |
|---|---|
| `/wp-login.php` | That path, from the root. |
| `/wp-admin/` | A trailing `/`: the path and everything below it. |
| `/*.sql` | `*` stands for any characters within one segment. |
| `**/.env` | A first segment `**` matches at any depth: `/.env`, `/api/.env` and `/laravel/core/.env` alike. |

Letter case is ignored. A pattern needs at least 3 characters besides
`*` and `/`, and at most 8 stars, so none can take every path. A pattern
cannot end a segment with a dot, which no path compared keeps.

Paths are compared decoded and resolved, a `\` read as `/`, each segment
cut at a NUL byte and without trailing dots and spaces, so `/%2eenv`,
`//.env`, `/x/../.env`, `/.ENV` and `/.env.` are all `/.env`.

## A route of your app always wins

A path a route answers is never a probe, whatever the patterns say: an
app that serves `/info.php` keeps it.

- Routes that answer anything do not count: the fallback route, a
  catch-all (parameters only, one of which takes `/`, such as `/{any}`
  with `->where('any', '.*')` or `->where('page', '.+\.html')`) and the
  honeypot's traps.
- A route that looks the path up counts while it serves the path, and
  stops counting when it answers 404: one of parameters only
  (`/{user}/{repo}`, `/{slug}`), or a prefix with a parameter that takes
  `/` (`storage/{path}`, which serves the local disk, `/docs/{path}`). So
  `/{slug}` keeps `/backup` if it has such a page and denies it if not,
  and `/storage/exports/data.sql` downloads while the file is there.
  This holds with the `shieldon` middleware on that route, or global,
  too: the firewall let the request through, the route answered 404, and
  the probes stage alone looks again (no other stage counts the request
  twice), unless a stage allowed the request outright (the allow list, a
  trusted crawler).
- Whether a parameter takes `/` is found by matching its pattern against
  sample paths, so an odd pattern may be missed; give such a route a
  fixed segment, or list its paths as exceptions.
- The lookup uses the scheme and host the app sees (domain routes,
  `https` routes, a trusted proxy's forwarded host) and never binds a
  route, so the request in flight keeps its models.
- A path a route answers for other methods only (a 405) is not caught
  either.

`shieldon:doctor` lists the catalogue's paths your fixed routes answer,
so you can tell whether the route is meant (add the path to
`probes.exceptions` to say so) or serves something it should not.

### Single-page apps and catch-all routes

A single-page app, or a catch-all route, sends every path to one
handler, so no probe path is ever "yours" to the stage, and it denies
each one before the handler runs. Each request that route takes reads
the settings and matches its path against the catalogue (both built
once per container) before the handler runs. If your front end routes a
path that a pattern lists (a `/backups` page, an `/adminer` screen), add
it to `probes.exceptions`, or switch its group off; the panel's tester
tells you which pattern takes a path.

## Reaching the probes no route answers

![How a scanner probe reaches the firewall: unrouted 404s are caught by CatchProbes global middleware, catch-all routes such as fallback or /{any} with where('any', '.*') are stopped on RouteMatched before their handler runs, lookup routes are checked only when they answer 404 (re-running only the probes stage if the firewall already ran), and fixed app routes always win.](../images/probes.svg)

Most probes match no route, so the `shieldon` middleware, which runs on
routes, never sees them. The provider adds `CatchProbes` at the end of
the global middleware (`probes.catch_unrouted`, on by default), and
listens to the router's `RouteMatched` event:

- When the router picks the fallback or a catch-all route for a probe,
  the firewall answers before the route's handler runs, so the handler
  never sees it.
- Otherwise the middleware lets the request through and acts only on a
  404. Then it compiles the catalogue (once per container: per request
  under Octane too, like the pipeline) and, for a probe, runs the
  firewall on the request.

A request a fixed route of yours answers, the homepage included, costs a
status read and nothing else; the firewall runs once per request however
both are placed. A request whose Host header Symfony refuses (not a host
name, or not one of your trusted hosts) is still inspected and logged; no
route of yours counts as serving it.

The doctor warns when nothing lets the stage see those requests:
`CatchProbes` gone from the global middleware, or `catch_unrouted` off
without the `shieldon` middleware there. A page cached in front of the
app (a CDN, a static file the web server serves) never reaches PHP;
neither does a probe the web server answers itself, such as
`/.git/config` under a rule that denies dotfiles.

## Hits that do not ban

The rest works as for the [honeypot](honeypot.md#hits-that-do-not-ban):

- An internal address is denied but never banned.
- A manual ban stays as it is.
- A client that claims a trusted crawler's user agent without being
  verified is banned for 10 minutes at most.
- A browser's request made for another site (an `<img>` on someone's page
  pointing at `/.env`) is denied but not banned unless you switch
  `probes.ban_cross_site` on; see
  [Ban requests made for other sites](cross-site-bans.md) for what the
  switch catches and what it does not.

Keep the stage below the IP rule, the stored rules and the trusted
crawlers, as it is by default; allow your own security scanners before
you point them at the site.

## See also

- [Honeypot](honeypot.md).
- [Ban requests made for other sites](cross-site-bans.md).
- [Rule components](rule-components.md): the stage's card and its path
  tester.
