# Bloccare sul server con fail2ban

[Tutta la documentazione](README.md)

Shieldon non modifica il firewall del server stesso (iptables, nftables).
Questa pagina mostra come un singolo server raggiunto direttamente dai
visitatori possa comunque scartare gli indirizzi vietati prima che
arrivino a PHP: Shieldon scrive ogni ban permanente in un log e
[fail2ban](https://github.com/fail2ban/fail2ban) lo legge.

## Quando usarlo

Modificare il firewall del server richiede i privilegi di root, che PHP
non deve mai avere, e dietro una CDN, un load balancer o un reverse proxy
il server vede solo l'indirizzo del proxy, quindi un ban applicato lì
bloccherebbe il proxy e, con esso, ogni visitatore. Dietro un edge, usa
invece [Firewall edge](edge-firewalls.md).

fail2ban gira autonomamente come root e legge un log. Scrivi una riga
per ciascun ban permanente in un log dedicato. I ban temporanei vengono
esclusi di proposito: risolvere il CAPTCHA li rimuove, cosa che una
connessione scartata non potrebbe mai fare.

## Scrivere i ban in un log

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

Nel metodo `boot()` di un service provider:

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

`DesiredBlocklist::pushes()` è il controllo usato dalla
[sincronizzazione edge](edge-firewalls.md): lascia passare i ban manuali
e i ban richiesti da uno stage senza scadenza, ed esclude i ban temporanei
e i ban di uno stage che scadono da soli, come la durata di un giorno
dell'[honeypot](honeypot.md) e delle [sonde degli scanner](scanner-probes.md).
Altrimenti questi durerebbero quanto il `bantime` di fail2ban (una
settimana nell'esempio sotto) invece di un giorno. Un ban promosso tramite
escalation arriva come `BanEscalated`.

Ogni ban scrive una riga come
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## Configurare fail2ban

Sul server, `/etc/fail2ban/filter.d/shieldon.conf`:

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

e `/etc/fail2ban/jail.d/shieldon.local`:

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

- `logtimezone` deve corrispondere al `timezone` della tua app (UTC a
  meno che tu non l'abbia cambiato), il fuso orario usato da Laravel per
  scrivere gli orari.
- `backend = auto` legge il file; sulle distribuzioni in cui il valore
  predefinito è `systemd`, senza questa impostazione la jail non vede mai
  il log.
- `maxretry = 1`: una riga equivale a un ban. `bantime` è quello di
  fail2ban: un'eventuale scadenza impostata in Shieldon non viene
  propagata, e revocare un ban in Shieldon non lo revoca in fail2ban.
  Revocalo anche lì:
  `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Inserisci i tuoi indirizzi e quelli del monitoraggio in `ignoreip`.
- Verifica il filtro con
  `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` e la
  configurazione con `sudo fail2ban-client --test`.

## Vedi anche

- [Firewall edge](edge-firewalls.md): gli stessi ban inviati a una CDN o
  a un WAF cloud.
- [Comandi Artisan e facade](artisan.md): gli eventi emessi da Shieldon.
