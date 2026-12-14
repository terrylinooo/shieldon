# Блокировка на сервере с помощью fail2ban

[Вся документация](README.md)

Shieldon не изменяет собственный фаервол сервера (iptables, nftables). На этой
странице показано, как одиночный сервер, к которому посетители подключаются
напрямую, всё равно может отбрасывать заблокированные адреса до того, как они
дойдут до PHP: Shieldon записывает каждую постоянную блокировку в журнал, а
[fail2ban](https://github.com/fail2ban/fail2ban) считывает его.

## Когда это использовать

Для изменения фаервола сервера требуются права root, которых у PHP никогда не
должно быть, а за CDN, балансировщиком нагрузки или обратным прокси сервер
видит только адрес прокси, поэтому блокировка на сервере заблокировала бы сам
прокси и вместе с ним всех посетителей. За периферией используйте вместо этого
[Периферийные фаерволы](edge-firewalls.md).

fail2ban работает от имени root самостоятельно и читает файл журнала. Записывайте
по одной строке на каждую постоянную блокировку в отдельный журнал. Временные
блокировки намеренно не включаются: прохождение CAPTCHA снимает их, чего
сброшенное соединение никогда не позволило бы сделать.

## Запись блокировок в журнал

В `config/logging.php`:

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

В методе `boot()` сервис-провайдера:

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

`DesiredBlocklist::pushes()` — та же проверка, которую использует
[синхронизация с периферией](edge-firewalls.md): она пропускает ручные
блокировки и блокировки без срока действия, запрошенные этапом, и отсеивает
временные блокировки и блокировки этапов с собственным сроком истечения,
например суточную блокировку от [ловушки honeypot](honeypot.md) и
[проверок сканеров](scanner-probes.md). В противном случае они действовали бы
весь `bantime` fail2ban (неделю в примере ниже) вместо одних суток. Эскалированная
блокировка приходит как событие `BanEscalated`.

Каждая блокировка записывает строку вида
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## Настройка fail2ban

На сервере создайте `/etc/fail2ban/filter.d/shieldon.conf`:

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

и `/etc/fail2ban/jail.d/shieldon.local`:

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

- `logtimezone` должен совпадать с `timezone` вашего приложения (UTC, если вы
  его не меняли) — именно в этой зоне Laravel записывает метки времени.
- `backend = auto` заставляет читать файл; в дистрибутивах, где по умолчанию
  используется `systemd`, без этого параметра jail никогда не увидит журнал.
- `maxretry = 1`: одна строка — одна блокировка. `bantime` задаётся самим
  fail2ban: срок действия, установленный в Shieldon, сюда не передаётся, и
  снятие блокировки в Shieldon не снимает её в fail2ban. Снимите её и там:
  `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Добавьте свои адреса и адреса систем мониторинга в `ignoreip`.
- Проверьте фильтр командой
  `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` и
  конфигурацию командой `sudo fail2ban-client --test`.

## Смотрите также

- [Периферийные фаерволы](edge-firewalls.md): отправка тех же блокировок в CDN
  или облачный WAF.
- [Artisan-команды и фасад](artisan.md): события, которые отправляет Shieldon.
