# Blocking on the server with fail2ban

[All documentation](README.md)

Shieldon does not change the server's own firewall (iptables, nftables).
This page shows how a single server that visitors reach directly can still
drop banned addresses before they reach PHP: Shieldon writes each
permanent ban to a log, and [fail2ban](https://github.com/fail2ban/fail2ban)
reads it.

## When to use it

Changing the server's firewall needs root, which PHP must never have, and
behind a CDN, a load balancer or a reverse proxy the server only sees the
proxy's address, so a ban there would block the proxy, and with it every
visitor. Behind an edge, use [Edge firewalls](edge-firewalls.md) instead.

fail2ban runs as root on its own and reads a log. Write one line per
permanent ban to a log of its own. Temporary bans are left out on
purpose: solving the CAPTCHA lifts them, which a dropped connection never
could.

## Write the bans to a log

In `config/logging.php`:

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
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

Event::listen(function (IpBanned $event): void {
    if (DesiredBlocklist::pushes($event->rule)) {
        Log::channel('fail2ban')->notice('Shieldon ban '.$event->rule->ip);
    }
});

Event::listen(function (BanEscalated $event): void {
    Log::channel('fail2ban')->notice('Shieldon ban '.$event->visitor->ip);
});
```

`DesiredBlocklist::pushes()` is the test the
[edge sync](edge-firewalls.md#what-is-pushed) uses: it passes manual bans
and bans a stage asked for without an expiry, and leaves out temporary
bans and a stage's bans that expire on their own, such as the
[honeypot](honeypot.md)'s and the [scanner probes](scanner-probes.md)'
day. Those would otherwise last fail2ban's `bantime` (a week below)
instead of a day. An escalated ban comes as `BanEscalated`.

Each ban writes a line such as
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## Configure fail2ban

On the server, `/etc/fail2ban/filter.d/shieldon.conf`:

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

## See also

- [Edge firewalls](edge-firewalls.md): the same bans pushed to a CDN or a
  cloud WAF.
- [Artisan commands and the facade](artisan.md#events): the events
  Shieldon dispatches.
