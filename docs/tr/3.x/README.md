# Shieldon 3.x dokümantasyonu

Birinci sınıf Laravel entegrasyonuna sahip PHP web uygulama güvenlik duvarı Shieldon 3.x'i kurmak, yapılandırmak ve çalıştırmak için rehberler. [Kurulum](installation.md) ve [Nasıl çalışır](how-it-works.md) ile başlayın; diğerleri herhangi bir sırayla okunabilir. Projenin ana sayfası [README](../../../README.md) dosyasıdır.

Aşağıdaki rehberler Shieldon'u kuran ve çalıştıran kişiler içindir; dosya adları küçük harflidir. Katkıda bulunanlara yönelik tasarım belgeleri ayrı olarak [design/](#katkıda-bulunanlar-için) klasöründe büyük harfli adlarla yer alır. 400 satırdan uzun rehberler, bölümlerinin bir listesiyle başlar.

## Başlarken

| Belge | Kapsadığı konular |
|---|---|
| [Kurulum](installation.md) | Gereksinimler, paket, migration'lar, middleware, CDN veya yük dengeleyici arkasında istemci adresi, kuyruk çalışanı, zamanlanmış temizlik, ilk panel hesabı, Shieldon'u güncelleme (3.x). |
| [Nasıl çalışır](how-it-works.md) | Terimler, katmanlar, denetim hattı, kararlar, kurallar, filtreler ve yasaklamalar. |
| [Yapılandırma](configuration.md) | `config/shieldon.php` bölümleri, çalışma zamanı ayarları ve ziyaretçiye gösterilen sayfalar ile çevirileri. |

## Koruma

| Belge | Kapsadığı konular |
|---|---|
| [Kural bileşenleri](rule-components.md) | Panelde aşamaları sıralama ve açıp kapatma, sıralama denetimi, kod yazmadan bileşen oluşturma, bir isteği deneme. |
| [Honeypot](honeypot.md) | JavaScript'inizde gizlenen ve kendisini isteyen herkesi yasaklayan tuzak URL'ler. |
| [Tarayıcı yoklamaları](scanner-probes.md) | Zafiyet tarayıcılarının denediği yolları reddetme ve denemeye devam edenleri yasaklama. |
| [Başka siteler için yapılan istekleri yasaklama](cross-site-bans.md) | Bir tarayıcının başka bir site için yaptığı isteğin varsayılan olarak neden yasaklanmadığı ve onu yasaklayan anahtar. |
| [JavaScript çerezi](javascript-cookie.md) | JavaScript çalıştırmayan istemcileri doğrulama ve AJAX ile API istemcilerinin çalışmaya devam etmesini sağlama. |
| [CAPTCHA sürücüleri](captcha.md) | Görsel, iş kanıtı (proof of work), kaydırıcı bulmaca, reCAPTCHA ve Turnstile: her birinin neyi kanıtladığı ve maliyeti. |

## Operasyonlar

| Belge | Kapsadığı konular |
|---|---|
| [Uyarılar](alerts.md) | E-posta, Slack, Discord ve Telegram ile yasaklama uyarıları ve taşma koruması. |
| [Uç güvenlik duvarları](edge-firewalls.md) | Kalıcı yasaklamaları Cloudflare, AWS WAF, Google Cloud Armor veya Azure WAF'a gönderme ve bir uç arkasında istemcinin adresini okuma. |
| [fail2ban ile sunucuda engelleme](fail2ban.md) | Doğrudan erişilen tek bir sunucuda yasaklanan adresleri düşürme. |
| [Birden fazla sunucuda çalıştırma](several-servers.md) | Hangi durumun nerede tutulduğu ve her sunucunun neleri paylaşması gerektiği. |
| [Bilinen kısıtlamalar](known-limitations.md) | Bilinmesi gereken ödünleşimler. |

## Yönetim paneli ve otomasyon

| Belge | Kapsadığı konular |
|---|---|
| [Yönetim paneli](admin-panel.md) | Panelin sayfaları, denetim günlüğü, Sistem sayfası ve kendi logonuz. |
| [Panel hesapları](panel-accounts.md) | Hesaplar, roller ve izinler, iki faktörlü kimlik doğrulama ve bunun yerine uygulamanızın kendi kullanıcılarının giriş yapması. |
| [REST API](api.md) | API anahtarları, uç noktalar, hatalar, sınırlar ve OpenAPI belgesi. |
| [openapi.json](../../3.x/openapi.json) | REST API'nin bir testle kodla uyumlu tutulan OpenAPI 3.1 belgesi. |
| [Yapay zeka ajanları ve MCP](mcp.md) | MCP sunucusu, araçları, onaylar ve katı sınırlar ile bir istemci bağlama. |
| [Artisan komutları ve facade](artisan.md) | Tüm komutlar, `Shieldon` facade'ı ve olaylar. |

## Laravel dışında

| Belge | Kapsadığı konular |
|---|---|
| [Genişletme](extending.md) | Kendi aşamalarınız, CAPTCHA sürücüleriniz ve ayarlarınız. |
| [Laravel olmadan](without-laravel.md) | Saf PHP ve WordPress: ön denetleyici, honeypot, yoklamalar, uyarılar ve uç eşitleme. |

## Sürüm yükseltme

[UPGRADE.md](../../../UPGRADE.md), 2.x'ten bu yana nelerin değiştiğini ve bir 2.x kurulumunun nasıl taşınacağını listeler; [CHANGELOG.md](../../../CHANGELOG.md), her sürümdeki değişiklikleri listeler.

## Katkıda bulunanlar için

`design/` içindeki belgeler, kodun ve incelemelerin değerlendirildiği tasarım sözleşmeleridir. Kullanıcıların bunlara ihtiyacı yoktur.

| Belge | Kapsadığı konular |
|---|---|
| [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md) | Hedefler, katmanlar, istek akışı, örüntüler, dizin yapısı, güvenlik ve performans temel çizgileri, testler. |
| [EDGE.md](../../3.x/design/EDGE.md) | Uç güvenlik duvarı eşitlemesinin tasarımı ve her sürücünün sağlayıcısıyla nasıl iletişim kurduğu. |
| [ROADMAP.md](../../3.x/design/ROADMAP.md) | Her aşamada nelerin geliştirildiği ve sırada nelerin olduğu. |
