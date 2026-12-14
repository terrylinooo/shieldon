# Birden fazla sunucuda çalıştırma

[Tüm dokümantasyon](README.md)

Shieldon, aşağıdaki durumu paylaştıkları sürece tek bir sunucuda olduğu
gibi bir yük dengeleyici arkasındaki birden fazla uygulama sunucusu, sanal
makine veya konteyner üzerinde de aynı şekilde çalışır. Bu sayfa hangi
durumun nerede tutulduğunu, nelerin paylaşılması gerektiğini,
paylaşılmadığında nelerin bozulduğunu ve kuyruk işçilerinin, zamanlayıcının
ve güvenilir vekil sunucuların sunucular arasında nasıl çalıştırılacağını
listeler.

Tek bir sunucu bunların hiçbirine ihtiyaç duymaz: varsayılanlar orada
çalışır ve `php artisan shieldon:doctor`, yalnızca ikinci bir sunucu
katıldığında bozulacak şeyler hakkında uyarı verir (hiçbir zaman hata
vermez).

## Kısaca

Bir yük dengeleyici arkasında her sunucu tek bir veritabanını, sayaçlar,
ayarlar önbelleği ve uç senkronizasyon kilidi için atomik kilitlere sahip
tek bir önbellek deposunu (`redis`, `memcached`, `database` veya `dynamodb`)
ve aynı `APP_KEY` değerini paylaşmalıdır. Aksi takdirde her sunucu kendi
başına sayım yapar ve isteklerini bunlar arasında dağıtan bir istemci
sınırların altından sıyrılır. Zamanlanmış komutları `->onOneServer()` ile
çalıştırın.

Ayarlar, ardışık düzen (pipeline) sırası ve panelde oluşturulan
bileşenler `settings.cache_store` içinde önbelleğe alınır ve
değiştiklerinde yenilenir: her sunucunun paylaştığı bir depoyla bir sonraki
istek değişikliği görür; sunucu başına bir önbellekle (`file`, `array`)
veya kademeli bir dağıtım hâlâ eski kodu çalıştırırken bir sunucu bir
`settings.cache_ttl` süresi kadar geride kalabilir.

## Hangi durum nerede tutulur?

| Durum | Nerede (Laravel) | Paylaşım yolu |
|---|---|---|
| Kurallar (yasaklamalar, izinler, geçici yasaklamalar ve kademeli yükseltme denemeleri) | veritabanı, `shieldon_rules` | veritabanı |
| Günlükler | veritabanı, `shieldon_logs` (kuyruklu bir iş tarafından yazılır) | veritabanı |
| Panelde düzenlenen ayarlar, ardışık düzen sırası ve anahtarlar | veritabanı, `shieldon_settings`, `shieldon.settings.cache_store` içinde önbelleğe alınır | veritabanı; değişikliklerin her sunucuya aynı anda ulaşması için önbellek deposu |
| Panelde oluşturulan bileşenler | veritabanı, `shieldon_components`, ayarlar gibi önbelleğe alınır | veritabanı; önbellek deposu |
| Panel hesapları, denetim günlüğü, API anahtarları, onay bekleyen istekler | veritabanı, `shieldon_users`, `shieldon_audit`, `shieldon_api_keys`, `shieldon_approvals` | veritabanı |
| Panel logosu, yenilenen uç aralıkları | veritabanı, `shieldon_files` (aralıklar ayarlar gibi önbelleğe alınır) | veritabanı |
| Uç senkronizasyon durumu (son çalıştırma, tutulan kayıtlar) | veritabanı, `shieldon_edge_syncs`, `shieldon_edge_entries` | veritabanı |
| Filtre sayaçları (sıklık, çerez, referer, çoklu oturum), yasaklama öncesi sayılan yoklamalar, oturum sınırı havuzları, kullanılmış CAPTCHA belirteçleri, slider hatalı deneme sınırı, güvenilir tarayıcıların arama bütçeleri, uyarı hız sınırı | önbellek deposu `shieldon.counters.cache_store` (`CounterStore`) | önbellek deposu |
| Güvenilir tarayıcı ve rDNS kuralları için DNS yanıtları | önbellek deposu `shieldon.dns.cache_store` | paylaşım gerekmez: sunucu başına bir önbellek yalnızca yeniden sorgu yapar |
| Uç senkronizasyon kilidi | önbellek deposu `shieldon.edge.lock_store` | önbellek deposu |
| Ardışık düzen değişiklikleri ve onay istekleri etrafındaki kilitler | önbellek deposu `shieldon.settings.cache_store` | önbellek deposu |
| Oturum kimliği (çoklu oturum ve oturum sınırı filtreleri buna göre sayar) | `APP_KEY` ile şifrelenmiş ziyaretçinin oturum çerezi; sayımlar sayaç deposundadır | her sunucuda aynı `APP_KEY` (herhangi bir oturum sürücüsü) |
| CAPTCHA belirteçleri | ziyaretçinin formu, `APP_KEY` (veya `SHIELDON_CAPTCHA_SECRET`) ile imzalanır | her sunucuda aynı anahtar |
| Slider arka planlarının ölçeklenmiş kopyaları | `shieldon.captcha.drivers.slider.cache_path`, her sunucunun kendi diskinde | paylaşım gerekmez: her sunucu bir resmi bir kez çözer |
| Honeypot tuzak dosyası | uygulamayla birlikte işlenen `shieldon.honeypot.file`; rotaları rota önbelleğinde | dağıtım: her sunucu aynı dosyayı alır ve onunla `route:cache` çalıştırır |

Panelin [Sistem sayfası](admin-panel.md), mevcut kurulum için bu tablonun
ilk satırlarını "Verilerin tutulduğu yer" altında gösterir: sayaçların ve
ayarların sürücüsüyle birlikte önbellek deposu, kuralların, günlüklerin ve
ayarların veritabanı bağlantısı ve tablosu ya da Shieldon'un deposunun
yerine bağlanan sınıf ve her birinin her sunucu tarafından paylaşılıp
paylaşılmadığı (`file` "yalnızca tek sunucu", `array` "hiçbir şey saymaz"
olarak işaretlenir). [REST API](api.md) bunu `GET /system` içinde `storage`
olarak sunar.

Görsel, iş kanıtı ve kaydırmalı bulmaca CAPTCHA'ları oturumda hiçbir şey
tutmaz: belirteçleri ziyaretçinin IP adresi için imzalanır ve sayaç
deposunda kullanılmış olarak işaretlenir; bu nedenle bir sunucunun verdiği
belirteç yalnızca her sunucu aynı `APP_KEY` değerine (veya
`shieldon.captcha.drivers` altındaki sürücünün `secret` ayarına) ve aynı
sayaç deposuna sahip olduğunda başka bir sunucu tarafından kabul edilir.
Slider'ın hatalı deneme sınırı ve belirteçleri de sayaç deposunda yaşar,
bu nedenle bunu paylaşan sunucular arasında çalışırlar. reCAPTCHA ve
Turnstile sağlayıcı üzerinden doğrulanır.

Bir CAPTCHA çizmek her doğrulama sayfasında CPU harcar; test konteynerinde
ölçülen değerler (PHP 8.4, coverage eklentisi olmadan): görsel CAPTCHA
için yaklaşık 1,0 ms, kaydırmalı bulmaca için yaklaşık 3,6 ms (iki görsel,
yaklaşık 30 KB boyutunda bir sayfa), maliyeti tarayıcıda olan iş kanıtı
için sıfır. Sitenin kendi slider arka planı sunucu başına bir kez çözülür
(12 MP bir PNG 95 ila 145 ms ve 83 MB alır), ardından ölçeklenmiş bir
kopya `slider.cache_path` (`storage/framework/cache/shieldon`, her
sunucunun kendi diskinde) dizininden okunur.
[CAPTCHA sürücüleri](captcha.md) sayfasına bakın.

## Neler paylaşılmalı?

- **Her sunucu için tek bir veritabanı** (varsayılan bağlantı veya
  `SHIELDON_DB_CONNECTION`). Migrasyonları bir kez çalıştırın.
- **Sayaçlar, ayarlar önbelleği ve uç senkronizasyon kilidi için atomik
  kilitlere sahip tek bir önbellek deposu**: `redis`, `memcached` veya
  `database` (ve `dynamodb`). Laravel'in
  [atomik kilitleri](https://laravel.com/docs/12.x/cache#atomic-locks) ve
  `onOneServer()`, her sunucunun aynı merkezi önbellek sunucusuyla
  konuşmasını gerektirir. `shieldon.counters.cache_store`,
  `shieldon.settings.cache_store` ve `shieldon.edge.lock_store`
  ayarlarını ona yönlendirin veya null bırakıp onu varsayılan depo
  (`CACHE_STORE`) yapın.
- **Her sunucuda aynı `APP_KEY`** (ve ayarlandığında
  `SHIELDON_CAPTCHA_SECRET`). Oturum filtreleri (`MultiSessionFilter`,
  `SessionLimitFilter`) hiçbir zaman oturumun içinde tutulan veriye göre
  değil, ziyaretçinin çerezindeki oturum kimliğine göre sayım yapar;
  Laravel ise o sunucunun oturum sürücüsünde ona ait veri olmasa bile
  çerezi çözen hangi sunucu olursa olsun çerezden geçerli bir kimliği
  korur. Dolayısıyla paylaşılan bir oturum sürücüsüne veya yapışkan
  oturumlara (sticky sessions) değil, paylaşılan sayaç deposuna ve tek bir
  `APP_KEY` değerine ihtiyaç duyarlar; uygulamanız kendi verileri için
  yine de paylaşılan bir oturum sürücüsü isteyebilir. Aynı anahtar panelde
  kaydedilen uç kimlik bilgilerini de çözer.

## Paylaşılmadığında neler bozulur?

- **Sayaçlar `file` (veya `array`) deposunda.** Her sunucu kendi başına
  sayar. İsteklerini N sunucuya dağıtan bir saldırgan, bir filtre devreye
  girmeden önce sınırın N katı istek gönderir; bir sunucuda zaten
  kullanılmış bir CAPTCHA belirteci başka bir sunucuda yeniden kabul
  edilir ve her sunucu kendi güvenilir tarayıcı arama bütçesini harcar.
  `array` daha da kötüdür: her istekten sonra unutur, bu nedenle tek bir
  sunucuda bile hiçbir şey devreye girmez.
- **Ayarlar `file` deposunda önbelleğe alınmış.** Panelde yapılan bir
  değişiklik onu işleyen sunucunun önbelleğine yazılır; diğerleri
  kayıtlarının süresi dolana kadar (`shieldon.settings.cache_ttl`,
  varsayılan olarak bir saat) eski ayarları tutar. Bunun yerine her
  istekte tabloyu okumak için `cache_ttl` değerini 0 yapın veya depoyu
  paylaşın. Ardışık düzen değişiklikleri ve onay istekleri etrafındaki
  kilitler yalnızca tek bir sunucuda tutulur.
- **Uç kilidi `file` veya `array` deposunda.** İki sunucu (veya `array`
  ile iki işlem) aynı anda senkronizasyon yapabilir. Senkronizasyon yine de
  sonuçta eşitlenir, ancak bazı sağlayıcılar eşzamanlı değişiklikleri
  reddeder (Cloudflare aynı anda tek bir toplu işleme izin verir; AWS WAF
  ve Azure bir kilit belirtecini kontrol eder).
- **Her sunucuda farklı bir `APP_KEY`.** Oturum çerezini çözemeyen bir
  sunucu yeni bir oturum başlatır; çoklu oturum filtresi bunu başka bir
  oturum, oturum sınırı ise başka bir koltuk olarak sayar: gerçek
  ziyaretçiler doğrulamaya tabi tutulur veya kuyruğa alınır. Bir sunucuda
  imzalanan bir CAPTCHA belirteci başka bir sunucuda reddedilir.

`php artisan shieldon:doctor` yukarıdaki her depo için uyarı verir; her
sunucunun aynı `APP_KEY` değerine sahip olup olmadığını ise göremez.

## Kuyruk işçileri

Günlükler, bildirimler ve yasaklama sonrası uç senkronizasyonu kuyruğa
alınan işlerdir. Aynı kuyruk bağlantısı (`redis`, `database`, `sqs`, ...)
üzerinde istediğiniz kadar sunucuda işçi çalıştırın: her iş, onu alan işçi
üzerinde bir kez çalışır. `SendAlertSummaries` ve `SyncEdgeFirewall`
işlerini paylaşılan sayaç ve kilit depolarında sahiplenir, böylece iki işçi
hiçbir zaman aynı özeti göndermez veya aynı anda senkronizasyon yapmaz.
`sync` bağlantısında iş, isteği alan sunucuda istek sırasında çalışır.

## Zamanlama

Laravel'in zamanlayıcısını (her dakika `php artisan schedule:run`) her
sunucuda veya tek bir sunucuda çalıştırın. Birden fazla sunucuda, paylaşılan
veritabanı veya bir sağlayıcı üzerinde işlem yapan görevleri küme başına
bir kez çalışacak şekilde işaretleyin.
[`onOneServer()`](https://laravel.com/docs/12.x/scheduling#running-tasks-on-one-server),
varsayılan önbellek deposunun her sunucu tarafından paylaşılan `database`,
`memcached`, `dynamodb` veya `redis` olmasını gerektirir (veya
`Schedule::useCache('redis')`):

```php
// routes/console.php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer();
```

- `shieldon:edge-sync` ayrıca uç kilidinin kendisini de alır, bu nedenle
  yine de başlayan ikinci bir çalıştırma atlanır (çıkış kodu 0);
  `onOneServer()` ise hiç başlamamasını sağlar.
- `shieldon:edge-ranges` aralıkları her sunucunun aynı kopyayı okuduğu
  veritabanında (`shieldon_files` tablosu) saklar, dolayısıyla bunları tek
  bir sunucunun yenilemesi yeterlidir. Ayarlar önbellek deposu
  paylaşılıyorsa her sunucu yenilemeyi hemen görür, aksi hâlde önbelleğe
  alınan kopyasının süresi dolduğunda (`cache_ttl`) görür; uzun ömürlü bir
  işçi (Octane) önbelleği en fazla dakikada bir kez yeniden okur. Yalnızca
  düz PHP için bir dosya yazan `--path` sunucu başınadır: bunu her
  sunucuda çalıştırın veya dizini paylaştıkları bir depolama alanına koyun.

## Bir yük dengeleyici ve bir uç arkasındaki güvenilir vekil sunucular

İstemcinin adresi her atlamadan sağ çıkmalıdır:

- **Yalnızca bir yük dengeleyici.** Laravel'in `TrustProxies` sınıfını yük
  dengeleyicinin adresleri veya alt ağı ile yapılandırın; Shieldon
  `Request::ip()` okur.
- **Bir yük dengeleyicinin önünde bir uç (Cloudflare, CloudFront, Google,
  Azure Front Door).** `SHIELDON_TRUSTED_PROXY_PRESET` ayarını uca göre
  yapın ve yük dengeleyicinin alt ağını `shieldon.trusted_proxies.proxies`
  içinde listeleyin: Shieldon bu durumda ucun aralıklarına ve yük
  dengeleyicinize güvenir ve `X-Forwarded-For` başlığını sağdan her
  ikisinin ötesine yürür. [Uç güvenlik duvarları](edge-firewalls.md)
  sayfasına bakın.
- Uygulamanın geri kalanı için de `TrustProxies` yapılandırmasını yapın ve
  sunuculara yalnızca yük dengeleyici üzerinden erişilebilir olmasını
  sağlayın; aksi hâlde bir istemci doğrudan bağlanıp başlıklarda istediği
  herhangi bir adresi bildirebilir.
- Sunucuların, yük dengeleyicinin ve NAT ağ geçidinin adreslerini
  `shieldon.edge.never_block` ve IP izin listesine ekleyin, böylece
  hiçbir zaman uca gönderilmez veya yasaklanmazlar.

## Laravel olmadan

Düz bir PHP sitesi için de aynı kurallar geçerlidir:

- Kuralları, günlükleri, ayarları ve uç senkronizasyon durumunu PDO
  depoları (`PdoRuleRepository`, `PdoLogRepository`,
  `PdoSettingsRepository`, `PdoEdgeStateRepository`) aracılığıyla tek bir
  veritabanında tutun.
- Sayaçları her sunucunun paylaştığı bir depoda tutun: aynı veritabanı
  üzerinde `PdoCounterStore` (atomik) veya Redis gibi paylaşılan bir
  PSR-16 önbelleği üzerinde `SimpleCacheCounterStore` (oku-sonra-yaz
  yüzünden yarışan istekler bir sayımı kaybedebilir). Sunucu başına bir
  önbellek (APCu, dosyalar), yukarıdaki gibi her sunucuda ayrı ayrı sayar.
- `ImageCaptcha`, `ProofOfWorkCaptcha` veya `SliderCaptcha` sınıflarına
  her sunucuda aynı gizli anahtarı verin.
- `EdgeSync` ve `PruneExpired` işlemlerini tek bir sunucuda cron'dan
  çalıştırın veya bunların etrafında kendi kilidinizi tutun.
- `EdgeRanges::load($edge, $directory)` yerel diskteki dosyaları okur:
  bunları her sunucuda yenileyin (`EdgeRanges::write()`) veya dizini
  paylaşılan depolamada tutun. `EdgeRanges::toArray()` ve `fromArray()`,
  bunun yerine yenilenen aralıkları kendi deponuzda tutmanıza olanak tanır.

## Ayrıca bakınız

- [Kurulum](installation.md).
- [Laravel olmadan](without-laravel.md).
