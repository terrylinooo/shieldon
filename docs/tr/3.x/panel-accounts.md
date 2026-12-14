# Panel hesapları

[Tüm belgeler](README.md)

Yönetim panelinin, uygulamanızın kullanıcılarından ayrı kendi hesapları vardır. Bu sayfada hesap oluşturma, oturum açma, roller ve izinler, iki faktörlü kimlik doğrulama, hassas değişikliklerden önce istenen doğrulama ve bunun yerine uygulamanızın kendi kullanıcılarını bir gate üzerinden nasıl içeri alacağınız anlatılır.

## Hesap oluşturma

Her hesabın bir kullanıcı adı, en az 12 karakterlik bir parolası (Laravel'in `Hash` sınıfıyla özetlenir), bir görünen adı, bir rolü ve bir izin kümesi vardır. İlk hesap bir Sahip hesabıdır ve yalnızca sunucuda oluşturulabilir:

```bash
php artisan shieldon:admin create admin            # asks for the password twice, hidden
printf '%s\n' "$PASSWORD" | php artisan shieldon:admin create admin --password-stdin
```

| `shieldon:admin` | |
|---|---|
| `create {username} [--name=] [--role=owner] [--password-stdin]` | Bir hesap oluşturur (`--role` ile `admin`, `operator` veya `viewer` belirtilmedikçe Sahip olur). |
| `password {username} [--password-stdin]` | Yeni bir parola belirler; hesabın tüm oturumları kapatılır. |
| `delete {username} [--force]` | Bir hesabı siler; son Sahip hesabı korunur. |
| `list` | Hesapları, rollerini, ikinci faktör durumlarını ve son oturum açma zamanlarını listeler. |
| `reset-2fa {username}` | Kayıp bir telefon durumunda hesabın ikinci faktörünü kapatır. |

Parolalar gizli bir istemden veya standart girdiden okunur; asla bir komut argümanından alınmaz, ekrana yazdırılmaz ve kayıtlara geçirilmez. İlk Sahip hesabından sonra, diğer hesapları Sahipler panelin Kullanıcılar sayfasından ekler.

## Oturum açma

![Oturum açma sayfası: beyaz bir kartın üzerinde Shieldon logosu, kullanıcı adı, parola ve Oturum aç düğmesi.](../../images/panel-login.png)

Oturum açma sayfası `{panel.path}/login` (`/shieldon/login`) adresindedir. Başarısız bir oturum açma denemesi, kullanıcı adının var olup olmadığına bakılmaksızın yalnızca kimlik bilgilerinin eşleşmediğini söyler; denemeler kullanıcı adı ve adres başına ve ayrıca adres başına sınırlandırılır. Oturum açıldığında oturuma yeni bir kimlik verilir, hesap Shieldon'un kendi oturum anahtarında tutulur (uygulamanızın `Auth` kullanıcısına dokunulmaz) ve `shieldon.panel.session_minutes` (30, `SHIELDON_PANEL_SESSION_MINUTES`) dakika hareketsizlikten sonra ya da parola değiştiğinde hemen sonlanır. Oturum kapatma işlemi bir POST isteğidir.

Başarılı veya başarısız her oturum açma işlemi [denetim kaydına](admin-panel.md) yazılır.

## Roller ve izinler

Her izin panelin bir alanındaki bir işlemdir: `dashboard`, `rules`, `logs`, `edge`, `edge_credentials`, `settings`, `components`, `users`, `api_keys`, `approvals`, `audit` ve `system`; işlemler ise `view`, `create`, `update`, `delete` ile `logs:export`, `edge:sync`, `edge:test` izinleridir. Bir rol kendi hazır ayarlarını işaretler; ancak bir Sahip hesabının tüm izinlere sahip olması ve `users` izinlerini yalnızca Sahiplerin tutması dışında, her kutu hesap başına düzenlenebilir kalır.

| Rol | Hazır ayar |
|---|---|
| Sahip | Her şey; hesapları yönetebilen tek roldür. |
| Yönetici | Hesaplar hariç her şey (Sistem sayfası ve denetim kaydı dahil). |
| Operatör | Kurallar, kayıtlar, uç güvenlik duvarları, API anahtarları ve onaylar; panoyu, ayarları, kural bileşenlerini ve kimlik bilgilerinin ayarlı olup olmadığını görür. |
| Görüntüleyici | Panoyu, kuralları, kayıtları, uç güvenlik duvarlarını, ayarları, kural bileşenlerini ve onayları ve kimlik bilgilerinin ayarlı olup olmadığını görür; hiçbir şeyi değiştirmez. |

Sunucu her API çağrısında izni kontrol eder; panel yalnızca bir hesabın kullanamayacağı öğeleri gizler. Uç kimlik bilgileri yalnızca yazılabilirdir: panel bir bilginin ayarlı olup olmadığını söyler, değerini asla göstermez. Son Sahip hesabı ne silinebilir ne de başka bir role atanabilir.

`audit:view` izni, `users:view` izni olmayan bir hesaba bile her hesabın rolünü, izinlerini ve oturum açma adreslerini gösterir (bkz. [Denetim kaydı](admin-panel.md)).

![Kullanıcılar sayfası: her kişinin rolünü, iki faktörlü kimlik doğrulama durumunu, son oturum açma zamanını ve işlemlerini gösteren hesaplar tablosu ile hangi rollerin iki faktörlü kimlik doğrulama kullanması gerektiğini seçen kart.](../../images/panel-users.png)

## İki faktörlü kimlik doğrulama

![Hesap sayfası: oturum açmış hesabın özeti, parola değiştirme formu ve geçerli durumu ile kurulum düğmesini gösteren iki faktörlü kimlik doğrulama kartı.](../../images/panel-account.png)

Hesap sayfasında her kişi kendi parolasını değiştirebilir ve ikinci bir faktör açabilir: sayfada çizilen bir QR koduyla kurulan, bir kimlik doğrulama uygulamasından alınan TOTP kodu (RFC 6238: 30 saniye, 6 hane) ve bir kez gösterilen 10 adet tek kullanımlık kurtarma kodu. Gizli anahtarlar uygulama anahtarınızla şifrelenir, kurtarma kodları özetlenmiş olarak saklanır ve her kod yalnızca bir kez kabul edilir.

Kullanıcılar sayfasında bir Sahip bazı roller için ikinci faktörü zorunlu kılabilir (bu hesaplar parolalarının hemen ardından kurulumu yapar) ve başka bir hesabın doğrulamasını sıfırlayabilir. `shieldon:admin reset-2fa` aynı işlemi sunucudan yapar.

## Hassas değişiklikleri onaylama

Hesapları veya izinleri, uç kimlik bilgilerini ve ikinci faktörleri değiştirme, API anahtarı oluşturma ve [güvenlik duvarını gevşeten denetim hattı değişikliği](rule-components.md) işlemleri, son parola (veya kod) girişinin üzerinden 15 dakikadan fazla süre geçmişse parolayı (veya bir kodu) yeniden ister. Verilene kadar sunucu 423 yanıtı döndürür. Bu kural Shieldon'un kendi hesapları için geçerlidir; gate modunda bu sorumluluk uygulamanızdadır (aşağıya bakın).

## Bunun yerine uygulamanızın kullanıcılarını kullanma

Tek oturum açma (SSO) için Shieldon'un kendi oturum açma sayfası ve hesapları olmadan, uygulamanızda oturum açmış kullanıcıları `viewShieldon` gate'i üzerinden içeri almak için `SHIELDON_PANEL_AUTH=gate` (`shieldon.panel.auth`) değerini ayarlayın. Siz bu gate'i tanımlayana kadar herkesi reddeder. Bir servis sağlayıcısının `boot()` metodunda tanımlayın:

```php
use Illuminate\Support\Facades\Gate;

Gate::define('viewShieldon', fn (User $user) => $user->is_admin);
```

Gate'in içeri aldığı kişi, hesaplarla ilgili olanlar dışındaki tüm izinlere sahip olur. İlgili izin için `shieldon:<area>:<action>` adında bir gate tanımlamadığınız sürece her izin verilir; yalnızca kendi gate'i tanımlı olan izinler o gate'e uyar:

```php
Gate::define('shieldon:rules:delete', fn (User $user) => $user->is_security_lead);
```

Gate modunda panel hassas bir değişiklikten önce parolayı yeniden istemez (ikinci faktör gibi sudo modu da uygulamanıza aittir). Bunu korumak için, bu izinleri uygulamanızın `password.confirm` rotası üzerinden yakın zamanda onaylanmış bir parola isteyen bir gate ile koruyun:

```php
Gate::define('shieldon:edge_credentials:update', fn (User $user) => $user->is_admin
    && time() - session('auth.password_confirmed_at', 0) < config('auth.password_timeout', 10800));
```

Oturum açmamış ziyaretçileri 403 yerine uygulamanın oturum açma sayfasına göndermek için yalnızca gate modunda `shieldon.panel.middleware` ayarına kendi kimlik doğrulama ara katmanınızı (`auth`) ekleyin; `shieldon` modunda bunu dışarıda bırakın, aksi halde uygulamanın oturum açma sayfası panelin kendi sayfasından önce gelir.

Hesap menüsü uygulamanın kullanıcısını adıyla (`name`, `username` veya `email`) gösterir ve yalnızca dil seçeneğini sunar: hesap, parola, ikinci faktör ve oturum kapatma uygulamanıza aittir ve panelin sonlandıracağı ayrı bir oturumu yoktur. Kullanıcılar ve Hesap sayfaları kapalıdır. API anahtarları, REST API, MCP sunucusu ve API belgeleri panelin kendi hesaplarına aittir; bu yüzden gate modunda bulunmazlar.

`php artisan shieldon:doctor` komutu modu kontrol eder, henüz Sahip hesabı yoksa uyarı verir ve gate modunda `viewShieldon` tanımlı değilse başarısız olur.

## Ayrıca bkz.

- [Yönetim paneli](admin-panel.md).
- [Artisan komutları](artisan.md): `shieldon:admin`.
