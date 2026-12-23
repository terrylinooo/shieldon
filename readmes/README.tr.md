<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <a href="README.zh-cn.md">简体中文</a> ·
  <a href="README.ja.md">日本語</a> ·
  <a href="README.ko.md">한국어</a> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <strong>Türkçe</strong> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <a href="README.ar.md">العربية</a>
</p>

Birinci sınıf Laravel entegrasyonuna sahip, PHP için bir web uygulama güvenlik duvarı.

Shieldon, her isteği uygulamanızdan önce inceler. İstemediğiniz adresleri ve
tarayıcıları reddeder, arama motorlarını DNS üzerinden doğrular, her istemcinin
ne kadar hızlı ve olağan dışı gezindiğini sayar ve betik gibi görünenlere bir
CAPTCHA gösterir. Bunu çözen bir ziyaretçi gezinmeye devam eder; sürekli yük
bindiren bir betik ise kalıcı olarak engellenebilir. Yönetim paneli nelerin
engellendiğini gösterir ve kurallar ile sınırları yeni bir dağıtım (deploy)
yapmadan değiştirmenizi sağlar.

Karar mantığı hiçbir çerçeve (framework) bağımlılığı olmayan saf PHP'dir
(`Shieldon\Core`), dolayısıyla WordPress veya herhangi bir PHP uygulamasında da
çalışır. Laravel ise ara yazılım, yapılandırma, veritabanı geçişleri
(migrations), Artisan komutları, olaylar, bildirimler, kuyruklu günlükleme ve
yönetim paneli (`Shieldon\Laravel`) kazanır.

![Shieldon yönetim panelinin panosu: son 7 günde reddedilen, doğrulamaya yönlendirilen ve kuyruğa alınan istekler, günlük engellenen istekler, etkin kurallar ve kurulum durumu.](../docs/images/panel-dashboard.png)

## Nasıl savunma yapar

![Shieldon katmanları: istekler önce engellenmiş istemcileri düşüren uç engelleme listesinden (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF), ardından isteğe bağlı olarak fail2ban çalıştıran sunucu katmanından, sonra da PHP uygulamanızın güvenlik duvarı ara yazılımı ve denetim hattından geçerek izin ver, 403 reddet, CAPTCHA doğrulaması veya 503 kuyruk kararı döndürür; süresi dolan engellemeler uygulamada kalırken kalıcı engellemeler (yükseltme ile, varsayılan olarak kapalı) ve manuel engellemeler uca gönderilir ve fail2ban için bir günlüğe yazılır.](../docs/images/layers.svg)

Her istek, uygulamanızdaki aşamalardan oluşan bir hattan geçer. Kurallar isteğin
nasıl göründüğüne göre, filtreler ise istemcinin nasıl davrandığına göre karar
verir. Şüpheli bir istemci CAPTCHA ve geçici bir engelleme alır; devam edenler
kalıcı olarak engellenir ve kalıcı engellemeler uç güvenlik duvarınıza
gönderilerek istemci sunucuya ulaşmadan düşürülür. Önünde uç katmanı bulunmayan
tek bir sunucuda, bunun yerine [fail2ban](https://terrylinooo.github.io/shieldon/tr/3.x/fail2ban.html) bu
istemcileri sunucunun kendi güvenlik duvarında düşürebilir. Bkz.
[Nasıl çalışır](https://terrylinooo.github.io/shieldon/tr/3.x/how-it-works.html).

## Özellikler

- **[Kurallar](https://terrylinooo.github.io/shieldon/tr/3.x/how-it-works.html)**: IP izin ve engelleme
  listeleri, kayıtlı engellemeler, kullanıcı aracıları (user agent), üstbilgiler
  ve ters DNS.
- **[Güvenilir tarayıcılar](https://terrylinooo.github.io/shieldon/tr/3.x/how-it-works.html)**: Google, Bing ve
  diğerleri DNS ile doğrulanır; taklitçiler reddedilir.
- **[Davranış filtreleri](https://terrylinooo.github.io/shieldon/tr/3.x/how-it-works.html)**: istek hızları,
  bir JavaScript çerezi, yönlendiren (referer), istemci başına oturumlar ve
  çevrimiçi ziyaretçiler.
- **[CAPTCHA](https://terrylinooo.github.io/shieldon/tr/3.x/captcha.html)**: üçüncü taraf gerektirmeyen görsel,
  iş kanıtı (proof of work) veya kaydırmalı bulmaca ya da reCAPTCHA ve
  Turnstile.
- **[Bal Küpü (Honeypot)](https://terrylinooo.github.io/shieldon/tr/3.x/honeypot.html)**: JavaScript
  kodunuzun içine gizlenen tuzak URL'ler, bunları isteyen tarayıcıları
  engeller.
- **[Tarayıcı yoklamaları](https://terrylinooo.github.io/shieldon/tr/3.x/scanner-probes.html)**: `/.env`,
  `/wp-login.php` ve tarayıcıların denediği diğer yollar reddedilir; denemeye
  devam eden tarayıcı engellenir.
- **[Kural bileşenleri](https://terrylinooo.github.io/shieldon/tr/3.x/rule-components.html)**: panelde
  aşamaların sırasını değiştirin, açıp kapatın ve kendi kurallarınızı
  oluşturun.
- **[Uç güvenlik duvarları](https://terrylinooo.github.io/shieldon/tr/3.x/edge-firewalls.html)**: kalıcı
  engellemeler Cloudflare, AWS WAF, Google Cloud Armor veya Azure WAF'a
  gönderilir.
- **[Uyarılar](https://terrylinooo.github.io/shieldon/tr/3.x/alerts.html)**: taşma korumalı (flood
  protection) e-posta, Slack, Discord ve Telegram bildirimleri.
- **[Yönetim paneli](https://terrylinooo.github.io/shieldon/tr/3.x/admin-panel.html)**: pano, kurallar,
  günlükler, ayarlar, denetim günlüğü ve sistem durumu denetimi; ayrıca
  [hesaplar, roller ve iki faktörlü kimlik doğrulama](https://terrylinooo.github.io/shieldon/tr/3.x/panel-accounts.html).
- **[REST API](https://terrylinooo.github.io/shieldon/tr/3.x/api.html)** ve
  **[MCP sunucusu](https://terrylinooo.github.io/shieldon/tr/3.x/mcp.html)**: betikler ve yapay zeka ajanları
  API anahtarlarıyla, ajanlar için onaylar ve kesin sınırlar dahilinde çalışır.
- **[Birden fazla sunucu](https://terrylinooo.github.io/shieldon/tr/3.x/several-servers.html)**: paylaşılan
  depolar, tek bir zamanlanmış senkronizasyon, sunucuya özgü durum yok.
- **[Laravel olmadan](https://terrylinooo.github.io/shieldon/tr/3.x/without-laravel.html)**: aynı güvenlik
  duvarı saf PHP veya WordPress içinde.

## Gereksinimler

- PHP 8.2 veya üzeri.
- Laravel entegrasyonu için Laravel 12 veya 13 (Laravel 13 için PHP 8.3
  gerekir).
- Bir veritabanı (MySQL, MariaDB, PostgreSQL veya SQLite) ve sayaçlar için tüm
  çalışanların (worker) paylaştığı bir önbellek deposu (Redis, Memcached veya
  veritabanı; tek sunucuda dosya deposu).
- Varsayılan görsel CAPTCHA için GD eklentisi.

Ayrıntılar için [Kurulum](https://terrylinooo.github.io/shieldon/tr/3.x/installation.html) sayfasına bakın.

## Hızlı başlangıç

Paketi kurun, dosyalarını yayımlayın ve tablolarını oluşturun:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

Ara yazılımı etkinleştirmeden önce veritabanı geçişini çalıştırın: güvenlik
duvarı her istekte tablolarını okur ve bunlar olmadan kapalı (fail-closed)
davranır. Ardından `bootstrap/app.php` dosyasında ara yazılımı `web` grubuna
ekleyerek tüm siteyi koruyun:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

Bir CDN veya yük dengeleyici arkasındaysanız önce Shieldon'a bunu bildirin
(Cloudflare gibi bir uç katman için `SHIELDON_TRUSTED_PROXY_PRESET`, bir yük
dengeleyici için Laravel'in `TrustProxies` yapılandırması); aksi halde her
ziyaretçi proxy'nin adresi gibi görünür ve proxy'nin kendisi engellenir. Bkz.
[Kurulum](https://terrylinooo.github.io/shieldon/tr/3.x/installation.html).

Engellenen istekler kuyruklu işlerle günlüğe kaydedildiği için bir kuyruk
çalışanı çalıştırın:

```bash
php artisan queue:work
```

ve `routes/console.php` dosyasında temizliği zamanlayın:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

İlk yönetim paneli hesabını oluşturun, kurulumu doğrulayın ve
`/shieldon/login` adresinden oturum açın:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

[Kurulum](https://terrylinooo.github.io/shieldon/tr/3.x/installation.html) her adımı ayrıntılı olarak kapsar.

## Dokümantasyon

[Dokümantasyon dizini](https://terrylinooo.github.io/shieldon/tr/3.x/) her belgeyi açıklar ve katkıda
bulunacaklar için tasarım belgelerini listeler.

- **Başlarken:** [Kurulum](https://terrylinooo.github.io/shieldon/tr/3.x/installation.html),
  [Nasıl çalışır](https://terrylinooo.github.io/shieldon/tr/3.x/how-it-works.html),
  [Yapılandırma](https://terrylinooo.github.io/shieldon/tr/3.x/configuration.html).
- **Koruma:** [Kural bileşenleri](https://terrylinooo.github.io/shieldon/tr/3.x/rule-components.html),
  [Bal Küpü (Honeypot)](https://terrylinooo.github.io/shieldon/tr/3.x/honeypot.html),
  [Tarayıcı yoklamaları](https://terrylinooo.github.io/shieldon/tr/3.x/scanner-probes.html),
  [Başka sitelere yönelik istekleri engelleme](https://terrylinooo.github.io/shieldon/tr/3.x/cross-site-bans.html),
  [JavaScript çerezi](https://terrylinooo.github.io/shieldon/tr/3.x/javascript-cookie.html),
  [CAPTCHA sürücüleri](https://terrylinooo.github.io/shieldon/tr/3.x/captcha.html).
- **Operasyonlar:** [Uyarılar](https://terrylinooo.github.io/shieldon/tr/3.x/alerts.html),
  [Uç güvenlik duvarları](https://terrylinooo.github.io/shieldon/tr/3.x/edge-firewalls.html),
  [fail2ban ile sunucuda engelleme](https://terrylinooo.github.io/shieldon/tr/3.x/fail2ban.html),
  [Birden fazla sunucuda çalıştırma](https://terrylinooo.github.io/shieldon/tr/3.x/several-servers.html),
  [Bilinen sınırlamalar](https://terrylinooo.github.io/shieldon/tr/3.x/known-limitations.html).
- **Yönetim paneli ve otomasyon:** [Yönetim paneli](https://terrylinooo.github.io/shieldon/tr/3.x/admin-panel.html),
  [Panel hesapları](https://terrylinooo.github.io/shieldon/tr/3.x/panel-accounts.html),
  [REST API](https://terrylinooo.github.io/shieldon/tr/3.x/api.html),
  [Yapay zeka ajanları ve MCP](https://terrylinooo.github.io/shieldon/tr/3.x/mcp.html),
  [Artisan komutları ve facade](https://terrylinooo.github.io/shieldon/tr/3.x/artisan.html).
- **Laravel dışında:** [Genişletme](https://terrylinooo.github.io/shieldon/tr/3.x/extending.html),
  [Laravel olmadan](https://terrylinooo.github.io/shieldon/tr/3.x/without-laravel.html).

## 2.x'ten Yükseltme

3.0 baştan yazılmış yeni bir sürümdür. [UPGRADE.md](../UPGRADE.md) nelerin
değiştiğini ve `php artisan shieldon:migrate-config` ile başlayarak bir 2.x
kurulumunun nasıl taşınacağını listeler. [CHANGELOG.md](../CHANGELOG.md) sürüm
başına değişiklikleri listeler.

## Diğer diller için de mevcut

Shieldon'un çekirdeği üç farklı dile daha taşındı; her birinin kendi paketi, genel amaçlı middleware'i ve belgeleri var:

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [belgeler](https://terrylinooo.github.io/shieldon.py/tr/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [belgeler](https://terrylinooo.github.io/shieldon.js/tr/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [belgeler](https://terrylinooo.github.io/shieldon.go/tr/) (net/http)

## Yazar

**Terry Lin** tarafından oluşturuldu — [terryl.in](https://terryl.in) · [Blog (Türkçe)](https://terryl.in/tr/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com)

## Lisans

MIT
