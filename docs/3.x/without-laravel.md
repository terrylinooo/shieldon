# Without Laravel

[All documentation](README.md)

`Shieldon\Core` needs only PHP and PSR interfaces, so Shieldon also runs
in WordPress or any PHP application. You build the stages, the stores and
the `Firewall` yourself, then act on the verdict. This page shows a plain
PHP front controller, then adds the honeypot, the scanner probes, ban
alerts, the edge firewall sync and the real client IP behind an edge, and
ends with notes for WordPress.

- [A front controller](#a-front-controller)
- [Honeypot](#honeypot)
- [Scanner probes](#scanner-probes)
- [Alerts](#alerts)
- [Edge firewall](#edge-firewall)
- [WordPress](#wordpress)

## A front controller

A plain PHP front controller with the stores in SQLite:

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

### Notes

- The PDO stores work with MySQL, MariaDB, PostgreSQL and SQLite; the
  connection must throw on errors (the default since PHP 8). The table
  prefix is the second argument of `Database` (`shieldon_` by default).
- With a PSR-16 cache, use `SimpleCacheCounterStore` for the counters
  instead. `VisitorFactory::fromServerRequest()` builds the visitor from a
  PSR-7 request, and `Psr18FormPoster` lets reCAPTCHA and Turnstile verify
  through any PSR-18 client.
- Pass a PSR-14 event dispatcher to `Firewall` and the actions to log
  blocked visitors or send alerts (see [Alerts](#alerts)). `Shieldon\Core\Dispatch\EventDispatcher`
  is a minimal one if your platform has none. The stores in
  `Shieldon\Core\Storage` include `PdoLogRepository` for the logs.
- Schedule `PruneExpired` (expired rules and old logs) and
  `PdoCounterStore::prune()` (expired counters) instead of running them
  on requests, on one server.
- On several servers, share the database and the counter store; see
  [Running on several servers](several-servers.md#without-laravel).
- Test a verdict with `$verdict->isAllowed()`; see
  [Extending](extending.md#your-own-stage) for why.
- With the JavaScript cookie filter, print `$cookieFilter->script($nonce)`
  in your pages' `<head>`; see [The JavaScript cookie](javascript-cookie.md).

## Honeypot

Make the trap file once with `TrapGenerator` and save it
with `TrapFile`, put `HoneypotRule` in the pipeline below the IP rule and
the stored rules, and give the `Firewall` a `RequestedBans` to store the
bans the stage asks for (a named argument: it is the last one). Your
router must send each trap's path to the firewall (any method), and your
build must put the paths in your scripts (`TrapFile::load()?->traps`, a
list of `Trap` objects whose `path` is the URL; `null` when the file is
missing or unusable):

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

## Scanner probes

`DefaultCatalogue::groups()` is the shipped catalogue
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


## Alerts

Core sends ban alerts to a Slack or Discord webhook and to a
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
  uses (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`,
  `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`), so a configuration file
  can list them as strings.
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

### Sending alerts after the response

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

## Edge firewall

Permanent bans can be pushed to a Cloudflare IP list,
AWS WAF IP sets, Google Cloud Armor address groups or Azure WAF custom
rules (Front Door or Application Gateway), so those clients are dropped
at the edge before they reach your server. `EdgeSync` reconciles: each
run reads the list, compares it with the active permanent bans and
applies the difference, so lifted and expired bans leave the list, and a
failed run or a hand edit is put right by the next one. Give Shieldon a
list of its own, blocked by one WAF rule;
[Edge firewalls](edge-firewalls.md#providers) explains each provider's
setup, its settings keys (`aws_*`, `google_*`, `azure_*` next to the
`cloudflare_*` ones below), the least permissions to grant and the
limits, and [EDGE.md](design/EDGE.md) the design. No cloud SDK is needed.
Run it from cron, for example every five minutes, with the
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

- Only permanent bans are pushed: manual bans, escalated bans and bans a
  stage asked for without an expiry (`DesiredBlocklist::pushes()`);
  temporary bans stay with the firewall, whose CAPTCHA lifts them, and
  so do a stage's bans with an expiry, such as the honeypot's day.
  Private, loopback, documentation and other special-purpose addresses
  are never pushed, nor anything in `neverBlock` or `allowed`; pass
  `isTrustedBot: $trustedBotRule->isVerified(...)` to keep trusted
  crawlers off the list too.
- `run()` never throws: each provider's result says what changed and,
  on failure, why, with the credentials redacted. Nothing here runs on the
  request path, so an outage at the edge never slows your site.
- Run one sync at a time per list.

### The real client IP behind an edge

Behind an edge, build the visitor with
`VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (or
`Aws`, `Google`, `Azure`) instead of the trusted proxies above. It reads
the edge's header only when the connection comes from the edge's
published ranges or the proxies you list; see
[Edge firewalls](edge-firewalls.md#the-real-client-ip-behind-an-edge)
for each preset's header and ranges. The ranges ship with Shieldon. To
use fresher ones, pass `EdgeRanges::load($edge, $directory)` as its
`ranges`, read from refreshed files; `EdgeRanges::write()` writes one
(atomically), and so does
`php artisan shieldon:edge-ranges --path=<dir>` where Laravel is at
hand. Files are per server: refresh them on each, or keep the directory
on shared storage
([Running on several servers](several-servers.md#without-laravel)).

## WordPress

Run the same code from a must-use plugin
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

### Alert summaries from WP-Cron

Call `$alerts->flush()` from a WP-Cron event on a custom interval no
longer than the throttle window, with `$alerts` built by the same code as
on page views (the same store, `window`, `scope` and `kinds`). WP-Cron runs on page views, so on a quiet
site a summary can come late; one that waits longer than the throttle's
`lookback` (an hour by default) is dropped, so raise it, or run
`wp-cron.php` from the system's cron, if your site can go that long
without a visit.

## See also

- [How it works](how-it-works.md): the stages and verdicts.
- [Extending](extending.md): stages of your own.
- [Running on several servers](several-servers.md#without-laravel).
