# Running on several servers

[All documentation](README.md)

Shieldon runs the same on one server and on several app servers, VMs or
containers behind a load balancer, provided they share the state below.
This page lists what state lives where, what must be shared, what breaks
when it is not, and how to run queue workers, the scheduler and trusted
proxies across servers.

One server needs nothing of this: the defaults work there, and
`php artisan shieldon:doctor` only warns (it never fails) about what
would break once a second server joins.

## In short

Behind a load balancer, every server must share one database, one cache
store with atomic locks (`redis`, `memcached`, `database` or `dynamodb`)
for the counters, the settings cache and the edge sync lock, and the same
`APP_KEY`. Otherwise each server counts on its own and a client spreading
its requests over them slips under the limits. Run the scheduled commands
with `->onOneServer()`.

Settings, the pipeline order and the components built in the panel are
cached in `settings.cache_store` and refreshed when they change: with a
store every server shares, the next request sees the change; with a cache
per server (`file`, `array`), or while a rolling deploy still runs the old
code, a server can lag up to one `settings.cache_ttl`.

## What state lives where

| State | Where (Laravel) | Shared by |
|---|---|---|
| Rules (bans, allows, temporary bans and their escalation attempts) | database, `shieldon_rules` | the database |
| Logs | database, `shieldon_logs` (written by a queued job) | the database |
| Settings edited in the panel, the pipeline order and switches | database, `shieldon_settings`, cached in `shieldon.settings.cache_store` | the database; the cache store for changes to reach every server at once |
| Components built in the panel | database, `shieldon_components`, cached like the settings | the database; the cache store |
| Panel accounts, audit log, API keys, requests waiting for approval | database, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | the database |
| Panel logo, refreshed edge ranges | database, `shieldon_files` (the ranges cached like the settings) | the database |
| Edge sync state (last run, entries held) | database, `shieldon_edge_syncs`, `shieldon_edge_entries` | the database |
| Filter counters (frequency, cookie, referer, multi-session), the probes counted before a ban, session-limit pools, used CAPTCHA tokens, the slider's miss limit, trusted crawlers' lookup budgets, alert throttle | cache store `shieldon.counters.cache_store` (`CounterStore`) | the cache store |
| DNS answers for the trusted crawler and rDNS rules | cache store `shieldon.dns.cache_store` | nothing needed: a per-server cache only looks up again |
| Edge sync lock | cache store `shieldon.edge.lock_store` | the cache store |
| Locks around pipeline changes and approval requests | cache store `shieldon.settings.cache_store` | the cache store |
| Session id (the multi-session and session-limit filters count by it) | the visitor's session cookie, encrypted with `APP_KEY`; the counts are in the counter store | the same `APP_KEY` on every server (any session driver) |
| CAPTCHA tokens | the visitor's form, signed with `APP_KEY` (or `SHIELDON_CAPTCHA_SECRET`) | the same key on every server |
| Slider backgrounds' scaled copies | `shieldon.captcha.drivers.slider.cache_path`, on each server's own disk | nothing needed: each server decodes a picture once |
| Honeypot trap file | `shieldon.honeypot.file`, committed with the app; its routes in the route cache | the deploy: every server gets the same file, and runs `route:cache` with it |

The panel's [System page](admin-panel.md#system-page) shows the first rows
of this table for the install at hand, under "Where data is kept": the
counters' and the settings' cache store with its driver, the database
connection and table of the rules, logs and settings, or the class bound
in place of Shieldon's store, and whether every server shares each
(`file` is marked "one server only", `array` "counts nothing"). The
[REST API](api.md) serves it as `storage` in `GET /system`.

The image, proof-of-work and slider CAPTCHAs keep nothing in the session:
their tokens are signed for the visitor's IP and marked as used in the
counter store, so a token issued by one server is accepted by another
only when every server has the same `APP_KEY` (or the driver's `secret`
under `shieldon.captcha.drivers`) and the same counter store. The
slider's miss limit and its tokens live in the counter store too, so they
work across servers that share it. reCAPTCHA and Turnstile are verified
with the provider.

Drawing a CAPTCHA costs CPU on every challenge page, measured on the
test container (PHP 8.4, no coverage extension): about 1.0 ms for the
image CAPTCHA, about 3.6 ms for the slider (two images, a page of about
30 KB), nothing for proof of work, whose cost is in the browser. A
slider background of the site's is decoded once per server (a 12 MP PNG
takes 95 to 145 ms and 83 MB), then a scaled copy is read from
`slider.cache_path` (`storage/framework/cache/shieldon`, on each
server's own disk). See [CAPTCHA drivers](captcha.md#size-pictures-and-cost).

## What must be shared

- **One database** for every server (the default connection, or
  `SHIELDON_DB_CONNECTION`). Run the migrations once.
- **One cache store with atomic locks** for the counters, the settings
  cache and the edge sync lock: `redis`, `memcached` or `database` (and
  `dynamodb`). Laravel's
  [atomic locks](https://laravel.com/docs/12.x/cache#atomic-locks) and
  `onOneServer()` need every server to talk to the same central cache
  server. Point `shieldon.counters.cache_store`,
  `shieldon.settings.cache_store` and `shieldon.edge.lock_store` at it,
  or leave them null and make it the default store (`CACHE_STORE`).
- **The same `APP_KEY`** (and `SHIELDON_CAPTCHA_SECRET` when set) on
  every server. The session filters (`MultiSessionFilter`,
  `SessionLimitFilter`) count by the session id in the visitor's cookie,
  never by what the session holds, and Laravel keeps a valid id from the
  cookie on whichever server decrypts it, even when that server's session
  driver has no data for it. So they need the shared counter store and
  one `APP_KEY`, not a shared session driver or sticky sessions; your
  application may still want a shared session driver for its own data.
  The same key also decrypts the edge credentials saved in the panel.

## What breaks when it is not

- **Counters in the `file` (or `array`) store.** Each server counts on its
  own. An attacker who spreads requests over N servers sends N times the
  limit before a filter trips; a CAPTCHA token already used on one server
  is accepted again on another, and each server spends its own
  trusted crawler lookup budget. `array` is worse: it forgets after every
  request, so nothing trips even on one server.
- **Settings cached in the `file` store.** A change made in the panel is
  written to the cache of the server that handled it; the others keep the
  old settings until their entry expires (`shieldon.settings.cache_ttl`,
  an hour by default). Set `cache_ttl` to 0 to read the table on every
  request instead, or share the store. The locks around changes to the
  pipeline and around approval requests hold on one server only.
- **The edge lock in the `file` or `array` store.** Two servers (or, with
  `array`, two processes) may sync at once. The sync converges anyway,
  but some providers refuse concurrent changes (Cloudflare allows one
  bulk operation at a time; AWS WAF and Azure check a lock token).
- **A different `APP_KEY` on each server.** A server that cannot decrypt
  the session cookie starts a new session, which the multi-session filter
  counts as another session and the session limit as another seat: real
  visitors get challenged or queued. A CAPTCHA token signed on one server
  is refused on another.

`php artisan shieldon:doctor` warns about each store above; it cannot see
whether every server has the same `APP_KEY`.

## Queue workers

Logs, notifications and the edge sync after a ban are queued jobs. Run
workers on as many servers as you like, all on the same queue
connection (`redis`, `database`, `sqs`, ...): each job runs once, on
whichever worker takes it. `SendAlertSummaries` and `SyncEdgeFirewall`
claim their work in the shared counter and lock stores, so two workers
never send the same summary or sync at once. On the `sync` connection the
work runs during the request on the server that took it.

## Scheduling

Run Laravel's scheduler (`php artisan schedule:run` every minute) on
every server, or on one. With several, mark the tasks that act on the
shared database or a provider so they run once per cluster.
[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server)
needs the default cache store to be `database`, `memcached`, `dynamodb`
or `redis`, shared by every server (or `Schedule::useCache('redis')`):

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` also takes the edge lock itself, so a second run
  that starts anyway skips (exit 0); `onOneServer()` keeps it from
  starting at all.
- `shieldon:edge-ranges` stores the ranges in the database (the
  `shieldon_files` table), where every server reads the same copy, so
  one server refreshing them is enough. Each server sees a refresh at
  once when the settings cache store is shared, otherwise when its cached
  copy expires (`cache_ttl`); a long-running worker (Octane) re-reads the
  cache at most once a minute. Only `--path`, which writes a file for
  plain PHP, is per server: run that on every server, or put the
  directory on storage they share.

## Trusted proxies behind a load balancer and an edge

The client's address must survive every hop:

- **A load balancer only.** Configure Laravel's `TrustProxies` with the
  load balancer's addresses or subnet; Shieldon reads `Request::ip()`.
- **An edge (Cloudflare, CloudFront, Google, Azure Front Door) in front
  of a load balancer.** Set `SHIELDON_TRUSTED_PROXY_PRESET` to the edge
  and list the load balancer's subnet in `shieldon.trusted_proxies.proxies`:
  Shieldon then trusts the edge's ranges and your load balancer, and
  walks `X-Forwarded-For` from the right past both. See
  [Edge firewalls](edge-firewalls.md#the-real-client-ip-behind-an-edge).
- Configure `TrustProxies` for the rest of the app too, and make the
  servers reachable only through the load balancer, or a client can
  connect directly and name any address it likes in the headers.
- List the servers', the load balancer's and the NAT gateway's addresses
  in `shieldon.edge.never_block` and the IP allow list, so they are never
  pushed to the edge or banned.

## Without Laravel

The same rules hold for a plain PHP site:

- Keep the rules, logs, settings and edge sync state in one database
  through the PDO stores (`PdoRuleRepository`, `PdoLogRepository`,
  `PdoSettingsRepository`, `PdoEdgeStateRepository`).
- Keep the counters in a store every server shares: `PdoCounterStore` on
  the same database (atomic), or `SimpleCacheCounterStore` on a shared
  PSR-16 cache such as Redis (read-then-write, so racing requests can
  lose a count). A per-server cache (APCu, files) counts on each server
  apart, as above.
- Give `ImageCaptcha`, `ProofOfWorkCaptcha` or `SliderCaptcha` the same
  secret on every server.
- Run `EdgeSync` and `PruneExpired` from cron on one server, or hold a
  lock of your own around them.
- `EdgeRanges::load($edge, $directory)` reads files on the local disk:
  refresh them on every server (`EdgeRanges::write()`), or keep the
  directory on shared storage. `EdgeRanges::toArray()` and `fromArray()`
  let you keep the refreshed ranges in a store of your own instead.

## See also

- [Installation](installation.md).
- [Without Laravel](without-laravel.md).
