# fail2ban ile sunucu üzerinde engelleme

[Tüm dokümantasyon](README.md)

Shieldon sunucunun kendi güvenlik duvarını (iptables, nftables)
değiştirmez. Bu sayfa, ziyaretçilerin doğrudan ulaştığı tek bir sunucunun
yasaklı adresleri daha PHP'ye ulaşmadan nasıl düşürebileceğini gösterir:
Shieldon her kalıcı yasaklamayı bir günlüğe yazar ve
[fail2ban](https://github.com/fail2ban/fail2ban) bu günlüğü okur.

## Ne zaman kullanılır?

Sunucunun güvenlik duvarını değiştirmek `root` yetkisi gerektirir ki PHP
hiçbir zaman bu yetkiye sahip olmamalıdır; ayrıca bir CDN, yük dengeleyici
veya ters vekil sunucu arkasında sunucu yalnızca vekil sunucunun adresini
görür, dolayısıyla orada yapılacak bir yasaklama vekil sunucuyu ve onunla
birlikte tüm ziyaretçileri engeller. Bir ucun arkasında bunun yerine
[Uç güvenlik duvarları](edge-firewalls.md) kullanın.

fail2ban kendi başına root olarak çalışır ve bir günlüğü okur. Kendi
günlük dosyasına her kalıcı yasaklama için bir satır yazın. Geçici
yasaklamalar bilerek dışarıda bırakılır: CAPTCHA'yı çözmek geçici
yasaklamaları kaldırır, ancak düşürülen bir bağlantı bunu hiçbir zaman
yapamaz.

## Yasaklamaları bir günlüğe yazma

`config/logging.php` dosyasında:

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

Bir servis sağlayıcının `boot()` yönteminde:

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

`DesiredBlocklist::pushes()`, [uç senkronizasyonunun](edge-firewalls.md)
kullandığı testtir: manuel yasaklamaları ve bir aşamanın son kullanma
süresi olmadan istediği yasaklamaları geçirir; geçici yasaklamaları ve
[honeypot](honeypot.md) ile [tarayıcı yoklamalarının](scanner-probes.md)
bir günü gibi kendi kendine süresi dolan aşama yasaklamalarını dışarıda
bırakır. Aksi takdirde bunlar bir gün yerine fail2ban'ın `bantime` süresi
(aşağıda bir hafta) kadar sürerdi. Kademeli yükseltilen bir yasaklama
`BanEscalated` olarak gelir.

Her yasaklama `[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`
gibi bir satır yazar.

## fail2ban'ı yapılandırma

Sunucuda `/etc/fail2ban/filter.d/shieldon.conf`:

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

ve `/etc/fail2ban/jail.d/shieldon.local`:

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

- `logtimezone`, Laravel'in zamanları yazdığı dilim olan uygulamanızın
  `timezone` değeri (değiştirmediyseniz `UTC`) olmalıdır.
- `backend = auto` dosyayı okur; varsayılanın `systemd` olduğu
  dağılımlarda bu olmadan jail günlüğü hiçbir zaman görmez.
- `maxretry = 1`: bir satır bir yasaklamadır. `bantime` fail2ban'ın kendi
  süresidir: Shieldon'da ayarlanan bir bitiş süresi buraya aktarılmaz ve
  Shieldon'da bir yasağı kaldırmak fail2ban'da kaldırmaz. Orada da
  kaldırın: `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- Kendi adreslerinizi ve izleme sistemlerinizin adreslerini `ignoreip`
  içine ekleyin.
- Filtreyi `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon`
  ile, yapılandırmayı ise `sudo fail2ban-client --test` ile doğrulayın.

## Ayrıca bakınız

- [Uç güvenlik duvarları](edge-firewalls.md): aynı yasaklamaların bir
  CDN'e veya bulut WAF'a gönderilmesi.
- [Artisan komutları ve facade](artisan.md): Shieldon'un gönderdiği
  olaylar.
