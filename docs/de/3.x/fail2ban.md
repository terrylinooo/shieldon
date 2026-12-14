# Auf dem Server mit fail2ban blockieren

[Gesamte Dokumentation](README.md)

Shieldon verändert die eigene Firewall des Servers (iptables, nftables)
nicht. Diese Seite zeigt, wie ein einzelner, für Besucher direkt
erreichbarer Server gesperrte Adressen dennoch verwerfen kann, noch bevor
sie PHP erreichen: Shieldon schreibt jede dauerhafte Sperre in ein Log,
und [fail2ban](https://github.com/fail2ban/fail2ban) liest es aus.

## Wann es sinnvoll ist

Das Ändern der Server-Firewall erfordert Root-Rechte, die PHP niemals
haben darf; und hinter einem CDN, einem Load Balancer oder einem
Reverse-Proxy sieht der Server nur die Adresse des Proxys, sodass eine
Sperre dort den Proxy und damit jeden Besucher blockieren würde. Nutzen
Sie hinter einer Edge stattdessen [Edge-Firewalls](edge-firewalls.md).

fail2ban läuft eigenständig als root und liest eine Logdatei. Schreiben
Sie eine Zeile pro dauerhafter Sperre in ein eigenes Log. Temporäre
Sperren bleiben bewusst außen vor: Das Lösen des CAPTCHAs hebt sie auf,
was bei einer verworfenen Verbindung niemals möglich wäre.

## Sperren in ein Log schreiben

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

In der Methode `boot()` eines Service-Providers:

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

`DesiredBlocklist::pushes()` ist dieselbe Prüfung, die auch die
[Edge-Synchronisierung](edge-firewalls.md) verwendet: Sie lässt manuelle
Sperren und von einer Stage angeforderte Sperren ohne Ablaufzeit durch
und ignoriert temporäre Sperren sowie befristete Stage-Sperren, wie etwa
die eintägigen Sperren von [Honeypot](honeypot.md) und
[Scanner-Probes](scanner-probes.md). Diese würden sonst für die
`bantime` von fail2ban (im Beispiel unten eine Woche) statt für einen Tag
bestehen bleiben. Eine eskalierte Sperre trifft als `BanEscalated` ein.

Jede Sperre schreibt eine Zeile wie
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## fail2ban konfigurieren

Auf dem Server `/etc/fail2ban/filter.d/shieldon.conf`:

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

und `/etc/fail2ban/jail.d/shieldon.local`:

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

- `logtimezone` muss der `timezone` Ihrer Anwendung entsprechen (UTC,
  sofern nicht geändert) – der Zeitzone, in der Laravel die Zeitstempel
  schreibt.
- `backend = auto` liest die Datei aus; auf Distributionen, auf denen
  `systemd` der Standard ist, sieht die Jail das Log ohne diese Angabe
  nicht.
- `maxretry = 1`: Eine Zeile bedeutet eine Sperre. `bantime` gehört
  fail2ban allein: Eine in Shieldon gesetzte Ablaufzeit wird nicht
  übernommen, und das Aufheben einer Sperre in Shieldon hebt sie in
  fail2ban nicht auf. Heben Sie sie auch dort auf:
  `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Tragen Sie Ihre eigenen Adressen sowie die Ihres Monitorings in
  `ignoreip` ein.
- Prüfen Sie den Filter mit
  `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` und
  die Konfiguration mit `sudo fail2ban-client --test`.

## Siehe auch

- [Edge-Firewalls](edge-firewalls.md): dieselben Sperren an ein CDN oder
  eine Cloud-WAF übertragen.
- [Artisan-Befehle und die Facade](artisan.md): die Ereignisse, die
  Shieldon auslöst.
