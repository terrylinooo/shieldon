# 使用 fail2ban 在服务器上封禁

[全部文档](README.md)

Shieldon 不会修改服务器自身的防火墙（iptables、nftables）。本页介绍访客直连的单台服务器如何仍然能在请求到达 PHP 之前就丢弃已被封禁的地址：由 Shieldon 将每条永久封禁写入日志，再由 [fail2ban](https://github.com/fail2ban/fail2ban) 读取并执行拦截。

## 适用场景

修改服务器防火墙需要 root 权限，而 PHP 绝不应该拥有 root 权限；此外，在 CDN、负载均衡器或反向代理之后，服务器看到的只是代理的地址，在服务器上直接封禁会导致代理本身被拦截，从而波及所有正常访客。在边缘节点之后时，请改用[边缘防火墙](edge-firewalls.md)。

fail2ban 自身以 root 身份独立运行并读取日志文件。只需将每条永久封禁单行写入专用的日志即可。临时封禁被刻意排除在外：因为临时封禁可以通过完成验证码来解除，而一旦在网络层直接丢弃连接，访客就永远无法完成验证。

## 将封禁写入日志

在 `config/logging.php` 中：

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

在某个服务提供者的 `boot()` 方法中：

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

`DesiredBlocklist::pushes()` 与[边缘同步](edge-firewalls.md)使用相同的判定条件：它只放行手动封禁以及各阶段发起的无过期时间的永久封禁，排除临时封禁以及各阶段自带过期时间的封禁（例如[蜜罐](honeypot.md)和[扫描器探测](scanner-probes.md)为期一天的封禁）。否则，那些原本只封一天的地址在 fail2ban 中会持续整个 `bantime`（下文示例为一周）。从临时封禁升级而来的永久封禁会通过 `BanEscalated` 事件触发。

每次封禁会写入如下格式的一行日志：
`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`。

## 配置 fail2ban

在服务器上创建 `/etc/fail2ban/filter.d/shieldon.conf`：

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

以及 `/etc/fail2ban/jail.d/shieldon.local`：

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

- `logtimezone` 必须与应用的 `timezone` 一致（除非你修改过，否则默认为 UTC），即 Laravel 写入日志时间所用的时区。
- `backend = auto` 用于读取日志文件；在默认使用 `systemd` 后端的发行版上，缺少该配置会导致 jail 无法读取到该日志文件。
- `maxretry = 1`：一行日志即触发一次封禁。`bantime` 由 fail2ban 独立控制：在 Shieldon 中设置的过期时间不会传递给 fail2ban，在 Shieldon 中解除封禁也不会同步解除 fail2ban 的封禁。需要在 fail2ban 中一并解封：
  `sudo fail2ban-client set shieldon unbanip 203.0.113.7`。
- 请将你自己的 IP 以及监控服务的地址加入 `ignoreip`。
- 可通过 `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` 验证过滤器，并通过 `sudo fail2ban-client --test` 检查整体配置。

## 另请参阅

- [边缘防火墙](edge-firewalls.md)：将相同的封禁推送至 CDN 或云 WAF。
- [Artisan 命令与 Facade](artisan.md)：Shieldon 派发的事件列表。
