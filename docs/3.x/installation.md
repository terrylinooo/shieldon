# Installation

[All documentation](README.md)

This guide installs Shieldon in a Laravel app: the package, its tables,
the middleware, the client's address behind a proxy, the queue worker,
the scheduled clean-up and the first admin panel account. It ends with
the checks to run and what to do after updating Shieldon. For a site without Laravel, see
[Without Laravel](without-laravel.md).

## Requirements

- PHP 8.2 or later.
- Laravel 12 or 13 (Laravel 13 needs PHP 8.3).
- A database for the stored rules, logs and settings: MySQL, MariaDB,
  PostgreSQL or SQLite.
- A cache store every worker shares (Redis, Memcached, database; file on a
  single server) for the counters. The `array` store forgets everything
  after each request, so nothing would ever trip.
- The GD extension for the default image CAPTCHA and the slider puzzle;
  the proof-of-work CAPTCHA needs nothing; Google reCAPTCHA and
  Cloudflare Turnstile need their keys. See [CAPTCHA drivers](captcha.md).

Optional:

- [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`) for the
  [MCP server](mcp.md) that AI agents use.
- The openssl extension for the Google Cloud Armor
  [edge firewall](edge-firewalls.md#google-cloud-armor), which signs in
  with a service account's key.

## Install the package

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install` publishes `config/shieldon.php` and the admin panel's
built files. It keeps a config file published before unless you pass
`--force`; the panel's files are always brought up to date. Run in a
terminal, it offers to run the migrations and to create the first panel
account.

## Migrations

The migrations are not published: `php artisan migrate` runs them from
the package, so after upgrading Shieldon, `php artisan migrate` is all it
takes to bring its new tables and columns.

To change a migration, publish them before the first `migrate`:

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

Each one published runs instead of the package's. Copies published after
the first `migrate` carry new timestamps and would create the tables
again. `shieldon.database.migrations` set to `false` leaves them out of
`migrate` altogether, for an app that runs its own.

The tables are named in `shieldon.database.tables`, and
`shieldon.database.connection` (`SHIELDON_DB_CONNECTION`) picks a
connection other than the default. The migration creates the tables
under the names set when it runs: after changing a name, rename the
table or roll the migration back and run it again.

> **Run the migration before you enable the middleware.** The default
> stages read Shieldon's rules table on every request, and every request
> needs its settings. Until the tables exist, and whenever the database is
> down, requests through the middleware fail with an error instead of going
> through unchecked: the firewall fails closed. `php artisan shieldon:doctor`
> checks the tables, the settings, the stages, the counter store, the
> CAPTCHA driver and the panel; the panel's
> [System page](admin-panel.md#system-page) runs the same checks.

## Protect your routes

Protect your routes with the `shieldon` middleware. For the whole site,
append it to the `web` group in `bootstrap/app.php`, after the session
middleware (the session filters need it):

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

Appending it to the `web` group leaves `routes/api.php` out, which is
what API clients need if you turn on the
[JavaScript cookie](javascript-cookie.md). Two parts of Shieldon run
outside this middleware on their own: the [honeypot](honeypot.md)'s trap
routes, and the global `CatchProbes` middleware that lets the
[scanner probes](scanner-probes.md#reaching-the-probes-no-route-answers)
stage see paths no route answers.

`SHIELDON_ENABLED=false` (`shieldon.enabled`) turns the firewall off
without removing the middleware.

## Behind a CDN or a load balancer

Behind a CDN or a load balancer, the connection comes from the proxy, not
the visitor. Until Shieldon is told, every visitor has the proxy's
address: they all share one set of counters, a few busy minutes
challenge everyone, and a ban falls on the proxy, and with it on every
visitor. Set this up before you enable the middleware:

- **Behind an edge** (Cloudflare, Amazon CloudFront, Google's load
  balancer, Azure Front Door), name it in `.env`:

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  Shieldon then reads the client's address from the edge's header, and
  only when the connection comes from the edge's published ranges. The
  preset is Shieldon's own: for `Request::ip()` elsewhere in your app,
  set Laravel's `TrustProxies` too. See
  [The real client IP behind an edge](edge-firewalls.md#the-real-client-ip-behind-an-edge).
- **Behind a load balancer or a reverse proxy of your own**, configure
  Laravel's `TrustProxies` with its addresses; Shieldon reads
  `Request::ip()`. With an edge in front of it as well, see
  [Running on several servers](several-servers.md#trusted-proxies-behind-a-load-balancer-and-an-edge).

`php artisan shieldon:doctor` checks the preset and how old its ranges
are.

## Run a queue worker

Blocked requests are logged and notifications sent by queued jobs, never
while the visitor waits, so run a queue worker:

```bash
php artisan queue:work
```

On the `sync` connection the work happens during the request after all.
`shieldon.logs.queue` and `shieldon.notifications.queue` pick the
connection and queue (`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`).
During an attack that is one job per blocked request: give it a queue of
its own if your other jobs must not wait behind it.

## Schedule the clean-up

Schedule `shieldon:prune` in `routes/console.php`. It deletes expired
rules, old logs, old audit log entries and old requests for approval:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

`onOneServer()` matters once there are several servers; see
[Running on several servers](several-servers.md#scheduling).

## Create the first panel account

The first panel account is an Owner, and only Artisan can create it
(`shieldon:install` offers to):

```bash
php artisan shieldon:admin create admin
```

Then sign in at `/shieldon/login`. See
[Panel accounts](panel-accounts.md) for the other accounts, roles and
two-factor authentication, or for letting your app's own users in
instead.

## Check the setup

```bash
php artisan shieldon:doctor
```

The doctor checks the tables, the settings, the stages, the counter
store, the CAPTCHA driver, the alerts, the edge firewalls and the panel,
and warns about anything that only works on one server. `--edge` also
asks each edge firewall for its list. The panel's
[System page](admin-panel.md#system-page) runs the same checks.

## After updating Shieldon (3.x)

After `composer update`:

1. Run `php artisan migrate` for the new tables and columns.
2. Republish the panel's built files (the panel says when they are out of
   date):

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` does the same.
3. With cached routes or configuration, cache them again
   (`php artisan optimize`).

To move a 2.x site, see [UPGRADE.md](../../UPGRADE.md).

## See also

- [How it works](how-it-works.md): what the middleware does with each
  request.
- [Configuration](configuration.md): every section of
  `config/shieldon.php`.
- [Admin panel](admin-panel.md): what the panel shows.
