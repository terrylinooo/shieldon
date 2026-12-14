# Yapılandırma

[Tüm dokümantasyon](README.md)

Shieldon `config/shieldon.php` içinde yapılandırılır ve seçeneklerinin birçoğu çalışma zamanında yönetim panelinden de değiştirilebilir. Bu sayfa, dosyanın bölümlerini onları açıklayan sayfalarla eşler, panelin hangi seçenekleri değiştirebildiğini ve saklanan değerlerin nasıl önbelleğe alındığını anlatır ve ziyaretçiye gösterilen sayfalar ile çevirilerini kapsar.

## config/shieldon.php

Her şey `config/shieldon.php` içindedir ve bölüm bölüm belgelenmiştir (`php artisan shieldon:install` ile yayınlayın):

| Bölüm | İçeriği |
|---|---|
| `enabled` | Middleware'i kaldırmadan güvenlik duvarını kapatma (`SHIELDON_ENABLED`). |
| `stages` | Sırasıyla çalıştırılacak kurallar ve filtreler. Kendi sınıflarınızı ekleyin. Bkz. [Nasıl çalışır](how-it-works.md). |
| `rules`, `filters`, `ipv6_prefix` | Her aşamanın listeleri ve sınırları. |
| `bans` | Geçici yasaklama süresi ve yükseltme. Bkz. [Nasıl çalışır](how-it-works.md). |
| `honeypot`, `probes` | Honeypot'un tuzak dosyası ve yasaklaması; tarayıcı yoklamalarının kataloğu, grupları, kalıpları, istisnaları ve yasaklaması. Bkz. [Honeypot](honeypot.md) ve [Tarayıcı yoklamaları](scanner-probes.md). |
| `captcha` | CAPTCHA sürücüsü (`image`, `pow`, `slider`, `recaptcha`, `recaptcha_v3`, `turnstile`), anahtarları ve doğrulama rotası. Bkz. [CAPTCHA sürücüleri](captcha.md). |
| `pages` | Yanlışlıkla engellenen kişiler için iletişim bağlantısı; sayfaların nedeni gösterip göstermeyeceği. Bkz. [aşağıda](#sayfalar-ve-çeviriler). |
| `panel` | Yönetim panelinin yolu, alan adı, middleware'i, oturum açma modu, boşta kalma zaman aşımı, pano günleri ve logosu. Bkz. [Yönetim paneli](admin-panel.md) ve [Panel hesapları](panel-accounts.md). |
| `api`, `mcp` | REST API'nin anahtarları ve sınırları; MCP sunucusunun anahtarı ve onayları. Bkz. [REST API](api.md) ve [Yapay zeka ajanları ve MCP](mcp.md). |
| `settings` | Çalışma zamanı ayarlarının nasıl önbelleğe alındığı. Bkz. [aşağıda](#çalışma-zamanı-ayarları). |
| `logs`, `audit` | Günlük saklama süresi ve kuyruğu; denetim günlüğü saklama süresi. |
| `notifications` | Uyarıların nereye gideceği (e-posta, Slack, Discord, Telegram, herhangi bir bildirim kanalı) ve sıklığı. Bkz. [Uyarılar](alerts.md). |
| `edge`, `trusted_proxies` | Uç güvenlik duvarları ve kimlik bilgileri; bir ucun arkasında istemcinin adresini okuma. Bkz. [Uç güvenlik duvarları](edge-firewalls.md). |
| `database`, `counters`, `dns` | Bağlantı ve tablo adları ile sayaçlar ve DNS yanıtları için önbellek depoları. Bkz. [Birden fazla sunucuda çalıştırma](several-servers.md). |

Panelin [Sistem sayfası](admin-panel.md), dosyanın okuduğu her ortam değişkenini yapılandırma anahtarı ve geçerli değeriyle birlikte listeler.

## Çalışma zamanı ayarları

Birçok seçenek çalışma zamanında, yönetim panelinden veya `Shieldon::updateSettings()` ile de değiştirilebilir: kuralların listeleri, filtre sınırları ve pencereleri, yasaklamalar ve yükseltme, CAPTCHA sürücüsü, sayfa seçenekleri, günlük saklama süresi, bildirim olayları, honeypot ve tarayıcı yoklaması seçenekleri, denetim hattının sırası ve anahtarları ile uç güvenlik duvarları (`Shieldon\Core\Settings\SettingsSchema` anahtarları listeler). Saklanan bir değer, sıfırlanana kadar (panelde "Use config value") dosyadaki değerin yerini alır. Aşama listesi, bağlantılar ve rotalar yalnızca dosyadan okunur; uç güvenlik duvarlarınınkiler hariç tüm kimlik bilgileri de öyledir.

![Ayarlar sayfası: kendi logonuzu yükleme alanı ve CAPTCHA sürücüsü, günlük saklama, bildirim olayları ve ziyaretçi sayfaları için her biri kendi yapılandırma değerini gösteren çalışma zamanı ayarları.](../../images/panel-settings.png)

Bir aşamanın seçenekleri Ayarlar sayfası yerine [Kural bileşenleri](rule-components.md) sayfasındaki kartında yer alır; uç güvenlik duvarlarınınkiler ise [Uç güvenlik duvarları](edge-firewalls.md) sayfasındadır.

Saklanan ayarlar ayarlar tablosundan bir kez okunur ve `settings.cache_store` (varsayılan depo için `null`) içinde `settings.cache_ttl` saniye (bir saat; `0` her istekte tabloyu okur) boyunca önbelleğe alınır. Bir değişiklik yeni ayarları hemen önbelleğe yazar, bu nedenle depoyu paylaşan sunucular bunları bir sonraki isteklerinde görür; paylaşılmayan bir depoda (`file`) diğer sunucular değişikliği önbelleklerinin süresi dolduğunda görür. Octane altında bir çalışan, yeniden başlatılana kadar başladığı ayarları korur.

`shieldon` middleware'inden geçen her istek, aşamalar ne olursa olsun bu ayarlara ihtiyaç duyar: ayarlar tablosu var olana kadar veya önbelleğin süresi dolmuşken veritabanı devre dışı kaldığında, bu istekler denetlenmeden geçmek yerine başarısız olur; elle düzenlenmiş ve şemaya uymayan saklanmış bir değer de aynı sonucu doğurur. `enabled` değerini `false` yapmak, bunları okumadan Shieldon'u atlar.

## Sayfalar ve çeviriler

Doğrulama, red ve kuyruk sayfaları; İngilizce, Geleneksel Çince, Basitleştirilmiş Çince ve Japonca çevirileri bulunan Blade görünümleridir. Bunları değiştirmek için yayınlayın:

```bash
php artisan vendor:publish --tag=shieldon-views
php artisan vendor:publish --tag=shieldon-lang
```

Yayınlanan bir `layout.blade.php` dosyası `<style>` etiketi içinde `@stack('styles')` yönergesini korumalıdır: doğrulama sayfası bir sürücünün stillerini (kaydırıcı bulmacanın veya `HasStyles` arayüzünü uygulayan kendi sürücünüzün stillerini) oraya ekler. Kaydırıcı sürücüsünden önce yayınlanmış bir düzende bu eksiktir ve bulmaca stilsiz görünür; tekrar yayınlayın veya satırı ekleyin. Sürücü kaydırıcı olduğunda ve yayınlanmış bir düzende stack ya da yayınlanmış bir doğrulama görünümünde `@push('styles')` bloğu eksik olduğunda `php artisan shieldon:doctor` uyarır.

`pages.contact_url` (`SHIELDON_CONTACT_URL`), yanlışlıkla engellenen kişiler için bir bağlantı ekler: bir `http(s)` veya `mailto` URL'si ya da bir yol; bunun dışındaki değerler bırakılır ve günlüğe kaydedilir. `pages.show_reason`, sayfalara ve JSON yanıtlarına `minutely_limit` gibi neden kodunu ekler; bkz. [Nasıl çalışır](how-it-works.md).

## Ayrıca bkz.

- [Kurulum](installation.md).
- [Artisan komutları ve facade](artisan.md): `Shieldon::updateSettings()`.
- [Genişletme](extending.md): kendi ayarlarınız.
