# Yönetim paneli

[Tüm belgeler](README.md)

Yönetim paneli, Shieldon'un neleri engellediğini gösterir ve yeni bir dağıtım yapmadan kuralları, sınırları ve uç güvenlik duvarlarını değiştirmenize olanak tanır. Bu sayfada önce panel sayfaları tanıtılır, ardından denetim kaydı, Sistem sayfası ve kendi logonuzu kullanma anlatılır. Oturum açma, hesaplar, roller ve iki faktörlü kimlik doğrulama [Panel hesapları](panel-accounts.md) sayfasında ele alınır.

## Panelin adresi

`shieldon.panel.domain` ile başka bir alan adı belirtilmediği sürece panel, uygulamanın kendi ana bilgisayarında `/shieldon` (`shieldon.panel.path`, `SHIELDON_PANEL_PATH`) adresinde çalışır. Hiçbir ortamda oturum açılmadan paneldeki hiçbir sayfa açılmaz.

- JSON API'si `shieldon.panel.middleware` (`web`) altında çalışır; bu nedenle oturumunuzu kullanır ve CSRF token'ını doğrular. Bu ara katman, `web` grubunun yaptığı gibi bir oturum başlatmalı ve CSRF token'ını kontrol etmelidir; token kontrolü olmazsa başka bir site sizin adınıza adresleri engelleyebilir.
- Her panel yanıtı, bir çerçeve (frame) içinde gösterilmeyi yasaklar (`X-Frame-Options` ve CSP `frame-ancestors`).
- `shieldon.panel.path` boş bırakılmamalıdır (aksi halde panel, uygulamanın ana sayfasını devralır); paneli kapatmak için `shieldon.panel.enabled` (`SHIELDON_PANEL_ENABLED`) değerini `false` yapın. Rotalar önbelleğe alınmışsa paneli açıp kapattıktan sonra `php artisan route:cache` komutunu yeniden çalıştırın.
- Panelin derlenmiş dosyaları `shieldon:install` tarafından yayımlanır; her yükseltmeden sonra bunları yeniden yayımlayın (bkz. [Kurulum](installation.md)).

Panel tek bir açık renk tasarıma sahiptir; karanlık moda ayarlı bir sistemde de açık renk kalır.

## Sayfalar

| Sayfa | İzin | Ne gösterir |
|---|---|---|
| Pano | `dashboard:view` | Son `panel.dashboard_days` gün içinde (7; 1 ile 90 arası) reddedilen, doğrulamaya yönlendirilen ve kuyruğa alınan istekler, günlük engellenen istekler, etkin kurallar, yapılandırma ve uç güvenlik duvarlarının son eşitlemesi. |
| Kurallar | `rules:view` | Kayıtlı izinler ve engeller ile her engelin uçtaki durumu; bunları ekleyin, değiştirin ve kaldırın. |
| Kayıtlar | `logs:view` | Güvenlik duvarının durdurduğu istekler; IP adresine, işleme, nedene ve zamana göre filtrelenebilir. |
| [Kural bileşenleri](rule-components.md) | `components:view` | Sırasıyla denetim aşamaları, bunların seçenekleri ve anahtarları, panelde oluşturulan bileşenler ve deneme çalıştırması. |
| [Uç güvenlik duvarları](edge-firewalls.md) | `edge:view` | Sağlayıcılar, ayarları ve son eşitlemeleri, her birinin tuttuğu adresler ve uç ağların IP aralıkları. |
| [Ayarlar](configuration.md) | `settings:view` | Çalışma zamanı ayarları ve kendi logonuz. |
| [Sistem](#sistem-sayfası) | `system:view` | Kurulumun nasıl yapılandırıldığı ve sağlıklı olup olmadığı. |
| [Kullanıcılar](panel-accounts.md) | `users:view` | Panelin hesapları, rolleri ve izinleri. |
| [Denetim kaydı](#denetim-kaydı) | `audit:view` | Kimin neyi değiştirdiği. |
| [Onaylar](mcp.md) | `approvals:view` | Yapay zekâ ajanlarının değiştirmek için onay istediği işlemler. |
| [API anahtarları](api.md) | `api_keys:view` | REST API ve MCP sunucusu için anahtarlar. |

![Shieldon yönetim panelinin Pano sayfası: son 7 günde reddedilen, doğrulamaya yönlendirilen ve kuyruğa alınan istekler, günlük engellenen istekler, etkin kurallar ve yapılandırma.](../../images/panel-dashboard.png)

![Kurallar sayfası: bir IP adresi için izin veya engel ekleme ve her engelin uçtaki durumunu gösteren kayıtlı kurallar.](../../images/panel-rules.png)

![Kayıtlar sayfası: IP adresine, işleme, nedene ve zamana göre filtreler ile güvenlik duvarının durdurduğu istekler.](../../images/panel-logs.png)

Sunucu her API çağrısında izni kontrol eder; panel yalnızca bir hesabın kullanamayacağı öğeleri gizler.

## Hesap menüsü

Oturum açtığınız hesap, menünün en altında yer alır; düğmesi şu öğeleri içeren bir menü açar: **Hesap** (parola ve iki faktörlü kimlik doğrulama), **API anahtarları** (`api_keys:view` izniyle), dil seçimi (English, 繁體中文, 简体中文, 日本語, 한국어, Français, Deutsch, Español, Português (Brasil), Italiano, Русский, Türkçe, Tiếng Việt, Bahasa Indonesia veya sağdan sola düzenle العربية; siz birini seçip bu tarayıcıda hatırlanana kadar uygulamanın yerel ayarını kullanır) ve **Oturumu kapat**. Sağ üstteki **API belgeleri** bağlantısı (`api_keys:view` izniyle) [REST API](api.md) ve [MCP](mcp.md) başvuru sayfasını açar.

Gate modunda menü, uygulamanın kullanıcısını gösterir ve yalnızca dil seçeneğini sunar; bkz. [Bunun yerine uygulamanızın kullanıcılarını kullanma](panel-accounts.md).

## Denetim kaydı

Panelde yapılan her değişiklik bir denetim kaydına (`shieldon_audit` tablosu) yazılır: kurallar, ayarlar ve uç kimlik bilgileri, kural bileşenleri ve denetim hattının sırası, uç engelleme listeleri ve aralıklar, istenen bir eşitleme, logo, hesaplar, roller ve izinler, iki faktörlü kimlik doğrulama zorunluluğu ile her kişinin kendi parolası ve ikinci faktörü. Bunların yanı sıra şunlar da kaydedilir:

- her oturum açma ve hassas bir değişikliğin onaylanması (kullanılan ikinci faktörle birlikte: bir uygulama kodu veya bir kurtarma kodu ve kaç adet kaldığı);
- her hatalı parola veya kod (denenen kullanıcı adıyla ve ikinci faktör kurulurken girilen yanlış kodla birlikte) ile her oturum kapatma;
- `shieldon:admin`, `shieldon:ban`, `shieldon:unban` ve `shieldon:pipeline --reset` komutlarının değiştirdikleri ("artisan" ve komutun adıyla);
- oluşturulan veya iptal edilen her API anahtarı, bir anahtarla yapılan her değişiklik ve reddedilen her anahtar (bkz. [REST API](api.md)) ile her onay isteği ve kararı (bkz. [Yapay zekâ ajanları ve MCP](mcp.md)).

Her kayıt kimin yaptığını (hesap, API anahtarı ve hesabı veya gate modunda uygulama kullanıcısının e-postası, adı ya da kimliği), ne yaptığını, işlemin hangi adres veya hesapla ilgili olduğunu, önceki ve sonraki değerleri ve isteğin geldiği adres ile tarayıcıyı içerir. Arkasında bir kişi olmayan değişiklikler (bir filtrenin koyduğu engel, uygulamanızın kodundan çağrılan facade, zamanlanmış komutlar) kaydedilmez.

Gizli bilgiler asla kaydedilmez: hiçbir parola, kod, TOTP gizli anahtarı veya kurtarma kodu yazılmaz; bir uç kimlik bilgisi ise yalnızca anahtar adıyla birlikte ayarlandı, temizlendi veya sıfırlandı olarak kaydedilir. Hesap adı kayda kopyalanır; böylece hesap silindikten sonra bile kayıtta okunabilir.

![Denetim kaydı sayfası: aktöre, alana, olaya ve zamana göre filtreler ile panel hesapları ve komut satırında shieldon:ban tarafından eklenen veya değiştirilen kurallar ve oturum açmalar, her birinin geldiği adres ve tarayıcıyla birlikte.](../../images/panel-audit.png)

Denetim kaydı sayfası (`audit:view` iznine sahip hesaplar: varsayılan olarak Sahipler ve Yöneticiler) kayıtları en yenisi en üstte olacak şekilde listeler; kime, alana, olaya ve zamana göre filtrelenebilir ve her satır açıldığında neyin değiştiğini gösterir. Kayıt, `users:view` izni olmayan hesapların Kullanıcılar sayfasında göremeyeceği ayrıntılar da dahil olmak üzere her hesabın rolünü, izinlerini ve kişilerin oturum açtığı adresleri içerir; bu nedenle `audit:view` iznini bunu göz önünde bulundurarak verin. Bir hesabı veya iki faktörlü doğrulama zorunluluğunu değişiklik yapmadan kaydetmek yeni bir kayıt eklemez. `shieldon:prune` komutu `shieldon.audit.retention_days` (365 gün; `null` tümünü saklar) veya `--audit-days` değerinden eski kayıtları siler.

## Sistem sayfası

Sistem sayfası (`system:view`: varsayılan olarak Sahipler ve Yöneticiler), `.env` dosyasını açmanıza veya `artisan` çalıştırmanıza gerek kalmadan kurulumun nasıl yapılandırıldığını ve sağlıklı olup olmadığını gösterir:

![Sistem sayfası: Shieldon, PHP ve Laravel sürümlerini, üretim ortamını, kapalı hata ayıklama modunu, uygulama anahtarı durumunu, panel yolunu, oturum açma modunu ve önbellek durumunu gösteren Kurulum kartı; yapılandırılabilir her ayar için ortam değişkeni ve yapılandırma anahtarıyla birlikte.](../../images/panel-system.png)

- **Kurulum:** Shieldon, PHP ve Laravel sürümleri, `APP_ENV`, hata ayıklama modu, `APP_KEY` değerinin ayarlı olup olmadığı, panelin yolu, alan adı ve oturum açma modu ile yapılandırmanın ve rotaların önbelleğe alınıp alınmadığı. Önbellekteyseler `.env` üzerindeki bir değişiklik yalnızca `php artisan config:cache` (veya `config:clear`) sonrasında, paneli, REST API'yi veya MCP sunucusunu açıp kapatmak ise yalnızca `php artisan route:cache` (veya `optimize`) sonrasında geçerli olur; sayfa bunu belirtir.
- **Özellikler:** Her anahtar, şu anki değeri ve onu ayarlayan ortam değişkeniyle birlikte gösterilir: güvenlik duvarı, kayıtlar ve saklama süresi, REST API, MCP sunucusu (`SHIELDON_MCP_ENABLED=false` ile kapalı olup olmadığı, `laravel/mcp` paketinin kurulu olup olmadığı, önbelleğe alınmış rotalarda eksik olup olmadığı, URL'si), CAPTCHA sürücüsü, güvenilir proxy ön ayarı, her uç güvenlik duvarı (kullanılmıyor, hazır veya ayarlar eksik) ve deneme modu, her uyarı kanalı, iki faktörlü doğrulama zorunluluğu, kuyruk ve önbellek depoları. Panelden kaydedilmiş bir değer bu şekilde işaretlenir ve değiştirildiği Ayarlar, Uç güvenlik duvarları veya Kullanıcılar sayfasına bağlantı içerir.
- **Verilerin tutulduğu yer:** Depolar ve tablolar ile her birinin tüm sunucular tarafından paylaşılıp paylaşılmadığı; bkz. [Birden fazla sunucuda çalıştırma](several-servers.md).
- **Ortam değişkenleri:** `config/shieldon.php` dosyasının okuduğu, dosyanın kendisinde bulunan (yayımlanmış kopyanız veya paketin kendi dosyası) her değişken, yapılandırma anahtarı ve yürürlükteki değeriyle birlikte listelenir.
- **Sağlık kontrolleri:** Sayfa her açıldığında çalıştırılan `shieldon:doctor` kontrolleri; `Sorun yok`, `Uyarı`, `Başarısız` veya `Atlandı` durumu ve ayrıntı satırıyla gösterilir. Ağ çağrısı yapmazlar; **Ağ kontrollerini çalıştır** (`edge:test` izniyle, dakikada en fazla üç kez) ayrıca `shieldon:doctor --edge` gibi her uç güvenlik duvarından listesini ister. Yürürlükteki denetim hattı ve Kural bileşenleri sayfasında değiştirilen aşamalar da listelenir.

Bu sayfa yalnızca okur. Bir kimlik bilgisi, `APP_KEY`, bir token, bir webhook URL'si, bir uyarı adresi veya içinde parola bulunan bir URL yalnızca "Ayarlı" veya "Ayarlı değil" olarak gösterilir; bir kontrolün dışarıdan aktardığı metin (bir istisna mesajı, bir sağlayıcı hatası) ise yapılandırmada tutulan gizli değerlerden ve Uç güvenlik duvarları sayfasından kaydedilen kimlik bilgilerinden arındırılır; böylece gizli bir bilgiyi alıntılayan sağlayıcı hatası `[hidden]` gösterir. Doctor'ın kendi metinlerine ve Shieldon'un uyumsuz bir ayar için verdiği (yalnızca `shieldon.*` anahtarını adlandıran ve asla kimlik bilgisi alıntılamayan) mesajlara dokunulmaz. [REST API](api.md) aynı raporu ağ kontrolleri olmadan `GET /system` uç noktasında sunar.

## Kendi logonuz

Sol üstteki Shieldon logosu, Ayarlar ekranından (`settings:update`) değiştirilebilir: en fazla 256 KB boyutunda bir PNG, JPEG, WebP veya SVG dosyası seçin, önizlemeyi kontrol edin ve kaydedin. "Varsayılan logoya dön", `config/shieldon.php` içinde ayarlı logoyu veya yoksa Shieldon logosunu geri getirir.

Logo `shieldon_files` tablosunda tutulur; bu nedenle tüm sunucular aynı logoyu gösterir. Sol üstte, menünün üzerinde ve üst çubuk yüksekliğinde kendi kutusunun içinde 40 piksel yüksekliğinde çizilir; sığacak şekilde ölçeklenir ve asla esnetilmez; alternatif metni uygulamanın adıdır (`app.name`). Vektör bir dosya olan Shieldon logosu da aynı kutuda çizilir ve kalkan ile fil simgesini içeren favicon ile birlikte panelin derlenmiş dosyalarıyla gelir.

Bunun yerine dağıtım sırasında bir logo ayarlamak için `shieldon.panel.logo` (veya `SHIELDON_PANEL_LOGO`) değerine bir URL ya da `public/` altında bir yol verin; panelden yüklenen bir logo buna baskın çıkar.

```php
'panel' => [
    // ...
    'logo' => 'images/acme-logo.svg',
],
```

Yüklemeler dosya adına veya tarayıcının gönderdiği türe göre değil, içeriklerine göre değerlendirilir ve başka hiçbir tür kabul edilmez. Betik, olay işleyicisi, bildirim veya gömülü belge içeren bir SVG de reddedilir ve logolar yalnızca SVG'nin betik çalıştıramayacağı `<img>` etiketi içinde gösterilir. Logo, kendi Content-Type başlığı, `X-Content-Type-Options: nosniff` ve korumalı bir Content-Security-Policy ile panelin kendi adresinden (`/shieldon/logo`) sunulur; bu yüzden kendi Content-Security-Policy kurallarınızda onun için yalnızca `img-src 'self'` yeterlidir; kaydetmeden önceki önizleme ise bir `blob:` URL'si kullanır.

## Ayrıca bkz.

- [Panel hesapları](panel-accounts.md): oturum açma, roller, iki faktörlü kimlik doğrulama ve gate modu.
- [REST API](api.md) ve [Yapay zekâ ajanları ve MCP](mcp.md): betikler ve ajanlar için panel işlemleri.
