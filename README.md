<h1><img src="docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

A web application firewall for PHP, with first-class Laravel integration.

Shieldon looks at every request before your application does. It denies
addresses and crawlers you do not want, verifies search engines by DNS,
counts how fast and how strangely each client browses, and shows a CAPTCHA
to the ones that look like scripts. A visitor who solves it goes on
browsing; a script that keeps hammering can be banned for good. An admin
panel shows what was blocked and lets you change the rules and limits
without a deploy.

The decision logic is plain PHP (`Shieldon\Core`) with no framework
dependency, so it also runs in WordPress or any PHP application. Laravel
gets middleware, configuration, migrations, Artisan commands, events,
notifications, queued logging and the admin panel (`Shieldon\Laravel`).

![The Shieldon admin panel's dashboard: requests denied, challenged and queued in the last 7 days, blocked requests per day, the active rules, the setup and the edge firewalls' last sync.](docs/images/panel-dashboard.png)

- [Concepts](#concepts)
- [Requirements](#requirements)
- [Installation (Laravel)](#installation-laravel)
- [How it works](#how-it-works)
- [Configuration](#configuration)
- [Alerts](#alerts)
- [Edge firewalls](#edge-firewalls)
- [Blocking on the server with fail2ban](#blocking-on-the-server-with-fail2ban)
- [Admin panel](#admin-panel)
- [API](#api)
- [AI agents and MCP](#ai-agents-and-mcp)
- [Artisan commands and the facade](#artisan-commands-and-the-facade)
- [Extending](#extending)
- [Without Laravel](#without-laravel)
- [Known limitations](#known-limitations)
- [Upgrading from 2.x](#upgrading-from-2x)

## Concepts

![Shieldon's layers: the edge (Cloudflare, AWS, Google Cloud, Azure) around the system (future) around the application, where requests go through rules, filters, a CAPTCHA, a temporary ban and a permanent ban; permanent bans are pushed back out to the edge.](docs/images/layers.svg)

Shieldon defends in layers, from the inside out:

- **Application.** Shieldon runs in front of your code. Its rules decide
  from what a request looks like, its filters from how the client
  behaves; a suspicious client gets a CAPTCHA and a temporary ban, and
  one that keeps going can be banned for good.
- **System** (future). The server's own firewall, such as nftables.
- **Edge.** Cloudflare, AWS WAF, Google Cloud Armor or Azure WAF, in front
  of the server. Permanent bans are pushed there, so a banned client is
  dropped before it costs the server anything. Behind an edge, Shieldon
  reads the client's real address from the edge's header.

## Requirements

- PHP 8.2 or later.
- Laravel 12 or 13 for the Laravel integration (Laravel 13 needs PHP 8.3).
- A database for the stored rules, logs and settings: MySQL, MariaDB,
  PostgreSQL or SQLite.
- A cache store every worker shares (Redis, Memcached, database; file on a
  single server) for the counters. The `array` store forgets everything
  after each request, so nothing would ever trip.
- The GD extension for the default image CAPTCHA and the slider puzzle;
  the proof-of-work CAPTCHA needs nothing; Google reCAPTCHA and
  Cloudflare Turnstile need their keys.

## Installation (Laravel)

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` publishes `config/shieldon.php` and the admin panel's
built files. The migrations are not published: `php artisan migrate` runs
them from the package, so after upgrading Shieldon, `php artisan migrate`
is all it takes to bring its new tables and columns. To change a
migration, publish them (`php artisan vendor:publish
--tag=shieldon-migrations`) before the first `migrate`: each one published
runs instead of the package's. `shieldon.database.migrations` set to
`false` leaves them out of `migrate` altogether.

> **Run the migration before you enable the middleware.** The default
> stages read Shieldon's rules table on every request, and every request
> needs its settings. Until the tables exist, and whenever the database is
> down, requests through the middleware fail with an error instead of going
> through unchecked: the firewall fails closed. `php artisan shieldon:doctor`
> checks the tables, the settings, the stages, the counter store, the
> CAPTCHA driver and the panel; the panel's [System page](#system-page)
> runs the same checks.

Then protect your routes with the `shieldon` middleware. For the whole
site, append it to the `web` group in `bootstrap/app.php`, after the
session middleware (the session filters need it):

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

or on some routes only:

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

Finally:

- run a queue worker: blocked requests are logged and notifications sent
  by queued jobs, never while the visitor waits;
- schedule the clean-up in `routes/console.php`:
  `Schedule::command('shieldon:prune')->daily()->onOneServer();`
  (`onOneServer()` matters once there are several servers; see
  [Running on several servers](#running-on-several-servers));
- create the first panel account, an Owner, with
  `php artisan shieldon:admin create` (`shieldon:install` offers to), then
  sign in at `/shieldon/login` (see [Admin panel](#admin-panel)).

## How it works

Each request becomes a `Visitor` (IP, user agent, headers, session, method,
path). The `Firewall` runs it through the inspection pipeline: the stages
switched on, in order (`shieldon.stages`, or the order saved on the panel's
[Rule components](#rule-components) page). The first stage that returns a
verdict decides; a visitor that passes every stage is allowed.

| Verdict | What the visitor gets |
|---|---|
| allow | Your application. An allowed IP or a verified search engine skips the stages after its rule. |
| deny | A 403 rejection page. |
| challenge | A 403 page with a CAPTCHA. Solving it lifts the visitor's temporary ban, starts their counts over and sends them back to the page they asked for. |
| queue | A 503 page saying the site is busy (the online limit). |

Clients that expect JSON get `{"message", "action"}` instead, with
`retry_after` and a `Retry-After` header when the block ends. Internal
reason codes are never shown unless you turn `pages.show_reason` on.

**Rules** decide from what the request looks like: `IpRule` (IPv4/IPv6
addresses and CIDR ranges), `RuleListRule` (the allows and bans stored in
the database), `TrustedBotRule` (Google, Bing and others, verified by
reverse and forward DNS; impostors are denied), `HoneypotRule` (bans a
client that requests a decoy URL; see [Honeypot](#honeypot-decoy-urls)),
`ProbeRule` (denies the paths vulnerability scanners try, such as `/.env`
or `/wp-login.php`, and bans a client that keeps trying; see
[Scanner probes](#scanner-probes)), `UserAgentRule`, `HeaderRule` and
`RdnsRule`.

**Filters** count what each client does: `FrequencyFilter` (per second,
minute, hour and day), `CookieFilter` (a cookie set by JavaScript; see
[The JavaScript cookie](#the-javascript-cookie)), `RefererFilter`,
`MultiSessionFilter` (sessions per client) and `SessionLimitFilter`
(visitors online at once). A client is an IPv4 address or an IPv6 `/64`.

### Rule components

The panel's **Rule components** page (`components:view`) lists every stage
of the pipeline as a card, in the order it runs: what it decides and what
it costs on a request (checked in memory, one database lookup, counter
writes or DNS lookups), its options (the settings that were on the
Settings page, saved from the card with `settings:update`), a switch and
up and down buttons. A screen reader hears each move ("Request frequency moved to
position 3 of 12"). Four permissions cover the page: `components:view`
sees it, `components:create` builds a component, `components:update`
changes one, saves the order and switches, and puts the pipeline back to
the configuration, and `components:delete` deletes a component. Every
change applies from the next request and is recorded in the audit log.

**Where the order comes from.** `shieldon.stages` stays the default, and
the page stores only what you change over it, in three settings that only
this page changes (the Settings endpoint refuses them):

- `pipeline.order`: the order, stored only once it differs from the
  default.
- `pipeline.enabled` and `pipeline.disabled`: the stages switched on, or
  off, against their default. A stage you never switched keeps following
  the configuration.

They are merged with the configuration on every request:

- With nothing saved, the configured stages run in their order. Shieldon's
  own stages that `shieldon.stages` leaves out are listed too, switched
  off, after the built-in stage before them in the default order; the
  components built in the panel come before the first filter, switched
  off.
- A saved order is kept. A stage added since (a class added to
  `shieldon.stages`, a new component) is placed after the stage before it
  in the default order; a stage that is gone is left out and named by
  `shieldon:doctor` and the page until the order is saved again.
- A stage in `pipeline.disabled` is off, one in `pipeline.enabled` is on,
  and any other is on when `shieldon.stages` lists it. So adding a class
  to `shieldon.stages`, or taking one out, still works after the page
  has saved an order, unless that stage was switched there.

The page marks each switch set there ("Set here"). **Back to the
configuration** (`components:update`, audited; the API is
`DELETE /shieldon/api/components/pipeline`) forgets all three settings.
Its confirmation says how many components built there it switches off
(a component is off unless switched on there), and it is judged like an
order: a reset that leaves the stored rules off while bans are on asks
for the password again. `php artisan shieldon:pipeline --reset` does the
same from the server: it lists the stages it switches off and what the
order check then finds, and asks; without a terminal (a deploy script)
it needs `--force`. `shieldon:pipeline` alone prints the order in force
and which stages the page switched; so do `shieldon:doctor` and the
System page.

A stage that is off is never built, so its constructor costs nothing and
its broken options cannot break a request.

**The order check.** Every order is judged on the server before it is
saved (and every change to a component that is switched on), and the page
shows what it finds while you edit. An order with an error is refused
(422, with the findings). Only stages that say what they are
(`DescribedStage`, below) are judged. Some rules apply to any stage, from
what it says it does:

| Finding | Kind | Why |
|---|---|---|
| A stage that can allow runs below a filter | error for Shieldon's own stages, warning for a component or an app stage | The visitor it lets through is counted, and may be challenged, first. A component may mean it (count everyone, then let an API past the cookie check). |
| A stage that denies or challenges runs below a filter | warning | The request is counted first, and the filter may challenge or ban it instead. |
| A DNS lookup runs before a cheaper stage that denies | warning | The request the cheap stage would deny costs a lookup. |
| Every stage is off | warning | Every request is let through. |

Others guard what an administrator expects of Shieldon's own stages, by
their id:

| Finding | Kind | Why |
|---|---|---|
| The stored rules (`rule_list`) run below a stage that blocks, other than the IP rule | error | An address allowed on the Rules page can still be blocked. |
| A stage that can allow, other than the IP rule, runs above the stored rules | error for the trusted crawlers, warning for a component or an app stage | Who it lets in skips the manual and temporary bans. |
| The IP rule (`ip`) runs below a stage that blocks, other than the stored rules | error | Its allow list no longer wins. |
| The stored rules run above the IP rule | warning | A ban wins over the IP allow list. |
| A component or an app stage that can allow runs above the IP rule | warning | Who it lets in skips the IP deny list. |
| A stage that blocks (not a filter), other than the IP rule and the stored rules, runs above the trusted crawlers | warning | A real search engine it matches is blocked before it is verified. |
| The online limit runs without the frequency filter above it | warning | A bot dropping its cookie takes a seat on every request. |
| The stored rules are off while temporary bans are on | warning | Bans are stored and nothing acts on them. |

A change that brings in a finding that loosens the firewall asks for
the password again like the other sensitive changes (423 until it is
given): every stage off, the stored rules off while temporary bans are
on, or a component or an app stage that can allow placed above the
stored rules or the IP rule (whoever it lets in, by a header or a user
agent anyone can send, skips the bans or the IP deny list). That holds
for saving an order, for changing a component that is switched on (a
deny turned into an allow) and for the reset. It is the usual
confirmation window: within 15 minutes of giving the password there is
no prompt, and the findings card still names what the change loosens.

Changes to the order and to the components are made one at a time
under a cache lock (`settings.cache_store`), and each is judged against
the state inside the lock, so two people saving at once cannot together
store what neither check would allow; one that waits too long gets a
409 and tries again. The lock is only as good as the store: one without
locks, or the `null` or `array` driver, locks nothing between two
requests, and `file` or `apc` lock on one server only
(`shieldon:doctor` says so once components are in use). The page also
sends back the version of the pipeline it loaded (`version` in
`GET /shieldon/api/components`, a hash of the three settings and the
stored components) with a save, a reset or a change to a component: when
someone else changed the pipeline since, the server answers 409, the
page loads it again, keeps your edit fitted to it, and you save again. A
script calling the panel API may leave `version` out and take the last
word.

`Shieldon::updateSettings()` and `shieldon:migrate-config` write settings
directly, with no order check and no lock. `updateSettings()` takes the
`pipeline.*` keys too, so an order written that way is not judged;
`migrate-config` never writes them (it says which classes to add to
`shieldon.stages`). Keep the order to the page and `shieldon:pipeline`.

**Components built in the panel.** With `components:create`, build a
component without code: a name, what it is for, one to 20 conditions, and
whether a request must meet all of them or any, then allow, deny or
challenge it. A condition reads the path, the method, a header (is sent,
is, contains), the user agent (contains, is) or the address (in an IPv4
or IPv6 range), and can be negated:

- A request's path is read two ways, both decoded once: as Laravel's
  router matches it (the trailing `/` trimmed, then decoded, so a
  leading `//`, `.`, `..` and an encoded `/` stay), and resolved, with
  them collapsed. So `/%61dmin` and `/admin/` are `/admin` either way,
  while `/x/../admin`, `//admin` and `/admin%2F` are other routes to the
  router (a catch-all route answers them) and `/admin` resolved. Other
  routers may read a path differently; since an allow needs both
  readings, that errs on the safe side. "Starts with" never counts an
  empty segment as below the path, so `/webhooks//x` is not under
  `/webhooks`. A component that denies or challenges matches when
  its conditions hold on either reading, so `/x/../admin` is still
  blocked by a deny on `/admin`; one that allows matches only when they
  hold on both, so `/x/../webhooks` or `/webhooks/../admin` cannot borrow
  an allow written for `/webhooks`. A negated path condition follows the
  same rule: a deny on "POST and not `/api`" blocks `POST /login/../api`.
  A condition's path is written resolved (the form refuses `%`-escapes,
  `//`, `.`, `..` and a trailing `/`).
- "Is" compares the whole path; "starts with" stops at a segment, so
  `/webhooks` matches `/webhooks` and `/webhooks/github` but not
  `/webhooksevil`; a pattern's `*` stands for any run of characters,
  `/` included.
- A method of `GET` also matches `HEAD`, which Laravel routes the same.

There are no regular expressions, so a condition cannot be made slow; a
pattern holds at most 8 `*` and is matched in O(n·m) time at worst (path
times pattern length, both capped). A request a component blocks is
logged with the reason `custom_rule` and the component's name. A new
component starts switched off: try a request first, then switch it on and
save the order. Components are kept in the `shieldon_components` table
(at most 100) and cached with the settings (`settings.cache_store`,
`settings.cache_ttl`); each server builds a component once per version of
the table, and only the components switched on are read, so a site that
runs none pays nothing for them.

A row that no longer fits (edited by hand in the database) is listed on
the page with what is wrong and can be deleted there. While it is
switched off nothing reads it; while it is switched on every request
through the middleware fails with a 500, since the firewall fails closed
rather than skip a rule, until it is deleted on the page;
`shieldon:doctor` fails on it until then.

**Try a request.** The page runs a sample request (address, method, path,
user agent, headers) through the saved order or the one being edited, and
says which stage would decide it and why. Only the stages checked in
memory run: the stored rules, the trusted crawlers, the reverse DNS rule
and the filters are skipped, so a try counts, stores and looks up nothing.

**Bans.** A visitor a filter challenges is banned for
`bans.temporary_seconds` (an hour) and sees the CAPTCHA on every request
until they solve it or the ban ends. With escalation on (off by default), a
banned visitor that keeps sending requests in quick succession is banned
for good.

### Honeypot (decoy URLs)

Scanners pull API endpoints out of a site's scripts and try them. The
honeypot gives them some to find: decoy URLs that look like payment,
order and account endpoints, hidden in your built JavaScript, that no
person ever requests. A request to one, with any method, is denied and
the address banned for `honeypot.ban_seconds` (a day; 0 or null for good,
which also pushes it to the [edge firewalls](#edge-firewalls); a ban that
expires stays in the app). It is logged with the reason `honeypot`, and
alerted as `honeypot_ban`.

Some hits are denied without a ban, so nobody can turn the honeypot on
your own visitors:

- A browser's request that is not the site's own script fetching: only
  `Sec-Fetch-Site` `same-origin` (or `none`), `Sec-Fetch-Dest` `empty`,
  `Sec-Fetch-Mode` `cors` (or `same-origin`) and no `Sec-Purpose` are
  banned. An `<img>` on another site pointing at a trap, a link to one,
  and an `<a ping>` or `<link rel=prefetch>` in HTML your users post ban
  nobody. A request without any of these headers (scanners, scripts,
  command-line clients) is banned.

  The headers are the client's word: a scanner that sends
  `Sec-Fetch-Site: cross-site` with every request escapes the ban. Each
  of its requests to a trap is still denied and logged, but its address
  is not banned for the rest of the site. To ban it anyway, switch on
  `honeypot.ban_cross_site` (the panel's *Ban requests made for other
  sites*, off by default): a request that says `Sec-Fetch-Site:
  cross-site` or `same-site` then bans whatever its other headers say.
  The price is the attack the default prevents: any page your visitors
  open can then put a trap in an `<img>` and get them banned. A trap is
  hidden in your scripts, so a page must read your bundle to find one;
  see [Ban requests made for other sites](#ban-requests-made-for-other-sites).
- An internal address (loopback, private, CGNAT). Behind a proxy that
  `TrustProxies` does not trust, every client looks like the proxy;
  banning it would ban everyone. Trust your proxies first;
  `shieldon:doctor` warns when every address is trusted, since a forged
  `X-Forwarded-For` can then get any address banned on a server
  reachable without the proxy.

1. Make the trap file and commit it with the app:

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   This writes `shieldon-honeypot.json` (`shieldon.honeypot.file`) with
   paths such as `/api/v2/payments/paypal/capture/8f3a1c` or
   `/billing/invoices/2210984/pdf`. A path a route of your app, the panel
   or the challenge form answers is never made.

2. Add the Vite plugin, which reads the file when you build:

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   It adds code naming the traps (endpoint maps, route tables, request
   helpers) to the start, middle and end of the first, middle and last
   JavaScript chunk, after minification. The code is never called: it
   runs nothing and requests nothing. Source maps stay correct; CSS and
   other files are not touched, nor is a server (SSR) bundle. List it
   before plugins that hash or list the built files (subresource
   integrity, a PWA's precache manifest), so they see the final code.
   Options: `file` (from the Vite config's
   directory), `base` (the path of an app served from a subdirectory,
   such as `'/shop'`, put before each trap), `positions` (`['start',
   'middle', 'end']`), `chunks` (a filter), `missing` (`'warn'`, `'error'`
   or `'ignore'` when there is no trap file) and `enabled`. It does
   nothing under `vite dev`, and needs no package.

   Without Vite, `php artisan shieldon:honeypot list --json` prints the
   paths as a JSON list for your build to put in a script, the way you
   choose: as strings any scanner reading the script would take for
   endpoints. The file is plain JSON, so you can also edit the paths by
   hand (`shieldon:doctor` says if it no longer reads).

3. Deploy, with the trap file. The provider routes each trap through
   the firewall, so a trap is caught even where the `shieldon`
   middleware runs only on the `web` group. Run `php artisan route:cache`
   in production: without it, every request reads the trap file and
   registers its routes (the doctor warns). Cache the routes again after
   a new trap file; under Octane, restart the workers. On several
   servers, the file ships with each deploy, like the code.

   The trap routes have no name, so Ziggy's `@routes` and Wayfinder's
   named routes never list them in a page; they are marked with the route
   default `_shieldon_trap` instead. If a tool of yours lists every
   route's path, leave out the routes with that default. Wayfinder also
   writes an action file per controller, `HoneypotController`'s with the
   trap paths under a telling name: never import it (nor a barrel of the
   `Shieldon` namespace), or delete `resources/js/actions/Shieldon` after
   `php artisan wayfinder:generate`.

`shieldon:honeypot list` shows the traps; `shieldon:honeypot check` fails
if a route of the app answers one since; `shieldon:doctor` says how many
traps there are, or that the honeypot is not set up. To rotate the
traps, run `generate --force`, rebuild the front end and deploy both
together. A new or edited trap file is read by the next request.

Laravel matches routes in their letter case, so `/API/V2/...` for a trap
`/api/v2/...` reaches the firewall only where the `shieldon` middleware
runs on every request; elsewhere it is a 404, as for any unknown path.
The routes are registered even while the stage is off, and answer 404.

`HoneypotRule` is in `shieldon.stages` and on by default; without a trap
file it does nothing. Keep it below the IP rule, the stored rules and the
trusted crawlers, as it is by default (the order check warns otherwise):
an allowed address and a verified search engine, which renders scripts
and may follow a URL it finds, skip it. A client that claims a crawler's
user agent the trusted crawlers stage could not verify (its lookup
budget spent, or DNS failing) is banned for 10 minutes at most; with
that stage off, below the honeypot or with `deny_impostors` false,
nothing checks the claim, and it is banned like anyone. A visitor already under a temporary ban gets
the challenge page on a trap, as on any page: the ban comes after the
temporary ban. Allow your own monitors and security scanners before you
point them at the site.

### Scanner probes

Vulnerability scanners try the same paths on every site: `/.env`,
`/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`,
`/vendor/phpunit/.../eval-stdin.php`, a web shell's name. `ProbeRule`
denies a request for one, with any method, logged with the reason
`scan_probe`, and bans the client once it has made
`probes.ban_after` such requests within `probes.ban_window` seconds (3
within 10 minutes by default) for `probes.ban_seconds` (a day; 0 or null
for good, which also pushes it to the [edge firewalls](#edge-firewalls)).
Each probe is denied either way: the count only spares a person who
followed one stale link, where a scanner tries dozens. The count is
kept in the counter store, so it is shared by your servers when the
store is (an `array` store forgets it after each request, so nothing is
banned while `ban_after` is above 1; the doctor warns of it). It adds up
the current window and the one before, so a scanner pacing its probes
to the window's edge is still counted, and counts an IPv6 client by its
network (`ipv6_prefix`, /64 by default), as the frequency filter does;
each address the count catches is banned. Requests arriving together
store one ban. The ban is alerted as `probe_ban`, which is off in
`notifications.events` by default, as probes are the background noise of
any public site.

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

In config/shieldon.php, `probes.catalogue` is `DefaultCatalogue::GROUPS`
(replace it to keep a list of your own), `probes.extra` adds groups, or
patterns to a group of the same name. `DefaultCatalogue::OFF` names the
groups off unless you switch them on (`php_files`), and two settings hold
only your changes from that: `probes.disabled_groups` switches groups off,
`probes.enabled_groups` switches groups of `OFF` on. A group a later
release adds is on, unless the release ships it in `OFF` because it may
take paths an ordinary app serves; either way, the choices you saved
stay as they were. On the panel's Rule
components page, the stage's card switches the groups off and on, takes your own
patterns (`probes.patterns`) and exceptions (`probes.exceptions`), sets
the ban, lists each group's patterns and tests a path against the
options saved, with the route that answers it if any (and whether that
route only looks the path up, see below); it says when the
stage is switched off, which denies nothing. The panel's
settings override the configuration, as everywhere.

A pattern is written the way the catalogue's are, with no regular
expression: `/path` is that path from the root; a trailing `/` takes the
path and everything below it; a first segment `**` matches at any depth
(the catalogue's `.env` pattern takes `/.env`, `/api/.env` and
`/laravel/core/.env` alike); `*` stands for any characters within one
segment. Letter case is ignored. A pattern needs at least 3 characters
besides `*` and `/`, and at most 8 stars, so none can take every path.
Paths are compared decoded and resolved, a `\` read as `/`, each segment
cut at a NUL byte and without trailing dots and spaces, so `/%2eenv`,
`//.env`, `/x/../.env`, `/.ENV` and `/.env.` are all `/.env`.

**A route of your app always wins.** A path a route answers is never a
probe, whatever the patterns say: an app that serves `/info.php` keeps
it. Routes that answer anything do not count: the fallback route, a
catch-all (parameters only, one of which takes `/`, such as `/{any}`
with `->where('any', '.*')` or `->where('page', '.+\.html')`) and the
honeypot's traps. A route that looks the path up counts while it serves
the path, and stops counting when it answers 404: one of parameters only
(`/{user}/{repo}`, `/{slug}`), or a prefix with a parameter that takes
`/` (`storage/{path}`, which serves the local disk, `/docs/{path}`). So
`/{slug}` keeps `/backup` if it has such a page and denies it if not, and
`/storage/exports/data.sql` downloads while the file is there. This holds
with the `shieldon` middleware on that route, or global, too: the
firewall let the request through, the route answered 404, and the probes
stage alone looks again (no other stage counts the request twice),
unless a stage allowed the request outright (the allow list, a trusted
crawler). Whether a parameter takes `/` is found by matching its
pattern against sample paths, so an odd pattern may be missed; give
such a route a fixed segment, or list its paths as exceptions. The lookup uses
the scheme and host the app sees (domain routes, `https` routes, a
trusted proxy's forwarded host) and never binds a route, so the request
in flight keeps its models. `shieldon:doctor` lists the catalogue's
paths your fixed routes answer, so you can tell whether the route is
meant (add the path to `probes.exceptions` to say so) or serves
something it should not. A path a route answers for other methods only
(a 405) is not caught either.

**A single-page app, or a catch-all route**, sends every path to one
handler, so no probe path is ever "yours" to the stage, and it denies
each one before the handler runs. Each request that route takes reads
the settings and matches its path against the catalogue (both built
once per container) before the handler runs. If your front end routes a path that
a pattern lists (a `/backups` page, an `/adminer` screen), add it to
`probes.exceptions`, or switch its group off; the panel's tester tells
you which pattern takes a path.

**Reaching the probes no route answers.** Most probes match no route, so
the `shieldon` middleware, which runs on routes, never sees them. The
provider adds `CatchProbes` at the end of the global middleware
(`probes.catch_unrouted`, on by default), and listens to the router's
`RouteMatched` event. When the router picks the fallback or a catch-all
route for a probe, the firewall answers before the route's handler
runs, so the handler never sees it. Otherwise the middleware lets the
request through and acts only on a 404. Then it compiles the catalogue
(once per container: per request under Octane too, like the pipeline)
and, for a probe, runs the firewall on the request. A request a fixed
route of yours answers, the homepage included, costs a status read and
nothing else; the firewall runs once per request however both are
placed. A request whose Host header Symfony refuses (not a host name,
or not one of your trusted hosts) is still inspected and logged; no
route of yours counts as serving it. The doctor warns when nothing lets the stage
see those requests: `CatchProbes` gone from the global middleware, or
`catch_unrouted` off without the `shieldon` middleware there. A page
cached in front of the app (a CDN, a static file the web server serves)
never reaches PHP; neither does a probe the web server answers itself,
such as `/.git/config` under a rule that denies dotfiles.

The rest works as for the honeypot: an internal address is denied but
never banned, a manual ban stays as it is, a client that claims a
trusted crawler's user agent without being verified is banned for 10
minutes at most, and a browser's request made for another site (an
`<img>` on someone's page pointing at `/.env`) is denied but not banned
unless you switch `probes.ban_cross_site` on (see below for what the
switch catches and what it does not). Keep the stage below the IP
rule, the stored rules and the trusted crawlers, as it is by default;
allow your own security scanners before you point them at the site.

### Ban requests made for other sites

The honeypot and the scanner probes ban a client for requesting a URL no
visitor of your site asks for. Both URLs are public, so anyone can put
one in a page: an `<img src="https://your-site/.env">` on a forum makes
each reader's browser request it, from the reader's address. Banning
those requests would let any page ban your visitors.

Browsers say where a request comes from in `Sec-Fetch-Site`: `same-origin`
for your own pages, `none` for an address typed or a bookmark,
`same-site` for another origin of the same site (a sibling subdomain),
`cross-site` for any other site. By default, a request made for another
site or origin (`cross-site` or `same-site`) is denied and logged, but
bans no one. Each stage has a switch to ban those too:
`honeypot.ban_cross_site` and `probes.ban_cross_site` (*Ban requests made
for other sites* on the stage's card), both off by default.

- **Off** (the default): nobody can get your visitors banned by
  embedding the URL. The header is the client's word, though, so a
  scanner that sends `Sec-Fetch-Site: cross-site` with every request is
  denied each time and never banned.
- **On**: those scanners are banned, and so is any visitor whose browser
  a page made request the URL (an image, a link ping, a prefetch, a link
  followed), on any site.

The switch catches only a naive scanner that forges `cross-site`. One
that sends what a typed address sends (`Sec-Fetch-Site: none` with
`Sec-Fetch-Dest: document`) is denied and logged each time but never
banned, whichever way the switch is set: a person pasting the URL sends
the same headers.

The switches are separate because the stakes are. A probe path is known
to everyone, so any page can embed one. A honeypot trap is hidden in
your scripts, and a page must read your bundle to find one first; turning
the honeypot's switch on costs less. A browser too old to send
`Sec-Fetch-*` (Safari before 2023) is banned either way, like a scanner.

### The JavaScript cookie

`CookieFilter` challenges clients that run no JavaScript. It is off by
default. To turn it on:

1. Uncomment `Filters\CookieFilter::class` in `stages` in
   `config/shieldon.php`.
2. Put the component in the `<head>` of the layout every protected page
   uses, before `@vite` and your own scripts:

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   It prints one inline script, which sets the cookie for 30 days:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

The browser then sends the cookie with every request to the same host,
including `fetch` and XHR calls from the page, so they pass. A request
without it is counted per client: `filters.cookie.limit` of them (5) within
`filters.cookie.window` seconds (an hour) pass, since a first visit has no
cookie yet; the next one is challenged, and the client is banned like any
other challenged visitor.

**AJAX and APIs.** What matters is whether the client ran the script, not
whether the request is AJAX:

| Request | Has the cookie? |
|---|---|
| `fetch` / XHR / Inertia / Livewire from a page that printed the script | Yes, on the same host. |
| A single-page app whose HTML is not rendered by Laravel, on the same host | Only if the app sets the cookie itself (below). |
| A front-end on another host (`app.example.com` calling `api.example.com`) | No: the cookie is set for the page's host only. |
| curl, mobile apps, webhooks, other servers, API clients | No. |

Clients without the cookie are challenged after `limit` requests; one
that asks for JSON gets a 403 `{"message", "action": "challenge"}`, which
an API client cannot solve. So keep routes for such clients out of the
`shieldon` middleware: appending it to the `web` group already leaves
`routes/api.php` out. The stages apply to every route the middleware runs
on, so the filter cannot be turned off for some routes only.

A front-end not rendered by Blade sets the same cookie before its first
request, with the name and value of `filters.cookie.name` and `.value`:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

The cookie carries no secret and cannot be `HttpOnly`, since JavaScript
writes it. A bot that sets it by hand passes: the filter only weeds out
clients that run no script at all, and the frequency filter still counts
everyone. Without Laravel, print `$cookieFilter->script($nonce)` instead of
the component.

### CAPTCHA drivers

`shieldon.captcha.driver` picks what a challenged visitor solves; the
panel's Settings page can switch it at run time. After switching (to
`slider` especially, whose keys, cache directory and views it checks),
run `php artisan shieldon:doctor` once.

| Driver | What the visitor does | Third party |
|---|---|---|
| `image` (default) | Types the characters of an image drawn with GD. | None. |
| `pow` | Nothing: the browser works for a moment and submits the form itself. | None. |
| `slider` | Drags a puzzle piece into the gap of a picture drawn with GD (or uses the arrow keys). | None. |
| `recaptcha`, `recaptcha_v3` | Ticks Google's checkbox, or nothing (v3 scores in the background). | Google. |
| `turnstile` | Usually nothing; Cloudflare decides. | Cloudflare. |

The three self-hosted drivers keep no session: the form carries a token
bound to the visitor's IP, good for one try and spent in the counter
store. It is signed with `SHIELDON_CAPTCHA_SECRET` when set, otherwise
with a key derived from `APP_KEY`.

**Proof of work** (`pow`) is in the spirit of
[ALTCHA](https://altcha.org/): the page publishes the SHA-256 of a random
salt and a secret number, and a script in the browser tries numbers
until it finds it, then submits the form; the server checks the answer
with one hash. The script is inlined in the page, on HTTP pages too;
there is no external file, cookie or tracking.

- What it proves is that the client runs JavaScript; burning CPU is not
  the point. A scripted solver (the same search in native code) pays a
  few milliseconds per token, and solving lifts the challenge and starts
  the filters' counts over, so such a client is held back only by the
  challenge route's throttle (`captcha.route.middleware`, 10 a minute);
  escalation does not catch it either. To stop scrapers, tighten that
  throttle or use `image`, `turnstile` or `recaptcha`.
- `max_number` sets the difficulty, the most numbers the browser tries.
  Worst case at the default, 250,000: about 0.3 seconds in desktop Chrome
  (measured), 1 to 1.5 seconds on a mid-range phone and about 3 on an old
  low-end one (estimated); the average is half of that. Doubling
  `max_number` doubles every time.
- With a Content-Security-Policy, the page must pass its nonce
  (`Vite::useCspNonce()`; `FormOptions` without Laravel) or the script is
  blocked. The image CAPTCHA needs no script. Until the script runs, the
  status line says what to do when it does not: turn JavaScript on, or
  contact the site if its settings block the check.
- After a failed try it waits for the visitor to press the button instead
  of sending the form itself. In a background tab it keeps working, in
  longer slices.

**Slider puzzle** (`slider`), after the interaction of
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha): GD cuts
a jigsaw-shaped gap out of a picture, and the visitor drags the piece
into it with a mouse, a finger or a pen, or moves it with the arrow keys
(Shift for ten pixels, Home and End) and presses Enter or the button.
Letting go locks the handle, says the answer is being sent and sends the
form a moment later; nothing looks like a pass before the server has
checked it. After a failed try it waits for the button, and the piece
can still be moved.

Its upside over `image` is usability on touch screens, nothing more. Be
clear about what it does not stop:

- **Blind guessing.** A script that never looks at the picture, posting
  any x within reach, passes (2 × tolerance + 1) / positions of its
  tries: about 5% at the defaults (measured: 5.4% of 4,000 tries). The
  driver refuses settings above 6%. Each pass lifts the challenge and
  starts the counts over.
- **Finding the gap.** It is plainly visible in the picture. The gap's
  shading changes with every render, which defeats a fixed-multiple
  comparison; normalized template matching (one OpenCV call), edge
  detection or a vision model still find it. A fainter decoy of another
  shape may be cut to its right (never to its left, where a visitor
  dragging from the start would meet it first): it makes people look at
  the shape and adds nothing against machines, since the darkest gap or
  the leftmost one is still the real one.
- **Faked drags.** The drag checks (at least 300 ms; a pointer trail
  that is not a ruler-straight line at an even speed) are made by the
  visitor's browser, and a keyboard answer has no trail at all, so a bot
  can send whatever passes. They raise the cost of a script, nothing
  more.

What holds a script back is the challenge route's throttle
(`captcha.route.middleware`, 10 a minute) and the **miss limit**: after
`max_misses` wrong answers (3) a client, counted as the filters count
it (an IPv4 address, or an IPv6 network of `ipv6_prefix` bits), waits up
to `miss_window` seconds (600) and its form says how many minutes. Each
answer takes its try as it arrives, before it is checked, so answers
posted at once count too. A blind script then passes about one window in
six (measured: 15.8% of 3,000 ten-minute windows). Only answers with an
authentic token count, so nobody can lock out another address. For
scrapers, use `turnstile` or `recaptcha`.

The miss limit's cost: **everyone behind one address is one client.**
Visitors on a carrier's NAT (CGNAT), in an office or on a school's /64
share it; when one of them misses three times, every visitor challenged
there waits up to ten minutes. The knobs: raise `max_misses`, shorten
`miss_window`, set `max_misses` to `0` to turn the limit off (a blind
script then passes about 5.4% of its tries, held back only by the
route's throttle), or choose another driver for a site with many
visitors behind shared addresses.

- Only x is secret, and it never leaves the server: the token carries an
  HMAC of it, and the server checks the posted x and the pixels within
  `tolerance` (4) of it, at most 9 HMACs. One answer per token, right or
  wrong.
- Cost: each `form()` draws two images, inlined as `data:` URIs. Measured
  on our test container (PHP 8.4, no coverage extension): about 3.6 ms
  of CPU against 1.0 ms for `image`, and a page of about 30 KB (a
  256-colour PNG picture of about 9 KB, the piece about 2.5 KB, base64
  encoded). `backgrounds` takes pictures of your own (at most 12
  megapixels; about twice the puzzle's size is plenty), cropped to fit
  and sent as JPEG when GD has it. The first use of a large one decodes
  it (a 12 MP PNG: 95 to 145 ms and 83 MB); a copy scaled to twice the
  puzzle is kept in the process and in `cache_path`
  (`storage/framework/cache/shieldon`; `null` keeps it in the process
  only), after which a page takes about 6 ms in the same process and
  17 ms (5 MB) in a new one. Only pages served write copies: the
  directory is made by the first one, with the default mode less the
  umask as Laravel's file cache makes its own, and each copy is
  readable by its owner alone. Artisan commands never write there, so a
  command run as root or a deploy user leaves nothing the web server's
  user cannot use; Octane workers keep their copy in the process. The
  web server's user must be able to write the directory. A copy is
  taken only if the reading process's user owns it and it has the
  scaled size; a new version of the picture, or a new puzzle size,
  replaces the file's old copy. Copies of pictures you no longer use
  stay: empty `cache_path` after changing `backgrounds`.
  The doctor says which user it checked the directory as. The panel's
  System page (`GET /system`) runs as the web server's user and warns
  when that user cannot write the directory or does not own it.
  `php artisan shieldon:doctor`, run as a deploy user or root, only
  notes the directory's owner and mode, since a directory the web
  server made is not its own; check there, or run it as the web
  server's user (`sudo -u www-data php artisan shieldon:doctor`). Both
  warn when the directory is missing and cannot be made, and when a
  published layout or challenge view leaves out the slider's styles.
- The picture scales down with the page; the script turns screen pixels
  into the picture's. Its styles are in Shieldon's challenge layout,
  which takes them from any driver that implements `HasStyles`; a page
  of your own needs `$captcha->styles()` in its `<style>`. As with `pow`,
  a CSP needs the nonce, and the status line says what to do when the
  script is blocked.
- Accessibility: the handle is a `role="slider"` with its value, its
  keyboard instructions are read out when it gets focus, and each
  keyboard move turns the form's button on. A visitor who cannot see the
  picture cannot solve it: keep the challenge page's contact link, or
  offer another driver.

## Configuration

Everything is in `config/shieldon.php`, documented section by section:

| Section | What it holds |
|---|---|
| `enabled` | Turn the firewall off without removing the middleware (`SHIELDON_ENABLED`). |
| `stages` | The rules and filters to run, in order. Add your own classes. |
| `rules`, `filters`, `ipv6_prefix` | Lists and limits of each stage. |
| `bans` | Temporary ban length and escalation. |
| `honeypot`, `probes` | The honeypot's trap file and ban; the scanner probes' catalogue, groups, patterns, exceptions and ban (see [Scanner probes](#scanner-probes)). |
| `captcha` | The CAPTCHA driver (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`; see [CAPTCHA drivers](#captcha-drivers)), its keys and the challenge route. |
| `pages` | A contact link for people blocked by mistake; whether pages show the reason. |
| `panel` | The admin panel's path, domain and middleware. |
| `settings` | How the run-time settings are cached. |
| `logs`, `notifications` | Log retention, queues, and where alerts go (mail, Slack, Discord, Telegram, any notification channel) and how often (see [Alerts](#alerts)). |
| `database`, `counters`, `dns` | The connection and table names, and the cache stores for counters and DNS answers. |

Many options can also be changed at run time, from the admin panel or with
`Shieldon::updateSettings()`: the lists, limits, bans, the CAPTCHA driver,
the page options, log retention and notification events
(`Shieldon\Core\Settings\SettingsSchema` lists the keys). A stored value
replaces the one in the file until it is reset. The stage list,
connections, credentials and routes are only read from the file.

The pages are Blade views with translations in English, Traditional
Chinese, Simplified Chinese and Japanese. Publish them to change them:

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

A published `layout.blade.php` must keep `@stack('styles')` inside its
`<style>`: the challenge page pushes a driver's styles there (the slider
puzzle's, or those of a driver of your own that implements `HasStyles`).
A layout published before the slider driver existed lacks it, and the
puzzle shows unstyled; publish it again, or add the line.
`php artisan shieldon:doctor` warns when the slider is the driver and a
published layout lacks the stack, or a published challenge view the
`@push('styles')` block.

## Alerts

Shieldon tells you when it bans an address: by mail, on Slack, on Discord
or on Telegram, with no extra package. Set the routes you want in `.env`
and leave the others out:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

Then send a test alert to every route:

```bash
php artisan shieldon:alert-test
```

It sends right away, without the queue, and says for each route whether
the alert went out or why not: what the service answered ("Telegram
answered with HTTP 400: Bad Request: chat not found") or which setting is
malformed. `shieldon:doctor` checks the routes too, without sending.

- **Which events.** `notifications.events` lists them: `ban_escalated` (a
  temporary ban became permanent), `temporary_ban` (frequent on a busy
  site), `manual_ban`, `honeypot_ban` (a decoy URL), `probe_ban` (a
  client kept probing for paths scanners try; frequent on any public
  site), `stage_ban` (a stage of your own), and `approval_requested` (an API key's write waits
  for a person's approval; see [AI agents](#ai-agents-and-mcp)). The
  default is `ban_escalated` and `approval_requested`. The admin panel can
  change the list.
- **Queued.** The alerts are queued notifications, so the banned request
  never waits for a mail server or a webhook. A queue worker sends them,
  and a failed delivery fails its job, which the worker's `--tries`
  retries.
- **Flood protection.** One alert of each kind per window, 10 minutes by
  default (`SHIELDON_NOTIFY_THROTTLE_WINDOW`, in seconds; `null` or `0`
  sends every alert). The bans after it are counted, and once the window
  is over, one summary says how many there were ("Shop: 37 more
  temporary bans during this period"). A delayed job sends it, or the
  next ban of that kind, whichever comes first. On a `sync` queue
  connection there is no delayed job: the summary waits for the next ban
  of that kind, and is dropped if none comes within the `lookback` (an
  hour by default). The count lives in the counters' cache store
  (`shieldon.counters`), so every worker and server sharing it shares
  the limit. Windows follow the clock (10:00, 10:10, ...). On SQS, which
  delays a job by 15 minutes at most, keep the window that short.
- **Telegram.** Create a bot with @BotFather, add it to the group or
  channel (or start a chat with it), and use the chat's numeric id
  (`-100...` for groups and channels) or a public channel's `@name`.
  `SHIELDON_NOTIFY_TELEGRAM_API_BASE` points at your own Bot API server.
  Telegram cannot keep a message from pinging, so an `@username` in your
  app's name notifies that member; Discord pings no one.
- **Secrets.** Webhook URLs and the bot token stay in `.env`. The queued
  notification carries only a pointer to the configuration, so they never
  reach the jobs or `failed_jobs` table, and they never appear in the
  errors, the logs or the commands' output.
- **Wording.** The messages are in `shieldon.notifications.locale`, or
  the app's current locale (English, Traditional Chinese, Simplified
  Chinese and Japanese ship; publish them with
  `--tag=shieldon-lang` to change them). They are plain text everywhere.
- **Other channels.** Set `notifications.notification` to a subclass of
  `Shieldon\Laravel\Notifications\FirewallAlert` with your channel's
  `to<Channel>()` method and add its route. To change what Slack, Discord
  and Telegram get, override its `toAlert()`.

## Edge firewalls

Permanent bans can be pushed to Cloudflare, AWS WAF, Google Cloud Armor
or Azure WAF. Temporary bans stay in the application. Set them up on the
panel's **Edge firewalls** page (switch a provider on, fill in its
fields, "Test connection", "Sync now"), or name the providers and their
credentials in `.env` (`config/shieldon.php` lists every key):

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare
SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

Each sync reconciles the provider's list with the active permanent bans,
most recent first, up to `SHIELDON_EDGE_MAX_ENTRIES` (1,000). A ban or an
unban also queues a sync a few seconds later. Private ranges, the IP
allow list, verified crawlers and `shieldon.edge.never_block` are never
pushed: list your own servers and office there. The dashboard shows the
last sync of each provider, and the Rules page whether each ban has
reached the edge. A provider that is down never slows a request.

"View addresses" on the Edge firewalls page lists what a provider held
after its last sync (searched and paged on the server, read from the
recorded sync, never from the provider), the bans waiting for the next
sync and those kept off it, with the ban behind each entry. Your
permanent bans stay the one source of what is pushed, so changes made
there are changes to them: **Add address** bans an address for good,
and **Remove** lifts its ban, or keeps the ban and adds the address to
`never_block`. Both are stored in the database and queue a sync.

A value saved on the Edge firewalls page replaces the one in `.env` from
the next sync, without a deploy, and "Use config value" brings that one
back. Credentials saved there are encrypted with `APP_KEY` and never
shown again, only whether one is set: after rotating `APP_KEY`, keep the
old key in `APP_PREVIOUS_KEYS` or enter them again
(`shieldon:doctor` lists them). The trusted-proxy preset below is read
from the configuration only.

Behind an edge, the connection comes from the edge. Set
`SHIELDON_TRUSTED_PROXY_PRESET` to `cloudflare`, `aws`, `google` or
`azure` and Shieldon reads the client from the edge's header, only when
the connection comes from the edge's published ranges. Refresh those
with `php artisan shieldon:edge-ranges`, weekly: it stores them in the
database, so every server trusts the same copy. The **Edge network
ranges** card on the Edge firewalls page shows each edge's ranges and
where they come from, checks an address against them, and edits that
database copy: add or remove ranges (private, documentation and
over-wide ranges are refused), refresh from Cloudflare's or AWS's list,
or reset to the ranges Shieldon ships. A refresh replaces edits made by
hand. The rest of your app still uses Laravel's `TrustProxies`.

Setting up each provider, the limits and the design:
[docs/3.x/EDGE.md](docs/3.x/EDGE.md).

## Blocking on the server with fail2ban

Shieldon does not change the server's own firewall (iptables, nftables):
that needs root, which PHP must never have, and behind a CDN, a load
balancer or a reverse proxy the server only sees the proxy's address, so
a ban there would block the proxy, and with it every visitor. Behind an
edge, use [Edge firewalls](#edge-firewalls) instead.

A single server that visitors reach directly can drop banned addresses
before they reach PHP with [fail2ban](https://github.com/fail2ban/fail2ban),
which runs as root on its own and reads a log. Write one line per
permanent ban to a log of its own. Temporary bans are left out on
purpose: solving the CAPTCHA lifts them, which a dropped connection never
could. In `config/logging.php`:

```php
'channels' => [
    // ...
    'fail2ban' => [
        'driver' => 'single',
        'path' => storage_path('logs/fail2ban.log'),
        'level' => 'notice',
    ],
],
```

In a service provider's `boot()`:

```php
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

Event::listen(function (IpBanned $event): void {
    if ($event->rule->type === RuleType::Deny) {
        Log::channel('fail2ban')->notice('Shieldon ban '.$event->rule->ip);
    }
});

Event::listen(function (BanEscalated $event): void {
    Log::channel('fail2ban')->notice('Shieldon ban '.$event->visitor->ip);
});
```

Each ban writes a line such as
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.
Then, on the server, `/etc/fail2ban/filter.d/shieldon.conf`:

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

and `/etc/fail2ban/jail.d/shieldon.local`:

```ini
[shieldon]
enabled     = true
filter      = shieldon
logpath     = /var/www/app/storage/logs/fail2ban.log
backend     = auto
logtimezone = UTC
maxretry    = 1
bantime     = 1w
port        = http,https
banaction   = nftables-multiport
ignoreip    = 127.0.0.1/8 ::1
```

- `logtimezone` must be your app's `timezone` (UTC unless you changed
  it), the zone Laravel writes the times in.
- `backend = auto` reads the file; on distributions where the default is
  `systemd`, without it the jail never sees the log.
- `maxretry = 1`: one line is one ban. `bantime` is fail2ban's own: an
  expiry set in Shieldon is not passed on, and lifting a ban in Shieldon
  does not lift it in fail2ban. Lift it there too:
  `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Put your own and your monitoring's addresses in `ignoreip`.
- Check the filter with
  `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` and
  the setup with `sudo fail2ban-client --test`.

## Running on several servers

One server needs no extra setup. Behind a load balancer, every server
must share one database, one cache store with atomic locks (`redis`,
`memcached`, `database` or `dynamodb`) for the counters, the settings
cache and the edge sync lock, and the same `APP_KEY`.
Otherwise each server counts on its own and a client spreading its
requests over them slips under the limits. Run the scheduled commands
with `->onOneServer()`. Settings, the pipeline order and the components
built in the panel are cached in `settings.cache_store` and refreshed when
they change: with a store every server shares, the next request sees the
change; with a cache per server (`file`, `array`), or while a rolling
deploy still runs the old code, a server can lag up to one
`settings.cache_ttl`. `php artisan shieldon:doctor` warns about stores
that only work on one server;
[docs/3.x/SCALING.md](docs/3.x/SCALING.md) lists what lives where,
queue workers, scheduling, trusted proxies and the plain PHP equivalent.

## Admin panel

The panel lives at `/shieldon` (`shieldon.panel.path`): a dashboard of
blocked requests, the stored rules, the logs with filters, the edge
firewalls (with the addresses each provider holds and the edge
networks' ranges, both editable), the run-time settings, a
[System page](#system-page) of how the install is set up and whether it
is healthy, the accounts, the [API](#api) keys and an audit log of who
changed what, and the [Rule components](#rule-components) page that
orders the inspection stages. Its JSON API runs under the `web` middleware, so it uses your
session and checks the CSRF token. The panel has one light design; it stays
light on a system set to dark.

The account you are signed in with sits at the foot of the menu: its
button opens a menu with your **Account** (password and two-factor
authentication), the **API keys** (with `api_keys:view`), the language
(English, 繁體中文, 简体中文 or 日本語; the app's locale until you pick
one, which this browser remembers) and **Sign out**. The **API docs** link
at the top right opens the [API](#api) and [MCP](#ai-agents-and-mcp)
reference.

| Rules | Logs |
| --- | --- |
| ![The Rules page: add an allow or a ban for an IP address, and the stored rules with where each ban stands at the edge.](docs/images/panel-rules.png) | ![The Logs page: filters by IP address, action, reason and time, and the requests the firewall stopped.](docs/images/panel-logs.png) |

![The Edge firewalls page: the last sync of each provider with a link to the addresses it holds, the options every sync follows, the providers switched on, the edge in front of the site, and the Cloudflare card with its write-only API token, its fields, a link to its setup guide and a connection test.](docs/images/panel-edge.png)

![The addresses Cloudflare blocks: the time of the sync the list reflects, a form to ban an address, and the entries held, each with its ban and a link to it on the Rules page, two marked removed at next sync, with tabs for the bans waiting and those kept off.](docs/images/panel-edge-blocklist.png)

![The Settings page: your own logo, and the run-time settings such as escalation, bans, the CAPTCHA and the JavaScript cookie, each showing its config value.](docs/images/panel-settings.png)

Nothing in the panel opens without signing in, in any environment.

### Signing in and accounts

The panel has accounts of its own, separate from your app's users: a
username, a password of at least 12 characters (hashed with Laravel's
`Hash`), a display name, a role and a set of permissions. The first
account is an Owner, and it can only be created on the server:

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Create an account (Owner unless `--role` says otherwise). |
| `password {username} [--password-stdin]` | Set a new password; the account is signed out everywhere. |
| `delete {username} [--force]` | Delete an account; the last Owner stays. |
| `list` | The accounts, their roles, second factor and last sign-in. |
| `reset-2fa {username}` | Turn off an account's second factor, for a lost phone. |

Passwords are read from a hidden prompt or from standard input, never
from an argument, and never echoed or logged.

![The login page: the Shieldon logo over a white card with the username, the password and the Sign in button.](docs/images/panel-login.png)

The login page is at `{panel.path}/login`. A failed sign-in says only that
the credentials do not match, whether or not the username exists; attempts
are throttled per username and address and per address. Signing in gives
the session a new ID, keeps the account in a session key of Shieldon's own
(your app's `Auth` user is untouched), and ends after
`shieldon.panel.session_minutes` (30) idle minutes, or at once when the
password changes. Signing out is a POST.

**Roles and permissions.** Each permission is an action on an area of the
panel: `dashboard`, `rules`, `logs`, `edge`, `edge_credentials`,
`settings`, `components`, `users`, `api_keys`, `approvals`, `audit` and `system`, with `view`, `create`,
`update`, `delete`, and `logs:export`, `edge:sync`, `edge:test`. A role
ticks its preset; every box stays editable per account. `audit:view`
shows every account's role, permissions and sign-in addresses (see
[Audit log](#audit-log)), even to an account without `users:view`.

| Role | Preset |
|---|---|
| Owner | Everything, and the only role that manages accounts. |
| Admin | Everything but the accounts (the System page included). |
| Operator | The rules, logs, edge firewalls and API keys; sees the settings, the rule components and whether credentials are set. |
| Viewer | Sees the dashboard, rules, logs, edge firewalls, settings and rule components; changes nothing. |

The server checks the permission on every API call; the panel only hides
what an account may not use. Edge credentials are write-only: the panel
says whether one is set, never what it is. The last Owner can be neither
deleted nor given another role.

![The Users page: an account's role and permission matrix being edited, the accounts with their role, second factor and last sign-in, and the roles that must use a second factor.](docs/images/panel-users.png)

**Two-factor authentication.** On the Account page each person can change
their password and turn on a second factor: a TOTP code from an
authenticator app (RFC 6238: 30 seconds, 6 digits), set up from a QR code
drawn in the page, plus 10 single-use recovery codes shown once. Secrets
are encrypted with your app key, recovery codes are stored hashed, and a
code is accepted once. On the Users page an Owner can require a second
factor of some roles (those accounts set it up right after their password)
and reset another account's.

**Confirming sensitive changes.** Changing accounts or permissions, edge
credentials and second factors asks for the password (or a code) again
when it was last given more than 15 minutes earlier (with Shieldon's own
accounts; in gate mode it is up to your app, see below).

### Audit log

Every change made in the panel goes into an audit log (the
`shieldon_audit` table): rules, settings and edge credentials, the edge
blocklists and ranges, a sync asked for, the logo, accounts, roles and
permissions, the two-factor requirement, and each person's own password
and second factor. So does every sign-in and confirmation of a sensitive
change (with the second factor used: an app code, or a recovery code and
how many are left), every failed password or code (with the username
tried, and a wrong code while setting up a second factor) and sign-out;
what `shieldon:admin`, `shieldon:ban` and `shieldon:unban` change, by
"artisan" and the command's name; and every API key made or revoked,
every change made with one and every key refused (see [API](#api)).
Each entry says who (the account, the API key and its account, or in
gate mode the app user's email, name or id), what, the address or
account it was about, the values before and after, and the address and
browser it came from.

Secrets are never recorded: no password, code, TOTP secret or recovery
code, and an edge credential only as set, cleared or forgotten, by its
key. The name is copied into the entry, so it still reads after the
account is deleted.

The Audit log page (accounts with `audit:view`: Owners and Admins by
default) lists the entries newest first, filtered by who, area, event and
time; each opens to what changed. The log names every account's role
and permissions and the addresses people sign in from, including
accounts' details the Users page would hide, so grant `audit:view` with
that in mind. Saving an account or the two-factor requirement without a
change adds no entry. `shieldon:prune` deletes entries older
than `shieldon.audit.retention_days` (365 days; null keeps them all), or
`--audit-days`.

![The Audit log page filtered to the rules: bans added and changed by an account and by shieldon:ban on the command line, each opened to its type, reason and expiry, with the address and browser it came from.](docs/images/panel-audit.png)

### System page

The System page (`system:view`: Owners and Admins by default) shows how
the install is set up and whether it is healthy, so you need not open
`.env` or run artisan to find out:

- **Install:** the Shieldon, PHP and Laravel versions, `APP_ENV`, debug
  mode, whether `APP_KEY` is set, the panel's path, domain and sign-in
  mode, and whether the configuration and the routes are cached. When
  they are, a change to `.env` takes effect only after
  `php artisan config:cache` (or `config:clear`), and turning the panel,
  the REST API or the MCP server on or off only after
  `php artisan route:cache` (or `optimize`); the page says so.
- **Features:** each switch with its value now and the environment
  variable that sets it: the firewall, the log and its retention, the
  REST API, the MCP server (turned off with `SHIELDON_MCP_ENABLED=false`,
  `laravel/mcp` installed or not, missing from cached routes, its URL),
  the CAPTCHA driver, the trusted proxy preset, each edge firewall (not
  used, ready or with settings missing) and its dry run, each alert
  route, the two-factor requirement, the queue and the cache stores. A
  value stored from the panel is marked so, with a link to the Settings,
  Edge firewalls or Users page where it is changed.
- **Environment variables:** every variable `config/shieldon.php` reads,
  found in the file itself (your published copy, or the package's), with
  its config key and the value in force.
- **Health checks:** the checks of `shieldon:doctor`, run each time the
  page opens, with OK, warning, failed or skipped and the detail line.
  They make no network calls; **Run network checks** (with `edge:test`
  too, three a minute) also asks each edge firewall for its list, as
  `shieldon:doctor --edge` does.

The page only reads. A credential, `APP_KEY`, a token, a webhook URL, an
alert address or a URL with a password in it is only "set" or "not set",
and the text a check quotes from outside (an exception's message, a
provider's error) is scrubbed of the secret values held in the
configuration and of the credentials stored from the Edge firewalls page,
so a provider's error that quotes one shows `[hidden]`. The doctor's own
wording, and Shieldon's own message for a setting that does not fit
(which names its `shieldon.*` key and never quotes a credential), is
never touched.

### Using your app's users instead

Set `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`) to let your app's
signed-in users in through the `viewShieldon` gate, with no login page or
accounts of Shieldon's own. Until you define the gate, it refuses
everyone:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Whoever the gate lets in holds every permission but those on accounts.
Each permission is granted unless you define a gate named
`shieldon:<area>:<action>` for it; only the permissions with a gate
follow it:

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

In gate mode the panel does not ask for the password again before a
sensitive change (sudo mode is the app's, as the second factor is). To
keep it, guard those permissions with a gate that wants a recent
confirmation through your app's `password.confirm` route:

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

The account menu shows the app's user by name (its `name`, `username` or
`email`) and offers only the language: the account, its password, second
factor and sign-out are your app's, and the panel has no session of its
own to end. The API keys, the REST API, the MCP server and the API docs
belong to the panel's own accounts, so they are not there in gate mode.

`php artisan shieldon:doctor` checks the mode, warns when no Owner exists
yet, and fails in gate mode while `viewShieldon` is undefined.

Republish the panel's files after every upgrade (the panel says when they
are out of date):

```bash
php artisan vendor:publish --tag=shieldon-assets --force
```

### Your own logo

The Shieldon logo at the top left can be replaced from the Settings screen:
pick a PNG, JPEG, WebP or SVG file of up to 256 KB, check the preview, and
save it. "Restore the default logo" brings back the one set in
`config/shieldon.php`, or else the Shieldon logo. The logo
is kept in the `shieldon_files` table, so every server shows the same one,
and is drawn 40 pixels high in a box of its own at the top left, above
the menu and as tall as the top bar, scaled to fit and never stretched;
its alt text is the app's name (`app.name`). The Shieldon logo, a vector
file, is drawn in the same box and ships with the panel's built files, as
does the favicon, its shield and elephant.

To set one when you deploy instead, give `shieldon.panel.logo` (or
`SHIELDON_PANEL_LOGO`) a URL or a path under `public/`; a logo uploaded in
the panel wins over it.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

Uploads are judged by their content, never by their name or the type the
browser sends, and anything else is refused. An SVG with scripts, event
handlers, declarations or embedded documents is refused too, and logos are
only ever shown through `<img>`, where an SVG cannot run script. The logo
is served from the panel's own address (`/shieldon/logo`) with its
Content-Type, `X-Content-Type-Options: nosniff` and a sandboxing
Content-Security-Policy, so a Content-Security-Policy of your own needs
only `img-src 'self'` for it; the preview before saving uses a `blob:` URL.

## API

A REST API under `{panel.path}/api/v1` (`/shieldon/api/v1`) lets scripts
and agents read and change what the panel does: the dashboard, the rules,
the logs, the edge firewalls (status, a sync, a connection test, the
blocklists), the settings in force (read only), the audit log and the
[System page](#system-page)'s report (`GET /system`, read only, without
the network checks). It
takes an API key, never a session: no cookie, no CSRF token.

**Keys.** Make one on the panel's API keys page (`api_keys:create`;
it asks for your password again after 15 minutes). Give it a name, an
expiry (90 days unless you pick another, at most
`shieldon.api.max_key_days`, 365; only Owners may make one that never
expires), optionally the addresses or CIDR ranges it may be used from
and its own rate limit a minute, and tick its scopes. Only permissions
you hold yourself can be ticked, and only view is ticked to start, so a
key reads unless you give it more. Changing accounts, keys, settings and
credentials stays in the panel, where the password is asked again.

The key is shown once, with a copy button: `shd_` and the key's id,
then its secret. Shieldon keeps only a SHA-256 hash of the secret, so a
lost key cannot be read back; make another and revoke the old one. The
`shd_` prefix lets secret scanners spot one that leaked
(`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

A key never does more than its account: the account's permissions are
read on every request, so a key loses a scope the moment its account
does. A key that never expires stops working once its account is no
longer an Owner. Deleting an account revokes its keys with it. The page
lists every key with its account, scopes (and what is left of them when
the account has lost some), expiry and last use (time and address);
revoking one (`api_keys:delete`) stops it at once. Making, revoking and
every change made with a key go into the audit log, under the key's
name and its account's; so does a key refused (wrong secret, expired,
from an address it does not allow, or never expiring with an account
that is no longer an Owner).

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

Lists take `page` and `per_page` (at most 100) and answer
`{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}`.
Every error has one shape, whatever its cause:

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

`code` is `unauthenticated` (401), `forbidden` (403, with the
`permission` missing), `not_found`, `method_not_allowed` (405, with an
`Allow` header naming the methods the path takes), `conflict` (409: the
address has a rule already), `invalid` (422, with `fields`), `throttled` (429, with
`retry_after`) or `server_error`. Each key may send
`shieldon.api.rate_limit` (60) requests a minute unless it was given its
own; the answers carry `X-RateLimit-Limit` and `X-RateLimit-Remaining`.
An address that sends 20 refused keys in a minute is turned away for
the rest of it. A ban made with a key is held to the hard limits of
[AI agents and MCP](#ai-agents-and-mcp): refused with `invalid` and a
`refusal` saying why (`reserved`, `never_block`, `allowed`,
`trusted_bot`, `unchecked`), or `throttled` with `refusal: "limit"` past
the key's bans an hour. A key whose writes need a person's approval only
reads here: a write it holds is `forbidden` with `approval_required:
true` (make it through the MCP server, or use a key without approval).

The OpenAPI 3.1 document is served at `/shieldon/api/v1/openapi.json`
(with a key) and kept in [docs/3.x/openapi.json](docs/3.x/openapi.json);
each operation names its permission in `x-shieldon-permission`.

**In the panel.** The **API docs** link at the top right of the panel
(for accounts with `api_keys:view`) opens the same document, read in
the panel: its **REST API** tab shows this install's base URL and
whether the API is on, how to sign in, the error shape and pages, then
every endpoint by tag with the scope it needs, its parameters, body and
answers, and a curl example with `shd_YOUR_KEY` in place of a key, plus
a **Download openapi.json** button. Nothing there sends a request. The
panel reads it from `GET {panel.path}/api/docs/openapi.json` with its
session, built by the same `OpenApi::document()` as the API's copy and
the committed one, with this install's URL as the server. Set
`SHIELDON_API_ENABLED=false` to turn the API off. Keys belong to the
panel's own accounts, so in gate mode the API and the API keys page are
not there.

## AI agents and MCP

With [laravel/mcp](https://github.com/laravel/mcp) installed
(`composer require laravel/mcp`), Shieldon serves an MCP server at
`{panel.path}/mcp` (`/shieldon/mcp`), so an AI agent such as Claude Code
can read the dashboard, the logs and the rules, ask why an address was
blocked (`explain_ip`), and ban, unban or sync the edge firewalls. It
signs in with an API key from the API keys page and can do no more than
its scopes.

The panel's **API keys** page shows how to connect one, in its
**Connect an AI agent (MCP)** card (the button at the top of the page
jumps to it): this install's endpoint URL, whether the server is ready,
turned off, waiting for `laravel/mcp` or missing from cached routes, the recommended key, the
tools with the scopes each needs, and the Claude Code command and an
`mcpServers` block to copy. Right after a key is made, the same setup is
shown with the new key filled in, that once.

The **MCP** tab of the panel's **API docs** (top right) is the reference:
the endpoint and whether it is there, the transport (Streamable HTTP)
and the key header, the client setups, the guardrails, the instructions
the server gives agents, and every tool with its description, its
parameters (name, type, whether required, description), the scopes it
needs, whether it writes, `dry_run` and approval. It is built from the
server's own tool definitions (`Shieldon\Laravel\Enums\McpTool`, the
list the server registers), so it lists the tools and their parameters
even before `laravel/mcp` is installed, and says what is missing.

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

Guardrails for agents:

- Every write tool takes `dry_run`, which says what would happen and
  changes nothing.
- A key made with **Writes need a person's approval** (ticked by
  default) turns each write into a request on the panel's Approvals page
  (`approvals:view`, `approvals:update`); a person approves it (the
  change is made then, under their name) or rejects it, and one left
  undecided expires after `shieldon.mcp.approval_minutes` (a day). Each
  request is sent to the [alert routes](#alerts) as it
  comes in (`approval_requested`), with the key, the address, the agent's
  note and a link to the Approvals page, so nobody has to watch the panel.
  These alerts are not throttled; a key may have 50 requests waiting at
  once (one decided or expired frees its place).
  Such a key only reads on the REST API: a write there gets 403 with
  `approval_required: true`.
- Hard limits no key can get past, on the MCP server and the REST API
  alike: a key never bans a private or reserved range, an address in
  `shieldon.edge.never_block`, an allowed address or a verified search
  engine crawler, and makes at most `shieldon.api.bans_per_hour` (20)
  bans an hour unless given its own limit. With approval on, a ban
  counts when it is asked for, approved or not.
- Requests, decisions, refused bans and every change are in the audit
  log, under the key or the person.

[docs/3.x/AGENTS.md](docs/3.x/AGENTS.md) covers the tools and their
scopes, the recommended read-only plus approval setup, client
configuration and the limits in full. Set `SHIELDON_MCP_ENABLED=false`
to turn the endpoint off (with a cached configuration, run
`php artisan config:clear` or `config:cache` again after the change).
With cached routes, run `php artisan route:cache` (or `optimize`) again
after installing `laravel/mcp` or turning the endpoint on or off; the
API keys page and the System page say when the cached routes have no
`/mcp`.

## Artisan commands and the facade

| Command | |
|---|---|
| `shieldon:install` | Publish the config and panel files; offers to migrate and create the first Owner. |
| `shieldon:admin {task} [username]` | Manage the panel's accounts: `create`, `password`, `delete`, `list`, `reset-2fa`. |
| `shieldon:doctor [--edge]` | Check the setup; `--edge` also asks each edge provider for its list. The panel's System page runs the same checks. |
| `shieldon:ban {ip} [--seconds=]` | Ban an address, for good or for a while. |
| `shieldon:unban {ip} [--keep-counters]` | Lift a ban and start the address's counts over. |
| `shieldon:list [--type=] [--limit=] [--page=]` | List the stored allows and bans. |
| `shieldon:prune [--log-days=] [--audit-days=]` | Delete expired rules, old logs and old audit log entries; schedule it daily. |
| `shieldon:migrate-config {path} [--dry-run]` | Convert a 2.x `config.json` into settings. |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Make the honeypot's trap file, list its traps (`--json`: the paths, for a build without Vite), or check that no route answers one. |
| `shieldon:pipeline [--reset] [--force]` | Print the inspection order in force and the stages the Rule components page switched; `--reset` puts them back to `shieldon.stages`, after asking (`--force` without a terminal). |
| `shieldon:alert-test` | Send a test alert to every route and report each one. |
| `shieldon:edge-sync [--dry-run]` | Push the permanent bans to the edge firewalls; schedule it. |
| `shieldon:edge-ranges [preset] [--file=]` | Refresh the edge's published ranges for the trusted-proxy preset, in the database every server reads; schedule it weekly. |

The same actions from code:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

Every action dispatches an event (`Shieldon\Core\Events\IpBanned`,
`VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...) through Laravel's
event dispatcher, so you can listen to them like to any other event.

## Extending

**Your own stage.** Implement `Shieldon\Core\Inspection\Stage` and add the
class to `shieldon.stages`; it is resolved from the container, so its
constructor can ask for anything Laravel can build, and only when it is
switched on. Implement `Resettable`
too if it counts per visitor, so a solved CAPTCHA starts its count over.
Give its verdicts `Reason::CustomRule` and say which rule matched in the
detail: the logs and the panel show both, and the built-in reasons stay
for the built-in stages. It shows on the [Rule components](#rule-components)
page under its class name, can be moved and switched off there, and is
never judged by the order check.

```php
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

final class BlockWpLoginProbes implements Stage
{
    public function inspect(Visitor $visitor): ?Verdict
    {
        return str_starts_with($visitor->path, '/wp-login.php')
            ? Verdict::deny(Reason::CustomRule, 'probe for WordPress')
            : null;
    }
}
```

To give it a name, a description, its options and what it decides,
implement `DescribedStage` instead: its static `describe()` is read
without building the stage, so a stage that is off costs nothing. The id
is what the saved order names (a lowercase letter, then lowercase
letters, digits, `_`, `.` and `-`, at most 64), so keep it once released;
the order check judges the stage by its kind, verdicts and cost.

```php
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

final class BlockCountries implements DescribedStage
{
    public function __construct(private GeoIp $geo) {}

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'app.countries',
            name: 'Countries',
            description: 'Denies requests from the blocked countries. One GeoIP lookup in memory.',
            kind: StageKind::Rule,
            verdicts: [Action::Deny],
            cost: StageCost::Memory,
            settings: ['app.countries.'],
            translations: ['zh_TW' => ['name' => '國家']],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $country = $this->geo->country($visitor->ip);

        return in_array($country, $this->geo->blocked(), true)
            ? Verdict::deny(Reason::CustomRule, 'country '.$country)
            : null;
    }
}
```

`settings` lists the key prefixes of the settings that are its options
(add them with your own `SettingsSchema`, below): they move from the
Settings page to the stage's card.

**Your own CAPTCHA.** Implement `Shieldon\Core\Captcha\CaptchaInterface`,
register it and select it with `shieldon.captcha.driver`:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

**Your own settings.** Bind a `SettingsSchema` with more keys to make your
own options editable in the panel:
`SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))`.

**Other stores and channels.** Bind your own
`Shieldon\Core\Contracts\CounterStore` to keep counters elsewhere, and set
`shieldon.notifications.notification` to a subclass of
`Shieldon\Laravel\Notifications\FirewallAlert` to send alerts through any
notification channel.

## Without Laravel

`Shieldon\Core` needs only PHP and PSR interfaces. You build the stages,
the stores and the `Firewall` yourself, then act on the verdict. A plain
PHP front controller with the stores in SQLite:

```php
use Shieldon\Core\Enums\ChallengeOutcome;
use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\ImageCaptcha;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Firewall;
use Shieldon\Core\Http\VisitorFactory;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Core\Storage\Pdo\PdoRuleRepository;
use Shieldon\Core\Storage\Pdo\PdoSchema;

require __DIR__.'/vendor/autoload.php';

$config = require __DIR__.'/../app-config.php'; // your own settings, outside the web root

$db = new Database(new PDO('sqlite:/var/lib/myapp/shieldon.sqlite'));
// Once, when installing, and again after an upgrade (it adds what is missing): (new PdoSchema($db))->create();

$clock = new SystemClock;
$rules = new PdoRuleRepository($db, $clock);
$counters = new PdoCounterStore($db, $clock);

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']), // e.g. ['127.0.0.1', '203.0.113.7']
    new RuleListRule($rules, $clock),
    new UserAgentRule(deny: ['Ahrefs', 'MJ12bot']),
    new FrequencyFilter($counters, $clock, perSecond: 5, perMinute: 60),
]);

$firewall = new Firewall($pipeline, temporaryBans: new TemporaryBans($rules, $clock, seconds: 3600));

session_start();
// List your load balancer or CDN here, or the client IP is REMOTE_ADDR.
$visitor = (new VisitorFactory(trustedProxies: []))->fromGlobals();
$verdict = $firewall->inspect($visitor);

if ($verdict->action === Action::Challenge) {
    // A random secret of at least 16 bytes. Or ProofOfWorkCaptcha or
    // SliderCaptcha, with the same arguments. A driver that implements
    // HasStyles (the slider) needs $captcha->styles() in a <style> in
    // the page's <head>, with the CSP nonce if there is one.
    $captcha = new ImageCaptcha($config['captcha_secret'], $counters, $clock);
    $retry = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shieldon_challenge']);

    if ($retry) {
        $outcome = (new ResolveChallenge($rules, $pipeline))($visitor, $captcha, $_POST);

        if ($outcome === ChallengeOutcome::Passed) {
            header('Location: '.$_SERVER['REQUEST_URI'], true, 303);
            exit;
        }
    }

    http_response_code(403);
    echo '<form method="post"><input type="hidden" name="shieldon_challenge" value="1">',
        // Also: the CSP nonce, and texts by driver ("image.label",
        // "pow.working", "noscript"; see FormOptions) instead of English.
        $captcha->form($visitor, new FormOptions('en', retry: $retry)),
        '<button>Continue</button></form>';
    exit;
}

if (! $verdict->isAllowed()) {
    $retryAfter = $verdict->visibleContext()['retry_after'] ?? null;

    if ($retryAfter !== null) {
        header('Retry-After: '.$retryAfter);
    }

    http_response_code($verdict->action === Action::Queue ? 503 : 403);
    exit('Access denied.');
}

// ... your application
```

- The PDO stores work with MySQL, MariaDB, PostgreSQL and SQLite; the
  connection must throw on errors (the default since PHP 8). The table
  prefix is the second argument of `Database` (`shieldon_` by default).
- With a PSR-16 cache, use `SimpleCacheCounterStore` for the counters
  instead. `VisitorFactory::fromServerRequest()` builds the visitor from a
  PSR-7 request, and `Psr18FormPoster` lets reCAPTCHA and Turnstile verify
  through any PSR-18 client.
- Pass a PSR-14 event dispatcher to `Firewall` and the actions to log
  blocked visitors or send alerts (see below). `Shieldon\Core\Dispatch\EventDispatcher`
  is a minimal one if your platform has none. The stores in
  `Shieldon\Core\Storage` include `PdoLogRepository` for the logs.
- Schedule `PruneExpired` (expired rules and old logs) and
  `PdoCounterStore::prune()` (expired counters) instead of running them
  on requests, on one server.
- On several servers, share the database and the counter store; see
  [docs/3.x/SCALING.md](docs/3.x/SCALING.md#without-laravel).

**Honeypot.** Make the trap file once with `TrapGenerator` and save it
with `TrapFile`, put `HoneypotRule` in the pipeline below the IP rule and
the stored rules, and give the `Firewall` a `RequestedBans` to store the
bans the stage asks for (a named argument: it is the last one). Your
router must send each trap's path to the firewall (any method), and your
build must put the paths in your scripts (`TrapFile::load()->traps`):

```php
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapGenerator;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Rules\RequestedBans;

$traps = new TrapFile(__DIR__.'/../shieldon-honeypot.json');
// Once: $traps->write((new TrapGenerator)->generate(12)); // the default keywords

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']),
    new RuleListRule($rules, $clock),
    // null bans for good. No crawler is spared: pass crawlers (TrustedBot::defaults())
    // only with a TrustedBotRule above that denies impostors.
    new HoneypotRule($traps, banSeconds: 86400),
    // ...
]);

$firewall = new Firewall(
    $pipeline,
    temporaryBans: new TemporaryBans($rules, $clock, seconds: 3600),
    requestedBans: new RequestedBans($rules, $clock),
);
```

Any stage of yours can ask for a ban the same way: return
`Verdict::deny($reason, ban: BanRequest::for(3600))` (or
`BanRequest::forGood()`), and describe it with `bans: true` so the order
check warns when it runs above a stage that lets visitors through.
`BanRequest::for(3600)->waitingFor(3, 600)` waits for the third such request
from the address within 600 seconds; `RequestedBans` counts them in the
counter store you give it, and bans at the first without one.

**Scanner probes.** `DefaultCatalogue::groups()` is the shipped catalogue
without the groups switched off by default (`php_files`); pass the names
to leave out instead, or add your own groups. `ProbeRule` checks only
the requests that reach it, so run the firewall on every request, or at
least on those your router answers with a 404. Pass an `AppRoutes` (one
method: the route that answers a visitor's path, or null) to let your
routes win over the patterns; `StaticAppRoutes` takes a list of paths,
written as patterns. Keep the app's own paths there and use the
catalogue's `exceptions` for the others (a page the web server serves,
an old link kept alive); a request passes either way:

```php
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Probes\StaticAppRoutes;
use Shieldon\Core\Rules\RequestedBans;

$probes = new ProbeCatalogue(
    // The groups in the order they are tried, your own patterns first.
    ['custom' => ['/old-admin/'], ...DefaultCatalogue::groups([DefaultCatalogue::PHP_FILES, 'devices'])],
    exceptions: ['/blog/wp-content/'],
);

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']),
    new RuleListRule($rules, $clock),
    // A ban of a day at the third probe within 10 minutes; banCrossSite: true
    // also bans what a browser requested for another site.
    new ProbeRule($probes, banSeconds: 86400, banAfter: 3, banWindow: 600, routes: new StaticAppRoutes(['/info.php', '/admin/'])),
    // ...
]);

$firewall = new Firewall(
    $pipeline,
    // The counter store counts the probes before the ban, an IPv6 client by its /64.
    requestedBans: new RequestedBans($rules, $clock, $counters, ipv6Prefix: 64),
);
```


**Alerts.** Core sends ban alerts to a Slack or Discord webhook and to a
Telegram chat through any PSR-18 HTTP client, for example
`composer require guzzlehttp/guzzle` (Guzzle ships the PSR-17 factories
too) or `symfony/http-client` with `nyholm/psr7`. Wire it into the
firewall's events:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Alerts\AlertChannels;
use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Alerts\Psr18WebhookPoster;
use Shieldon\Core\Alerts\SendBanAlerts;
use Shieldon\Core\Dispatch\EventDispatcher;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Events\VisitorBlocked;

// A short timeout: the request that caused the ban waits for the channels.
// No redirects: a webhook never redirects, and following one would post
// the alert to another host.
$factory = new HttpFactory;
$poster = new Psr18WebhookPoster(new Client(['timeout' => 3, 'allow_redirects' => false]), $factory, $factory);

// Only the channels you configured: an empty or missing setting leaves its
// channel out. A malformed one (a token with a typo) costs its own channel,
// logged, not the request. Telegram needs both its token and the chat id.
$channels = AlertChannels::fromSettings($poster, [
    'slack_webhook_url' => getenv('SHIELDON_SLACK_WEBHOOK_URL') ?: null,
    'discord_webhook_url' => getenv('SHIELDON_DISCORD_WEBHOOK_URL') ?: null,
    'telegram_bot_token' => getenv('SHIELDON_TELEGRAM_BOT_TOKEN') ?: null,
    'telegram_chat_id' => getenv('SHIELDON_TELEGRAM_CHAT_ID') ?: null,
]);

$alerts = SendBanAlerts::throttled(
    $channels,
    // One alert per kind every 10 minutes, then "N more bans during this period".
    new AlertThrottle($counters, $clock, window: 600),
    new AlertComposer(site: 'example.com', timezone: 'Asia/Taipei'),
    kinds: [AlertKind::BanEscalated, AlertKind::TemporaryBan, AlertKind::ManualBan],
);

// The alerts' listeners and your own, such as a log of blocked visitors.
$logBlocked = fn (VisitorBlocked $event) => error_log('Shieldon blocked '.$event->visitor->ip);
$events = new EventDispatcher($alerts->listeners(), [VisitorBlocked::class => [$logBlocked]]);

$firewall = new Firewall($pipeline, $events, new TemporaryBans($rules, $clock, seconds: 3600));
$ban = new BanIp($rules, $clock, $events); // manual bans alert too
```

- Keep the webhook URLs and the bot token in your configuration, outside
  the web root: they are secrets. They never appear in what the senders
  throw or log, nor in `var_dump()` or `print_r()` of them, and
  `serialize()` refuses the senders. The senders keep them in a
  `Shieldon\Core\Alerts\Secret`, which does this; a sender of your own
  can keep its secret in one too.
- A sender's constructor throws `InvalidAlertSetting` (an
  `InvalidArgumentException`, whose `key` names the setting, such as
  `telegram_bot_token`) when its URL, token or chat id is malformed
  (an `http://` URL, a URL with a user name or password, a token with a
  typo). `AlertChannels::fromSettings()` catches that: the channel is left
  out, the error goes to PHP's error log (or to its third argument, a
  `report` closure), and the other channels and the request carry on. An
  empty or missing setting leaves its channel out quietly; a Telegram
  channel with only one of its two settings is reported. Other keys are
  ignored, so you can pass your whole configuration array, and
  `telegram_api_base` points Telegram at your own Bot API server or a
  proxy. For channels of your own, `AlertChannels::build()` takes a
  closure per channel, by name, and catches the same way. A channel's
  name must not be empty, a number or start with `@`; `build()` leaves
  out such a channel the same way.
- `AlertComposer` (an unknown time zone), `AlertThrottle` (a `window`
  or `lookback` below one, a `lookback` above 1000, a `window` times
  `lookback + 1` longer than 366 days, a malformed `scope`) and
  `SendBanAlerts` (an unknown kind) throw `InvalidAlertSetting`
  too, on purpose, so a typo is never quietly replaced. You build them on
  every request, so a bad value there fails every request: pass
  constants, as above, and when the values come from your users'
  settings, validate them first, or build them in a `try` and fall
  back to the defaults.
- `kinds` defaults to permanent bans only (`BanEscalated`), as in 2.x. It
  takes `AlertKind` cases or their values, the names `config/shieldon.php`
  uses (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`), so a
  configuration file can list them as strings.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])`
  sends every ban's alert while the request waits, so a flood of bans
  would slow the site down and flood the channels. Use it only for kinds
  a flood cannot cause, such as `ManualBan` alone.
- With the throttle, a ban sends at most two messages per channel (the
  summary of earlier windows, then its own alert), so the request that
  caused it waits at worst about 2 × channels × the client's timeout.
  Keep the timeout short, or send the alerts after the response (below).
  With no channel configured, the alerts do nothing and touch no store.
- The throttle counts in the `CounterStore`, so every PHP worker sharing
  it shares the limit. Windows are fixed and follow the clock (10:00,
  10:10, ...), not the first ban, so two alerts on either side of a
  boundary can come less than a second apart. The counts are kept per
  window length, so when you change `window`, the summaries still
  waiting under the old length are dropped. Two listeners on one store
  share their counts too, so only one of them would alert: give each
  `AlertThrottle` its own `scope`, such as `scope: 'security'`. A
  window's summary goes out with the first alert of a later window; to
  send it even when no ban follows, call `$alerts->flush()` from a
  scheduled job at least once per window. Build the job's `SendBanAlerts`
  as the requests do, with the same store, the same `window`, `scope` and
  `kinds`, for example from one shared bootstrap file: the counts are
  keyed by scope and window, so a job built otherwise finds nothing and
  the summaries are dropped without a word. A
  summary waits six windows (an hour) for that; set `lookback` on
  `AlertThrottle` to keep it longer. With `PdoCounterStore` only one worker
  sends the first alert of a window and each summary; with
  `SimpleCacheCounterStore`, which reads and then writes, two workers now
  and then both send one, and a count may come out short. When the store
  fails, no alert is sent (sending without the count could flood the
  channels); the failure is logged.
- Nothing is retried. The throttle counts an alert before it is sent, so
  when a window's first alert fails, its summary still says "N more", and
  a summary that fails is not sent again. The failure is logged, and the
  firewall's logs list every ban.
- A channel that fails does not stop the others, and nothing is thrown
  into the request: failures go to PHP's error log, or to the `report`
  closure you pass (`fn (Throwable $e, string $channel) => ...`; the
  throttle's store and the writer report as `@throttle` and `@writer`,
  which is why a channel's name cannot start with `@`). A failure names
  the channel and what the service answered ("Shieldon could not send an
  alert through ops: Telegram answered with HTTP 400: Bad Request: chat
  not found"). The error log only quotes Core's own
  messages; for anything else, such as an HTTP client's exception from
  your own sender, which may quote a URL, it names the class alone.
  With a PSR-3 logger, pass a closure that logs the same safe text,
  `Shieldon\Core\Alerts\AlertLog::describe($e)`, rather than `$e->getMessage()`:
  `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- To check the channels, send a test message:
  `$channels->send((new AlertComposer)->test(new DateTimeImmutable))`
  returns each channel's failure, or null when it was delivered.
- `AlertComposer`'s `url` argument adds your site's address to the
  "Site" line ("Shop (https://shop.example)"), but not to the subject.
- To word the alerts your way, pass `messages` to `AlertComposer`, keyed
  as `AlertComposer::MESSAGES` is (`subject.ban_escalated`,
  `intro.temporary_ban`, `reason`, ...), or a closure that returns them,
  called only when an alert is written; or implement
  `Shieldon\Core\Contracts\AlertWriter`.
- The messages are plain text everywhere: Slack gets them as plain text
  blocks, Discord with its Markdown escaped, Telegram without formatting,
  so a `*` or `_` in your site's name shows as it is.
- For another service, implement `Shieldon\Core\Contracts\AlertSender`
  and add it to `AlertChannels`. To post through another HTTP client,
  implement `Shieldon\Core\Contracts\WebhookPoster`.
- `TelegramBotSender` takes your own Bot API server or a proxy as its
  fourth argument, `apiBase`. Put a proxy's credentials in the HTTP
  client, not in the URL, which the sender refuses with them.
- Discord pings no one, whatever the text says. Telegram has no such
  switch: an `@username` in your site's name or your own messages
  notifies that member of the chat.

To keep the visitor from waiting for the channels at all, hold the ban
events with `DeferredAlerts` and send their alerts once the response is
out. Under PHP-FPM, `fastcgi_finish_request()` ends the response first;
the worker stays busy until the alerts are sent, so the client's timeout
still matters:

```php
use Shieldon\Core\Alerts\DeferredAlerts;

$deferred = new DeferredAlerts($alerts);
$events = new EventDispatcher($deferred->listeners(), [VisitorBlocked::class => [$logBlocked]]);

register_shutdown_function(function () use ($deferred): void {
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    $deferred->send();
});
```

The shutdown function runs after `exit` too, so the firewall's block
page goes out first.

**Edge firewall.** Permanent bans can be pushed to a Cloudflare IP list,
AWS WAF IP sets, Google Cloud Armor address groups or Azure WAF custom
rules (Front Door or Application Gateway), so those clients are dropped
at the edge before they reach your server. `EdgeSync` reconciles: each
run reads the list, compares it with the active permanent bans and
applies the difference, so lifted and expired bans leave the list, and a
failed run or a hand edit is put right by the next one. Give Shieldon a
list of its own, blocked by one WAF rule;
[docs/3.x/EDGE.md](docs/3.x/EDGE.md) explains each provider's setup, its
settings keys (`aws_*`, `google_*`, `azure_*` next to the `cloudflare_*`
ones below), the least permissions to grant and the limits. No cloud SDK
is needed. Run it from cron, for example every five minutes, with the
same `$config` and `$rules` as your front controller:

<!-- tests/Core/PlainPhpEdgeTest.php runs this example. -->
```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeProviders;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\Psr18EdgeHttp;

$factory = new HttpFactory;
$http = new Psr18EdgeHttp(new Client(['timeout' => 10, 'allow_redirects' => false]), $factory, $factory);

$sync = new EdgeSync(
    new DesiredBlocklist(
        $rules,
        // Never pushed: your own servers and load balancers, and the list IpRule allows.
        new EdgeSafety(neverBlock: ['198.51.100.10', '2001:db8::10'], allowed: $config['ip_allow']),
        maxEntries: 5000, // the most recent bans first; keep it within your plan's list limit
    ),
    EdgeProviders::fromSettings($http, [
        'cloudflare_api_token' => getenv('SHIELDON_CLOUDFLARE_API_TOKEN') ?: null,
        'cloudflare_account_id' => getenv('SHIELDON_CLOUDFLARE_ACCOUNT_ID') ?: null,
        'cloudflare_list_id' => getenv('SHIELDON_CLOUDFLARE_LIST_ID') ?: null,
    ]),
);

// php shieldon-edge.php --dry-run shows the difference and changes nothing.
foreach ($sync->run(dryRun: in_array('--dry-run', $argv, true)) as $result) {
    echo $result->summary(), PHP_EOL;
}
```

- Only permanent bans are pushed (manual bans and escalated ones);
  temporary bans stay with the firewall, whose CAPTCHA lifts them.
  Private, loopback, documentation and other special-purpose addresses
  are never pushed, nor anything in `neverBlock` or `allowed`; pass
  `isTrustedBot: $trustedBotRule->isVerified(...)` to keep verified
  crawlers off the list too.
- `run()` never throws: each provider's result says what changed and,
  on failure, why, with the credentials redacted. Nothing here runs on the
  request path, so an outage at the edge never slows your site.
- Run one sync at a time per list.

**WordPress.** Run the same code from a must-use plugin
(`wp-content/mu-plugins/shieldon.php`), so it runs before other plugins and
themes. Build the `PDO` connection from `DB_HOST`, `DB_NAME`, `DB_USER` and
`DB_PASSWORD`, pass `$wpdb->prefix.'shieldon_'` as the table prefix, create
the tables on plugin activation, and leave `wp-admin` and `wp-cron.php` out
if your own logins must never be challenged. Use `wp_die()` with a status
code instead of `exit` to show the pages in the site's style. For alerts,
pass the site's name, time zone and translations to `AlertComposer`.
WordPress stores the name HTML-escaped ("Terry&#039;s Blog"), and the
alerts are plain text, so decode it. The firewall runs before `init`,
when WordPress 6.7 and later warn about loading translations and may not
have them yet, so pass the translations as a closure, called when an
alert is written, and keep English until `init` has run:

```php
new AlertComposer(
    wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
    wp_timezone(),
    fn (): array => did_action('init') === 0 ? [] : [
        'subject.ban_escalated' => __(':app: :ip is now banned for good', 'my-plugin'),
        'subject.temporary_ban' => __(':app: :ip is banned for a while', 'my-plugin'),
        // ...
    ],
);
```

Bans the firewall makes while it inspects the request come before `init`,
so their alerts are in English; manual bans from your admin screens and
the summaries sent from WP-Cron are translated.

Call `$alerts->flush()` from a WP-Cron event on a custom interval no
longer than the throttle window, with `$alerts` built by the same code as
on page views (the same store, `window`, `scope` and `kinds`). WP-Cron runs on page views, so on a quiet
site a summary can come late; one that waits longer than the throttle's
`lookback` (an hour by default) is dropped, so raise it, or run
`wp-cron.php` from the system's cron, if your site can go that long
without a visit.

## Known limitations

- Temporary bans and escalation are per IP address, while the filters
  count IPv6 clients per `/64` (`shieldon.ipv6_prefix`). A client rotating
  addresses inside its `/64` trips the filters again at once, since the
  count is shared, but each new address gets its own ban.
- The firewall fails closed: if the database is down, requests through the
  middleware fail (see [Installation](#installation-laravel)).
- DNS lookups (the trusted bot and rDNS rules) block a worker until the
  resolver answers. `config/shieldon.php` explains the budgets and caches
  that bound them; keep the resolver's timeout short.
- The MySQL upsert uses `VALUES(column)`, deprecated since MySQL 8.0.20 but
  still supported, so MariaDB and MySQL 5.7 keep working.
- Components built in the panel cannot read the query string or the body
  (a `Visitor` holds neither), and the REST API and the MCP server do not
  read or change the pipeline yet: use the panel.

## Upgrading from 2.x

3.0 is a rewrite. [UPGRADE.md](UPGRADE.md) lists what changed and how to
move a 2.x setup, starting with `php artisan shieldon:migrate-config`.
[CHANGELOG.md](CHANGELOG.md) lists the changes per release.

## License

MIT. See [LICENSE](LICENSE).
