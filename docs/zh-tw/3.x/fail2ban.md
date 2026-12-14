# 使用 fail2ban 在伺服器上進行封鎖

[所有文件](README.md)

Shieldon 不會修改伺服器本身的防火牆（iptables、nftables）。本頁說明當訪客直接連線至單台伺服器時，如何在請求抵達 PHP 之前就將已封鎖的位址攔截下來：Shieldon 會將每筆永久封鎖寫入日誌檔，再由 [fail2ban](https://github.com/fail2ban/fail2ban) 讀取該日誌並執行封鎖。

## 適用時機

修改伺服器防火牆需要 root 權限，而 PHP 絕不應該擁有 root 權限；此外，在 CDN、負載平衡器或反向代理後方時，伺服器只會看到代理伺服器的位址，因此在伺服器防火牆封鎖會將整個代理連同所有訪客一併阻擋。位於邊緣服務後方時，請改用[邊緣防火牆](edge-firewalls.md)。

fail2ban 會自行以 root 權限執行並讀取日誌檔。請將每筆永久封鎖以單行格式寫入專用的日誌檔中。暫時封鎖會刻意排除在外：因為暫時封鎖可透過解開驗證碼解除，而被網路層直接丟棄連線的訪客將永遠無法看到驗證碼。

## 將封鎖記錄寫入日誌

在 `config/logging.php` 中新增通道：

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

在服務提供者的 `boot()` 方法中監聽事件：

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

`DesiredBlocklist::pushes()` 即為[邊緣同步](edge-firewalls.md)所使用的判斷函式：它會放行手動封鎖與未設到期時間的階段封鎖，並排除暫時封鎖及會自動過期的階段封鎖（例如[蜜罐](honeypot.md)與[掃描器探測](scanner-probes.md)預設為期一天的封鎖）。若未排除這些有限期封鎖，它們在 fail2ban 中會持續整個 `bantime`（下方範例為一週），而非原本的一天。由暫時封鎖升級而成的永久封鎖則會透過 `BanEscalated` 事件觸發。

每筆封鎖會寫入如下的一行紀錄：`[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`。

## 設定 fail2ban

在伺服器上建立 `/etc/fail2ban/filter.d/shieldon.conf`：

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

- `logtimezone` 必須與您應用程式的 `timezone` 一致（若未更改則為 UTC），也就是 Laravel 寫入日誌時間的時區。
- `backend = auto` 用於讀取檔案；在預設使用 `systemd` 的 Linux 發行版上，若未設定此項，jail 將永遠讀不到該日誌檔。
- `maxretry = 1`：只要出現一行即立即封鎖。`bantime` 由 fail2ban 自行控制：Shieldon 內設定的到期時間不會同步過去，而在 Shieldon 中解除封鎖也不會自動解除 fail2ban 的封鎖。請同時在 fail2ban 中手動解除：`sudo fail2ban-client set shieldon unbanip 203.0.113.7`。
- 請將您自己的位址與監控服務的位址加入 `ignoreip`。
- 使用 `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` 測試過濾規則，並使用 `sudo fail2ban-client --test` 檢查整體設定。

## 延伸閱讀

- [邊緣防火牆](edge-firewalls.md)：將相同的封鎖清單推送至 CDN 或雲端 WAF。
- [Artisan 指令與 Facade](artisan.md)：Shieldon 派發的各項事件。
