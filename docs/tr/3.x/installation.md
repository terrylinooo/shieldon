# Kurulum

[Tüm dokümantasyon](README.md)

Bu rehber Shieldon'u bir Laravel uygulamasına kurar: paket, tabloları, middleware, bir vekil sunucu (proxy) arkasında istemcinin adresi, kuyruk çalışanı, zamanlanmış temizlik ve ilk yönetim paneli hesabı. Çalıştırılacak denetimlerle ve Shieldon'u güncelledikten sonra yapılacaklarla sona erer. Laravel olmayan bir site için [Laravel olmadan](without-laravel.md) sayfasına bakın.

## Gereksinimler

- PHP 8.2 veya üzeri.
- Laravel 12 veya 13 (Laravel 13 için PHP 8.3 gerekir).
- Kayıtlı kurallar, günlükler ve ayarlar için bir veritabanı: MySQL, MariaDB, PostgreSQL veya SQLite.
- Sayaçlar için her çalışanın paylaştığı bir önbellek deposu (Redis, Memcached, database; tek sunucuda file). `array` deposu her istekten sonra her şeyi unutur, bu yüzden hiçbir sınır asla tetiklenmez.
- Varsayılan görsel CAPTCHA ve kaydırıcı bulmaca için GD eklentisi; iş kanıtı (proof-of-work) CAPTCHA'sı hiçbir şey gerektirmez; Google reCAPTCHA ve Cloudflare Turnstile ise kendi anahtarlarını gerektirir. Bkz. [CAPTCHA sürücüleri](captcha.md).

İsteğe bağlı:

- Yapay zeka ajanlarının kullandığı [MCP sunucusu](mcp.md) için [laravel/mcp](https://github.com/laravel/mcp) (`^1.4`).
- Bir hizmet hesabının anahtarıyla oturum açan Google Cloud Armor [uç güvenlik duvarı](edge-firewalls.md) için openssl eklentisi.

## Paketi kurun

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

`shieldon:install`, `config/shieldon.php` dosyasını ve yönetim panelinin derlenmiş dosyalarını yayınlar. `--force` geçmedikçe daha önce yayınlanmış bir yapılandırma dosyasını korur; panel dosyaları ise her zaman güncellenir. Bir terminalde çalıştırıldığında migration'ları çalıştırmayı ve ilk panel hesabını oluşturmayı teklif eder.

## Migration'lar

Migration'lar yayınlanmaz: `php artisan migrate` onları doğrudan paketten çalıştırır, bu nedenle Shieldon'u yükselttikten sonra yeni tablo ve sütunları eklemek için `php artisan migrate` çalıştırmak yeterlidir.

Bir migration'ı değiştirmek için ilk `migrate` işleminden önce onları yayınlayın:

```bash
php artisan vendor:publish --tag=shieldon-migrations
```

Yayınlanan her migration, pakettekinin yerine çalışır. İlk `migrate` işleminden sonra yayınlanan kopyalar yeni zaman damgaları taşır ve tabloları yeniden oluşturmaya çalışır. `shieldon.database.migrations` değerinin `false` yapılması, kendi migration'larını çalıştıran bir uygulama için onları `migrate` kapsamı dışında bırakır.

Tablolar `shieldon.database.tables` içinde adlandırılır ve `shieldon.database.connection` (`SHIELDON_DB_CONNECTION`) varsayılan dışındaki bir bağlantıyı seçer. Migration, tabloları çalıştığı sırada belirlenmiş olan adlarla oluşturur: bir adı değiştirdikten sonra tabloyu yeniden adlandırın veya migration'ı geri alıp yeniden çalıştırın.

> **Middleware'i etkinleştirmeden önce migration'ı çalıştırın.** Varsayılan aşamalar her istekte Shieldon'un kurallar tablosunu okur ve her istek ayarlarına ihtiyaç duyar. Tablolar var olana kadar ve veritabanı her devre dışı kaldığında, middleware üzerinden geçen istekler denetlenmeden geçmek yerine bir hatayla başarısız olur: güvenlik duvarı kapalı (fail-closed) davranır. `php artisan shieldon:doctor` tabloları, ayarları, aşamaları, sayaç deposunu, CAPTCHA sürücüsünü ve paneli denetler; panelin [Sistem sayfası](admin-panel.md) da aynı denetimleri çalıştırır.

## Rotalarınızı koruyun

Rotalarınızı `shieldon` middleware'i ile koruyun. Tüm site için, `bootstrap/app.php` içinde oturum middleware'inden sonra `web` grubuna ekleyin (oturum filtreleri buna ihtiyaç duyar):

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

veya yalnızca belirli rotalarda kullanın:

```php
Route::middleware('shieldon')->group(function () {
    // ...
});
```

`web` grubuna eklemek `routes/api.php` dosyasını dışarıda bırakır; [JavaScript çerezini](javascript-cookie.md) açarsanız API istemcilerinin ihtiyaç duyduğu da budur. Shieldon'un iki parçası bu middleware'in dışında kendi başına çalışır: [honeypot](honeypot.md) tuzak rotaları ve [tarayıcı yoklamaları](scanner-probes.md) aşamasının hiçbir rotanın yanıtlamadığı yolları görmesini sağlayan global `CatchProbes` middleware'i.

`SHIELDON_ENABLED=false` (`shieldon.enabled`), middleware'i kaldırmadan güvenlik duvarını kapatır.

## Bir CDN veya yük dengeleyici arkasında

Bir CDN veya yük dengeleyici arkasında bağlantı ziyaretçiden değil vekil sunucudan gelir. Shieldon'a bildirilene kadar her ziyaretçi vekil sunucunun adresine sahip olur: hepsi tek bir sayaç kümesini paylaşır, birkaç yoğun dakika herkesi doğrulamaya düşürür ve bir yasaklama vekil sunucuya, dolayısıyla her ziyaretçiye uygulanır. Middleware'i etkinleştirmeden önce bunu yapılandırın:

- **Bir uç (edge) arkasında** (Cloudflare, Amazon CloudFront, Google yük dengeleyicisi, Azure Front Door), bunu `.env` içinde belirtin:

  ```bash
  SHIELDON_TRUSTED_PROXY_PRESET=cloudflare   # or aws, google, azure
  ```

  Shieldon bu durumda istemcinin adresini yalnızca bağlantı uç sağlayıcının yayınladığı IP aralıklarından geldiğinde ucun başlığından okur. Bu ön ayar Shieldon'un kendisine aittir: uygulamanızın başka yerlerindeki `Request::ip()` çağrıları için Laravel'in `TrustProxies` ayarını da yapılandırın. Bkz. [Uç güvenlik duvarları](edge-firewalls.md).
- **Kendi yük dengeleyiciniz veya ters vekil sunucunuz arkasında**, Laravel'in `TrustProxies` ayarını onun adresleriyle yapılandırın; Shieldon `Request::ip()` değerini okur. Önünde bir uç da varsa bkz. [Birden fazla sunucuda çalıştırma](several-servers.md).

`php artisan shieldon:doctor`, ön ayarı ve aralıklarının ne kadar eski olduğunu denetler.

## Bir kuyruk çalışanı çalıştırın

Engellenen istekler ziyaretçi beklerken değil, kuyruğa alınan işlerle günlüğe kaydedilir ve bildirimler gönderilir; bu nedenle bir kuyruk çalışanı çalıştırın:

```bash
php artisan queue:work
```

`sync` bağlantısında iş yine de istek sırasında gerçekleşir. `shieldon.logs.queue` ve `shieldon.notifications.queue` bağlantıyı ve kuyruğu seçer (`SHIELDON_QUEUE_CONNECTION`, `SHIELDON_QUEUE`). Bir saldırı sırasında engellenen her istek için bir iş oluşur: diğer işlerinizin bunun arkasında beklememesi için ona kendi kuyruğunu verin.

## Temizliği zamanlayın

`shieldon:prune` komutunu `routes/console.php` içinde zamanlayın. Süresi dolmuş kuralları, eski günlükleri, eski denetim günlüğü kayıtlarını ve eski onay isteklerini siler:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

Birden fazla sunucu olduğunda `onOneServer()` önem kazanır; bkz. [Birden fazla sunucuda çalıştırma](several-servers.md).

## İlk panel hesabını oluşturun

İlk panel hesabı bir Owner hesabıdır ve bunu yalnızca Artisan oluşturabilir (`shieldon:install` bunu yapmayı teklif eder):

```bash
php artisan shieldon:admin create admin
```

Ardından `/shieldon/login` adresinden oturum açın. Diğer hesaplar, roller ve iki faktörlü kimlik doğrulama ya da bunun yerine uygulamanızın kendi kullanıcılarının giriş yapması için bkz. [Panel hesapları](panel-accounts.md).

## Kurulumu denetleyin

```bash
php artisan shieldon:doctor
```

Doctor; tabloları, ayarları, aşamaları, sayaç deposunu, CAPTCHA sürücüsünü, uyarıları, uç güvenlik duvarlarını ve paneli denetler ve yalnızca tek sunucuda çalışan her şey hakkında uyarır. `--edge` seçeneği ayrıca her uç güvenlik duvarından listesini ister. Panelin [Sistem sayfası](admin-panel.md) da aynı denetimleri çalıştırır.

## Shieldon'u (3.x) güncelledikten sonra

`composer update` sonrasında:

1. Yeni tablolar ve sütunlar için `php artisan migrate` çalıştırın.
2. Panelin derlenmiş dosyalarını yeniden yayınlayın (panel güncelliğini yitirdiğinde bunu bildirir):

   ```bash
   php artisan vendor:publish --tag=shieldon-assets --force
   ```

   `php artisan shieldon:install` da aynı işlemi yapar.
3. Önbelleğe alınmış rotalar veya yapılandırma varsa bunları yeniden önbelleğe alın (`php artisan optimize`).

Bir 2.x sitesini taşımak için bkz. [UPGRADE.md](../../../UPGRADE.md).

## Ayrıca bkz.

- [Nasıl çalışır](how-it-works.md): middleware'in her istekle ne yaptığı.
- [Yapılandırma](configuration.md): `config/shieldon.php` dosyasının her bölümü.
- [Yönetim paneli](admin-panel.md): panelin neleri gösterdiği.
