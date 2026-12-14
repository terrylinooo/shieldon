# Bloqueo en el servidor con fail2ban

[Toda la documentación](README.md)

Shieldon no modifica el cortafuegos propio del servidor (iptables,
nftables). Esta página muestra cómo un único servidor al que los
visitantes acceden directamente puede aun así descartar direcciones
bloqueadas antes de que lleguen a PHP: Shieldon escribe cada bloqueo
permanente en un registro, y [fail2ban](https://github.com/fail2ban/fail2ban)
lo lee.

## Cuándo usarlo

Modificar el cortafuegos del servidor requiere privilegios de root, que
PHP nunca debe tener, y detrás de una CDN, un balanceador de carga o un
proxy inverso el servidor solo ve la dirección del proxy, por lo que un
bloqueo allí bloquearía al proxy y, con él, a todos los visitantes. Detrás
de un perímetro, usa [Cortafuegos perimetrales](edge-firewalls.md) en su
lugar.

fail2ban se ejecuta como root por su cuenta y lee un registro. Escribe una
línea por cada bloqueo permanente en un registro dedicado. Los bloqueos
temporales se dejan fuera a propósito: resolver el CAPTCHA los levanta,
algo que una conexión descartada nunca podría hacer.

## Escribir los bloqueos en un registro

En `config/logging.php`:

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

En el `boot()` de un proveedor de servicios:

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

`DesiredBlocklist::pushes()` es la comprobación que utiliza la
[sincronización perimetral](edge-firewalls.md): deja pasar los bloqueos
manuales y los bloqueos sin caducidad solicitados por una etapa, y deja
fuera los bloqueos temporales y los bloqueos de una etapa que caducan por
sí solos, como el día de bloqueo del [honeypot](honeypot.md) y de las
[sondas de escáner](scanner-probes.md). De otro modo, estos últimos
durarían el `bantime` de fail2ban (una semana más abajo) en lugar de un
día. Un bloqueo escalado llega como `BanEscalated`.

Cada bloqueo escribe una línea como
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## Configurar fail2ban

En el servidor, `/etc/fail2ban/filter.d/shieldon.conf`:

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

y `/etc/fail2ban/jail.d/shieldon.local`:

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

- `logtimezone` debe ser la `timezone` de tu aplicación (UTC salvo que la
  hayas cambiado), la zona horaria en la que Laravel escribe las marcas de
  tiempo.
- `backend = auto` lee el archivo; en distribuciones donde el valor por
  defecto es `systemd`, sin él la jail nunca ve el registro.
- `maxretry = 1`: una línea equivale a un bloqueo. `bantime` es propio de
  fail2ban: una caducidad fijada en Shieldon no se transmite, y levantar un
  bloqueo en Shieldon no lo levanta en fail2ban. Levántalo allí también:
  `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Añade tus propias direcciones y las de tu sistema de monitorización en
  `ignoreip`.
- Comprueba el filtro con
  `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` y la
  configuración con `sudo fail2ban-client --test`.

## Véase también

- [Cortafuegos perimetrales](edge-firewalls.md): los mismos bloqueos
  enviados a una CDN o a un WAF en la nube.
- [Comandos de Artisan y la fachada](artisan.md): los eventos que
  despacha Shieldon.
