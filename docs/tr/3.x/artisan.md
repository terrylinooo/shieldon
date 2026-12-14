# Artisan komutları ve facade

[Tüm belgeler](README.md)

Panelin yaptığı her şey sunucudan da yapılabilir. Bu sayfada Shieldon'un Artisan komutları, kendi kodunuz için `Shieldon` facade'ı ve Shieldon'un gönderdiği olaylar listelenir.

## Komutlar

| Komut | |
|---|---|
| `shieldon:install [--force]` | Yapılandırma ve panel dosyalarını yayımlar; veritabanı geçişlerini çalıştırmayı ve ilk Sahip hesabını oluşturmayı önerir. `--force` daha önce yayımlanmış bir yapılandırmanın üzerine yazar. |
| `shieldon:admin {task} [username]` | Panelin hesaplarını yönetir: `create`, `password`, `delete`, `list`, `reset-2fa`. Bkz. [Panel hesapları](panel-accounts.md). |
| `shieldon:doctor [--edge]` | Kurulumu denetler; `--edge` ayrıca her uç sağlayıcıdan listesini ister. Panelin Sistem sayfası aynı kontrolleri çalıştırır. |
| `shieldon:ban {ip} [--seconds=]` | Bir adresi kalıcı olarak veya bir süreliğine engeller. CAPTCHA bu engeli kaldıramaz. |
| `shieldon:unban {ip} [--keep-counters]` | Bir engeli kaldırır ve adresin sayımlarını sıfırlar (`--keep-counters` sayımları korur; böylece hala sınırın üzerinde olan bir istemci doğrulamaya yönlendirilmeye devam eder). |
| `shieldon:list [--type=] [--limit=] [--page=]` | Kayıtlı izinleri ve engelleri en yenisi en üstte olacak şekilde listeler (`--type`: `allow`, `deny` veya `temporary_deny`; sayfa başına 50 kayıt). |
| `shieldon:prune [--log-days=] [--audit-days=]` | Süresi dolmuş kuralları, eski kayıtları, eski denetim kaydı girdilerini ve eski onay isteklerini siler; günlük olarak zamanlayın. |
| `shieldon:migrate-config {path} [--dry-run]` | Bir 2.x `config.json` dosyasını ayarlara dönüştürür. Bkz. [UPGRADE.md](../../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | Bal küpünün tuzak dosyasını oluşturur, tuzaklarını listeler (`--json`: Vite olmayan bir derleme için yollar) veya hiçbir rotanın bunlardan birine yanıt vermediğini kontrol eder. Bkz. [Bal küpü](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | Yürürlükteki denetim sırasını ve Kural bileşenleri sayfasının değiştirdiği aşamaları yazdırır; `--reset` onay aldıktan sonra (`--force` uçbirim olmadan) bunları `shieldon.stages` değerine geri döndürür. Bkz. [Kural bileşenleri](rule-components.md). |
| `shieldon:alert-test` | Her uyarı kanalına bir test uyarısı gönderir ve her birini raporlar. Bkz. [Uyarılar](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | Kalıcı engelleri uç güvenlik duvarlarına gönderir; bunu zamanlayın. Bkz. [Uç güvenlik duvarları](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | Güvenilir proxy ön ayarı için uç ağın yayımlanmış aralıklarını tüm sunucuların okuduğu veritabanında yeniler; haftalık olarak zamanlayın. `--file` sağlayıcıdan indirilen bir dosyayı (Azure'un service tags dosyası) okur; `--path` ise sade PHP için bunun yerine bir dizine dosya yazar. |

`shieldon:admin`, `shieldon:ban`, `shieldon:unban` ve `shieldon:pipeline --reset` işlemleri [denetim kaydına](admin-panel.md) yazılır.

## Facade

Koddan aynı işlemler:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

Facade ayrıca `unban($ip, resetCounters: false)`, süresi dolan bir izin için `allow($ip, seconds: ...)`, `revokeAllow($ip)`, `resetCounters($ip)`, `settings()` (yürürlükteki ayarlar), anahtarları yapılandırmadaki değerine geri döndürmek için `updateSettings($values, forget: [...])` ve `prune($logDays)` yöntemlerine sahiptir.

`updateSettings()` ayarları `pipeline.*` anahtarları için [sıra kontrolü](rule-components.md) olmadan doğrudan yazar; sırayı panel ve `shieldon:pipeline` üzerinden yönetin.

## Olaylar

Her işlem Laravel'in olay dağıtıcısı üzerinden bir olay (`Shieldon\Core\Events\IpBanned`, `VisitorBlocked`, `BanEscalated`, `CaptchaPassed`, ...) gönderir; bu nedenle bunları diğer herhangi bir olay gibi dinleyebilirsiniz. [fail2ban](fail2ban.md), her kalıcı engeli günlüğe kaydeden bir dinleyici örneği gösterir. Bir ajanın onay isteği `Shieldon\Laravel\Events\ApprovalRequested` olayını gönderir.

## Ayrıca bkz.

- [Kurulum](installation.md): çalıştırılacak ve zamanlanacak komutlar.
- [Genişletme](extending.md).
