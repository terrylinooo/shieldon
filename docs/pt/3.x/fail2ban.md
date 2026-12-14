# Bloqueando no servidor com fail2ban

[Toda a documentação](README.md)

O Shieldon não altera o próprio firewall do servidor (iptables, nftables).
Esta página mostra como um único servidor que os visitantes acessam
diretamente ainda pode descartar endereços banidos antes que cheguem ao
PHP: o Shieldon grava cada banimento permanente em um log, e o
[fail2ban](https://github.com/fail2ban/fail2ban) o lê.

## Quando usar

Alterar o firewall do servidor exige privilégios de root, que o PHP nunca
deve ter, e atrás de uma CDN, de um balanceador de carga ou de um proxy
reverso o servidor enxerga apenas o endereço do proxy, de modo que um
banimento ali bloquearia o proxy e, com ele, todos os visitantes. Atrás de
uma borda, use [Firewalls de borda](edge-firewalls.md).

O fail2ban roda como root por conta própria e lê um arquivo de log. Grave
uma linha por banimento permanente em um log exclusivo para ele.
Banimentos temporários ficam de fora de propósito: resolver o CAPTCHA os
remove, o que uma conexão descartada nunca permitiria.

## Gravando os banimentos em um log

Em `config/logging.php`:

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

No `boot()` de um service provider:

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

`DesiredBlocklist::pushes()` é a verificação que a
[sincronização de borda](edge-firewalls.md) usa: ela aprova banimentos
manuais e banimentos sem expiração solicitados por um estágio, e deixa de
fora banimentos temporários e banimentos de um estágio que expiram por
conta própria, como o de um dia do [honeypot](honeypot.md) e das
[sondas de scanner](scanner-probes.md). Caso contrário, esses durariam o
`bantime` do fail2ban (uma semana abaixo) em vez de um dia. Um banimento
escalonado chega como `BanEscalated`.

Cada banimento grava uma linha como
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## Configurando o fail2ban

No servidor, `/etc/fail2ban/filter.d/shieldon.conf`:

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

- `logtimezone` precisa ser o `timezone` da sua aplicação (UTC, a menos
  que você o tenha alterado), o fuso em que o Laravel grava os horários.
- `backend = auto` lê o arquivo; em distribuições onde o padrão é
  `systemd`, sem isso a jail nunca enxerga o log.
- `maxretry = 1`: uma linha equivale a um banimento. `bantime` pertence ao
  fail2ban: uma expiração definida no Shieldon não é repassada, e remover
  um banimento no Shieldon não o remove no fail2ban. Remova-o lá também:
  `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Coloque os seus próprios endereços e os do seu monitoramento em
  `ignoreip`.
- Verifique o filtro com
  `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` e a
  configuração com `sudo fail2ban-client --test`.

## Veja também

- [Firewalls de borda](edge-firewalls.md): os mesmos banimentos enviados
  para uma CDN ou um WAF na nuvem.
- [Comandos Artisan e a facade](artisan.md): os eventos que o Shieldon
  dispara.
