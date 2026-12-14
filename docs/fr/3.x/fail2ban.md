# Bloquer sur le serveur avec fail2ban

[Toute la documentation](README.md)

Shieldon ne modifie pas le pare-feu du serveur lui-même (iptables, nftables).
Cette page montre comment un serveur unique que les visiteurs atteignent
directement peut tout de même rejeter les adresses bannies avant qu'elles
n'atteignent PHP : Shieldon écrit chaque bannissement permanent dans un journal,
et [fail2ban](https://github.com/fail2ban/fail2ban) le lit.

## Quand l'utiliser

Modifier le pare-feu du serveur nécessite les droits root, que PHP ne doit
jamais posséder, et derrière un CDN, un répartiteur de charge ou un reverse
proxy, le serveur ne voit que l'adresse du proxy ; un bannissement à ce niveau
bloquerait donc le proxy, et avec lui tous les visiteurs. Derrière une
périphérie, utilisez plutôt [Pare-feux périphériques](edge-firewalls.md).

fail2ban s'exécute en tant que root de son côté et lit un journal. Écrivez une
ligne par bannissement permanent dans un journal dédié. Les bannissements
temporaires en sont exclus volontairement : résoudre le CAPTCHA les lève, ce
qu'une connexion rejetée ne permettrait jamais.

## Écrire les bannissements dans un journal

Dans `config/logging.php` :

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

Dans la méthode `boot()` d'un fournisseur de services :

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

`DesiredBlocklist::pushes()` est le test utilisé par la
[synchronisation périphérique](edge-firewalls.md) : il accepte les
bannissements manuels et les bannissements demandés par une étape sans
expiration, et exclut les bannissements temporaires ainsi que les bannissements
d'étape qui expirent d'eux-mêmes, comme la durée d'un jour du
[pot de miel](honeypot.md) et des [sondes de scanners](scanner-probes.md).
Ceux-ci dureraient sinon le `bantime` de fail2ban (une semaine ci-dessous) au
lieu d'un jour. Un bannissement escaladé arrive sous forme de `BanEscalated`.

Chaque bannissement écrit une ligne telle que
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## Configurer fail2ban

Sur le serveur, `/etc/fail2ban/filter.d/shieldon.conf` :

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

et `/etc/fail2ban/jail.d/shieldon.local` :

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

- `logtimezone` doit correspondre au `timezone` de votre application (UTC sauf
  modification), le fuseau dans lequel Laravel écrit les horodatages.
- `backend = auto` lit le fichier ; sur les distributions où la valeur par
  défaut est `systemd`, la prison (jail) ne voit jamais le journal sans cette
  directive.
- `maxretry = 1` : une ligne équivaut à un bannissement. `bantime` est propre à
  fail2ban : une expiration définie dans Shieldon n'est pas transmise, et
  lever un bannissement dans Shieldon ne le lève pas dans fail2ban. Levez-le
  aussi là-bas : `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Placez vos propres adresses et celles de votre supervision dans `ignoreip`.
- Vérifiez le filtre avec
  `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` et la
  configuration avec `sudo fail2ban-client --test`.

## Voir aussi

- [Pare-feux périphériques](edge-firewalls.md) : les mêmes bannissements
  poussés vers un CDN ou un WAF cloud.
- [Commandes Artisan et façade](artisan.md) : les événements émis par Shieldon.
