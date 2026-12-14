# Uç güvenlik duvarları

[Tüm dokümantasyon](README.md)

Kimin yasaklanacağına Shieldon karar verir; bir uç güvenlik duvarı
(Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) ise bu istemcileri
daha sunucuya ulaşmadan düşürebilir. Bu sayfada nelerin gönderildiği ve
nelerin hiçbir zaman gönderilmediği, Laravel'de ve panelin Uç güvenlik
duvarları sayfasında nasıl kurulacağı, her sağlayıcının kurulumu ile
sınırları ve bir uç arkasında istemcinin gerçek adresinin nasıl okunacağı
ele alınmaktadır. Laravel dışında kullanım için [Laravel olmadan](without-laravel.md)
sayfasına, senkronizasyonun tasarımı için [EDGE.md](../../3.x/design/EDGE.md)
belgesine bakın.

- [Gönderilenler](#gönderilenler)
- [Hiçbir zaman gönderilmeyenler](#hiçbir-zaman-gönderilmeyenler)
- [Senkronizasyon nasıl çalışır](#senkronizasyon-nasıl-çalışır)
- [Kurulum](#kurulum)
- [Uç güvenlik duvarları sayfası](#uç-güvenlik-duvarları-sayfası)
- [Sağlayıcılar](#sağlayıcılar)
- [Bir uç arkasındaki gerçek istemci IP adresi](#bir-uç-arkasındaki-gerçek-istemci-ip-adresi)

## Gönderilenler

- **Kalıcı yasaklamalar ve manuel yasaklamalar**: her manuel yasaklama
  (süreli veya süresiz), kalıcı hâle yükseltilmiş geçici yasaklamalar ve
  bir aşamanın süresiz olarak istediği yasaklamalar ([honeypot](honeypot.md)
  ve [tarayıcı yoklamaları](scanner-probes.md) gibi). Bir aşamanın son
  kullanma süresiyle istediği bir yasaklama gönderilmez: uç listede sürekli
  değişikliğe yol açar ve manuel yasaklamaları üst sınırın dışına itebilir.
- **Geçici yasaklamalar uygulamada kalır.** Güvenlik duvarı bu
  ziyaretçileri doğrulamaya tabi tutar ve CAPTCHA'yı çözmek yasağı kaldırır;
  uçta düşürülen bir istemci bunu hiçbir zaman yapamaz.
- **Önce manuel yasaklamalar, ardından en yeniler, üst sınıra kadar**
  (`SHIELDON_EDGE_MAX_ENTRIES`, 1.000); böylece otomatik yasaklamalar
  hiçbir zaman manuel bir yasaklamanın yerini almaz. Üst sınırın dışında
  kalan daha eski yasaklamalar güvenlik duvarında tutulur ve onları
  reddetmeye devam eder. Üst sınırı sağlayıcının limiti içinde tutun
  ([Sağlayıcılar](#sağlayıcılar) bölümüne bakın).

## Hiçbir zaman gönderilmeyenler

Bir kayıt, aşağıdakilerden herhangi biriyle ortak bir adrese sahipse hiçbir
zaman gönderilmez:

- özel amaçlı bir aralık: özel (private), geri döngü (loopback),
  bağlantı-yerel (link-local), CGNAT, dokümantasyon, kıyaslama
  (benchmarking), çoklu yayın (multicast) ve ayrılmış alan;
- `shieldon.edge.never_block`: sunucunun kendi adresleri, yük
  dengeleyicileri ve ofis gibi sizin listelediğiniz adresler ve aralıklar;
- yürürlükteki IP izin listesi (ayarlar ve yapılandırma);
- `TrustedBotRule` tarafından doğrulanan bir tarayıcı
  (`edge.skip_trusted_bots`, varsayılan olarak açık).

## Senkronizasyon nasıl çalışır

Her çalıştırmada sağlayıcının listesi okunur, orada olması gereken
yasaklamalarla karşılaştırılır ve aradaki fark uygulanır; böylece
kaldırılan ve süresi dolan yasaklamalar listeden çıkar ve başarısız bir
çalıştırma, sağlayıcıdaki bir kesinti veya elle yapılan bir değişiklik bir
sonraki çalıştırmada düzeltilir. Shieldon kendi koymadığı her kaydı siler,
bu nedenle **Shieldon'a kendi başına ait bir liste verin** ve bunu tek bir
WAF kuralıyla engelleyin. Çökmüş bir sağlayıcı hiçbir zaman bir isteği
yavaşlatmaz: buradaki hiçbir işlem istek yolu üzerinde çalışmaz. Hiçbir
bulut SDK'sına gerek yoktur.

## Kurulum

Sağlayıcıları panelin [Uç güvenlik duvarları sayfası](#uç-güvenlik-duvarları-sayfası)
üzerinden kurun (bir sağlayıcıyı açın, alanlarını doldurun, "Bağlantıyı
test et", "Şimdi senkronize et") ya da sağlayıcıları ve kimlik bilgilerini
`.env` dosyasında belirtin:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

Diğer sağlayıcıların anahtarları da aynı kalıbı izler
(`SHIELDON_EDGE_AWS_*`, `SHIELDON_EDGE_GOOGLE_*`, `SHIELDON_EDGE_AZURE_*`)
ve [Sağlayıcılar](#sağlayıcılar) başlığı altındaki alanlarla bire bir
eşleşir: `shieldon.edge.providers.aws.region`, `SHIELDON_EDGE_AWS_REGION`
olarak karşılık bulur. `config/shieldon.php` tüm anahtarları listeler.
Oluşturulamayan bir sağlayıcı, hatalı yapılandırma anahtarıyla birlikte
adlandırılır (`shieldon.edge.providers.cloudflare.list_id`) ve diğerleri
senkronize olmaya devam eder. `never_block` tekil adresleri ve CIDR
aralıklarını kabul eder.

Kurulumu doğrulayın, ardından bir senkronizasyonun neleri değiştireceğini
görün:

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

`--edge` hiçbir şeyi değiştirmeden kimlik bilgilerini ve izinleri kanıtlar;
doctor ayrıca listelenen her sağlayıcının oluşturulabildiğini, istisnaları,
üst sınırı, deneme çalıştırmasını (dry run), kuyruğu ve son çalıştırmayı
da kontrol eder.

Ardından senkronizasyonu tüm sunucularınız için tek bir kez zamanlayın:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

`onOneServer()`, her sunucunun paylaştığı bir varsayılan önbellek deposu
gerektirir; [Birden fazla sunucuda çalıştırma](several-servers.md) sayfasına
bakın.

### Senkronizasyon komutu ve kuyruklu senkronizasyon

- `php artisan shieldon:edge-sync [--dry-run]` listelenen her sağlayıcıyı
  uzlaştırır, sağlayıcı başına bir satır yazdırır (`+added -removed`,
  tutulanlar, dışarıda bırakılanlar, üst sınırın üstündekiler; `-v`
  değişiklikleri listeler) ve biri başarısız olduğunda `1` çıkış koduyla
  sonlanır.
- `edge.sync_on_change` ile (varsayılan olarak açık), kalıcı bir
  yasaklama, kalıcı bir yasaklamanın kaldırılması, bir izin verme işlemi,
  ayarlardaki izin listesinde (`rules.ip.allow`) yapılan bir değişiklik,
  bir kademeli yükseltme veya kural silen bir temizleme işlemi `edge.delay`
  saniye (10) sonra bir senkronizasyon işi kuyruğa alır; peş peşe gelen
  yasaklamalar tek bir iş kuyruğa alır. İş hiçbir zaman yeniden denenmez:
  zamanlama zaten durumu eşitler. Çökmüş bir kuyruk istisna işleyicisine
  bildirilir ve yasaklamayı yapan isteği hiçbir zaman başarısız kılmaz. Bir
  kuyruk işçisi çalıştırın: `sync` bağlantısında yasaklamayı yapan istek
  sağlayıcıyı bekler.
- Komut ve iş tek bir önbellek kilidi (`edge.lock_store`, 30 dakika) alır;
  böylece hiçbir zaman aynı anda çalışmazlar (birden fazla sunucuda
  yalnızca `lock_store` paylaşılan bir depo olduğunda: `redis`, `memcached`,
  `database` veya `dynamodb`; `shieldon:doctor`, `file` ve `array` için
  uyarı verir). Meşgul bir kilit komutun çalıştırmayı atlamasına (çıkış
  kodu 0) ve işin 30 saniye sonrası için yeni bir iş kuyruğa almasına
  neden olur (o zamandan beri bir yasaklama yeni iş kuyruğa almadıysa).
- `edge.dry_run`, her çalıştırmanın tıpkı `--dry-run` gibi yalnızca neleri
  değiştireceğini raporlamasını sağlar.
- Sağlayıcılara yapılan çağrılar Laravel'in HTTP istemcisi üzerinden geçer
  (böylece testlerde `Http::fake()` çalışır), yönlendirmeleri izlemez ve
  `edge.timeout` saniye (10) içinde tamamlanır.
- Her çalıştırma kaydedilir (`shieldon_edge_syncs`,
  `shieldon_edge_entries`; deneme çalıştırması kaydedilmez). Panelin kontrol
  paneli her sağlayıcının son çalıştırmasını gösterir ve Kurallar
  sayfasındaki her kalıcı yasaklama uçta olup olmadığını, kısmen orada
  olup olmadığını, sonraki senkronizasyonu bekleyip beklemediğini ya da
  neden dışarıda tutulduğunu (bir istisna veya AWS IPv6 kümesi olmadan
  IPv6 yasaklaması gibi onu tutamayan bir sağlayıcı) belirtir.
  `GET {panel.path}/api/edge` aynı bilgiyi döndürür.

## Uç güvenlik duvarları sayfası

![Uç güvenlik duvarları sayfası: Genel Bakış ve her sağlayıcı için sekmeler, Cloudflare ve AWS'nin senkronize olduğunu ve tutulan adreslere bağlantıları gösteren Senkronizasyon durumu tablosu ile Uç ağ aralıkları tablosu.](../../images/panel-edge.png)

Panelin **Uç güvenlik duvarları** sayfası (görmek için `edge:view`,
kaydetmek için `settings:update`), dağıtım (deploy) gerektirmeden aynı
anahtarları yapılandırır: her sağlayıcının anahtarı (`edge.drivers`),
`dry_run`, `sync_on_change`, `skip_trusted_bots`, `max_entries`,
`never_block` ve her sağlayıcının her alanı
(`edge.providers.<provider>.<field>`). `delay`, `timeout`, `lock_store` ve
`queue` yalnızca yapılandırmadan okunur. Ayarlar sayfasındaki kuralların
aynısı burada da geçerlidir:

- Orada kaydedilen bir değer, bir sonraki senkronizasyondan itibaren
  dağıtım gerektirmeden `config/shieldon.php` ve `.env` dosyalarındakinin
  yerini alır; "Yapılandırma değerini kullan" bunu unutur ve eskisini geri
  getirir. Her alan değerinin nereden geldiğini gösterir. `sync_on_change`
  açıkken değişikliğin kendisi bir senkronizasyon kuyruğa alır.
- Sağlayıcı oluşturulamadığında (eksik veya hatalı biçimlendirilmiş bir
  alan), sağlayıcıyı açma işlemi alanın yanında mesajla reddedilir.
- Kimlik bilgileri (`cloudflare.api_token`, `aws.secret_access_key`,
  `aws.session_token`, `google.credentials`, `azure.client_secret`)
  yalnızca yazılabilirdir: yalnızca `APP_KEY` ile şifrelenerek saklanır,
  hiçbir zaman tarayıcıya geri gönderilmez, günlüğe yazılmaz ve bir
  mesajda yer almaz. Bir kimlik bilgisinin ayarlı olup olmadığını ve
  nereden geldiğini görmek `edge_credentials:view` izni gerektirir;
  değiştirmek ise `edge_credentials:update` izni ve yakın zamanda yapılmış
  bir [parola onayı](panel-accounts.md) gerektirir. Sayfa Gir veya
  Değiştir, Temizle (`.env` dosyasında olsa bile kimlik bilgisi yok) ve
  Yapılandırma değerini kullan seçeneklerini sunar. Google anahtarı JSON
  verisinin kendisi olmalıdır (yapıştırılmış veya dosyasından yüklenmiş);
  anahtar dosyasının yolu yalnızca `config/shieldon.php` dosyasından
  okunur, böylece panel sunucunun dosya okumasını sağlayamaz.
- `APP_KEY` değiştirildikten sonra eski anahtar `APP_PREVIOUS_KEYS`
  listesinde değilse saklanan kimlik bilgileri çözülemez: bu sağlayıcılar
  "başka bir anahtarla şifrelenerek saklanmış" uyarısı verir ve
  `shieldon:doctor` yeniden girilmesi gereken ayarları adlandırır.
- **Bağlantıyı test et** (`edge:test`, dakikada 10) sağlayıcıyı açık
  olsun veya olmasın kayıtlı ayarlardan oluşturur ve listesini okur:
  tutulan kayıt sayısı veya sağlayıcının güvenli mesajı döner. **Şimdi
  senkronize et** (`edge:sync`, dakikada 6), tıpkı bir yasaklama gibi hemen
  bir senkronizasyon kuyruğa alır; dolayısıyla `dry_run` ve kilit
  uygulanır; `sync` bağlantısında sayfa yanıt almadan önce çalışır.
- Güvenilir vekil sunucu ön ayarı (`shieldon.trusted_proxies.preset`) salt
  okunur gösterilir: işlem başına bir kez okunur ve yanlış bir uç seçimi
  her ziyaretçiye ucun kendi adresini verirdi.

Sayfada yapılan her değişiklik [denetim günlüğüne](admin-panel.md)
kaydedilir.

### Her sağlayıcının tuttukları

![Cloudflare'in engellediği adresler: listenin yansıttığı senkronizasyon zamanı, bir adresi yasaklayıp gönderme formu, Kurallar sayfasına bağlantılarla birlikte sonraki senkronizasyonda kaldırılacak olarak işaretlenmiş tutulan kayıtlar ve bekleyen ile dışarıda tutulan yasaklamalar için sekmeler.](../../images/panel-edge-blocklist.png)

Senkronizasyon durumundaki "Adresleri görüntüle" bağlantısı, açık olan her
sağlayıcı için son senkronizasyondan sonra tuttuğu adresleri listeler.
On binlerce kayıt tutan bir sağlayıcının tüm verisinin tek seferde
gönderilmemesi için liste hiçbir zaman sağlayıcıdan çekilmez; kaydedilen
senkronizasyondan okunur, sunucuda aranır ve sayfalanır. Kayıtlar
adreslerinin metin sırasına göre listelenir (sabittir, bu nedenle sayfalar
kararlıdır, ancak IPv4 ve IPv6 karışık sıralanır); arama adresin bir
parçasını eşleştirir ve tam bir adres önce kurallı biçime getirilir
(`2001:0DB8::1`, `2001:db8::1/128` kaydını bulur). Üç sekme vardır:

- **Tutulanlar**: sayfanın gösterdiği zaman damgalı senkronizasyonun
  ardından sağlayıcının tuttuğu kayıtlar; her biri temsil ettiği kalıcı
  yasaklamayı (nedeni, başlangıç zamanı, Kurallar sayfasındaki bağlantısı)
  ve bir sonraki senkronizasyonun onunla ne yapacağını gösterir: tutulur
  veya neden belirtilerek "Sonraki senkronizasyonda kaldırılacak" (artık
  kalıcı yasaklama yok, `never_block` gibi bir istisna veya üst sınır
  aşıldı).
- **Bekleyenler**: sağlayıcının henüz tutmadığı kalıcı yasaklamalar.
- **Dışarıda tutulanlar**: bir sonraki senkronizasyonun istisnasıyla
  birlikte dışarıda bıraktığı kalıcı yasaklamalar.

Gönderilenlerin tek kaynağı kalıcı yasaklamalarınızdır; dolayısıyla burada
yapılan değişiklikler doğrudan kalıcı yasaklamalarda yapılan
değişikliklerdir:

- **Adres ekle** (`edge:create`) tıpkı Kurallar sayfası gibi bir adresi
  kalıcı olarak yasaklar. Kurallar tekil adresleri tutar, bu nedenle bir
  aralık reddedilir (bir aralığı uçtan uzak tutmak için `never_block`
  kullanın); hâlihazırda kuralı bulunan bir adres Kurallar sayfasında
  değiştirilmek üzere `409` yanıtı döndürür.
- **Kaldır** (`edge:delete`), tek bir kayıt veya en fazla 100 kayıttan
  oluşan bir seçim için önce nasıl kaldırılacağını sorar: yasağı kaldır
  (ve Kurallar sayfasındaki gibi filtre sayaçları sıfırlanır) ya da
  yasaklamayı sitede tutup adresleri `never_block` listesine ekle. Çalışma
  zamanı ayarı daha sonra yapılandırmadaki dahil olmak üzere yürürlükteki
  listeyi tutar; dolayısıyla `config/shieldon.php` içindeki `never_block`
  ayarında daha sonra yapılan bir değişiklik yalnızca "Yapılandırma
  değerini kullan" sonrasında geçerli olur; iletişim kutusu bunu belirtir.

Her ikisi de veritabanında saklanır, her zamanki olaylarla duyurulur
(`IpBanned`, `IpUnbanned`, `SettingsUpdated`), denetim günlüğüne
kaydedilir ve `sync_on_change` açıksa bir senkronizasyon kuyruğa alır;
çalışana kadar kayıt bekliyor veya "Sonraki senkronizasyonda kaldırılacak"
olarak görünür. Bu değişiklikler dakikada 30 ile sınırlandırılmıştır.

### Uç ağ aralıkları

**Uç ağ aralıkları** kartı, her
[güvenilir vekil sunucu ön ayarının](#bir-uç-arkasındaki-gerçek-istemci-ip-adresi)
güvendiği aralıkları her sunucunun okuduğu şekliyle (veritabanındaki kopya
veya Shieldon'un paketle birlikte gönderdiği aralıklar) gösterir:
kullanımda olan ön ayar olup olmadığını, nereden geldiklerini (paketle
gelen, bir tarihte yenilenmiş veya bir yönetici tarafından bir tarihte
düzenlenmiş, kaynak URL ile), kaç IPv4 ve IPv6 aralığı bulunduğunu ve
kullanılamıyorsa saklanan kopyanın neden kullanılamadığını gösterir. Her
ucun listesi aranabilir ve sayfalanabilir, bir adresin içeride olup
olmadığını kontrol eder ve veritabanı kopyasını düzenler:

- **Aralık ekle** (`edge:create`): sağlayıcının listesinin tabi olduğu
  genişlik sınırının (`0.0.0.0/0` yok, ucun sahip olduğundan daha genişi yok)
  yanı sıra özel, geri döngü, dokümantasyon veya diğer özel amaçlı
  aralıklar da reddedilir; çünkü hiçbir uç bunlardan bağlanmaz ve bunlara
  güvenmek herkesin kendi istemci IP adresini belirleyebilmesine yol açar.
  Kendi yük dengeleyiciniz `shieldon.trusted_proxies.proxies` içine
  yazılır.
- **Kaldır** (`edge:delete`) önce onay ister ve en az bir aralık
  kalmalıdır.
- **Yenile** (`edge:update`, dakikada 6) Cloudflare veya AWS'nin
  yayınlanan listesini getirir (Azure'un dosyası her hafta taşınır:
  `shieldon:edge-ranges azure --file` kullanın; Google hiçbir liste
  yayınlamaz).
- **Sıfırla** (`edge:update`) kopyayı siler, böylece paketle gelen
  aralıklar yeniden geçerli olur; bozuk bir kopyanın panelden
  temizlenebilmesi için okunamayan bir kopya dahil olmak üzere bir kopya
  saklandığı her durumda sunulur.

Bir düzenleme yürürlükteki aralıklar üzerinde yapılır ve tarihiyle
işaretlenerek bütün hâlinde saklanır. Yenileme işlemi, düzenlemeler dahil
listeyi sağlayıcının listesiyle değiştirir ve sayfa bunu belirtir. Her
değişiklik veritabanına ve ayarlar önbellek deposuna yazılır; böylece her
sunucu dağıtım olmadan bir dakika içinde bunu kullanır. Ekleme, kaldırma
ve sıfırlama işlemleri dakikada 30 ile sınırlandırılmıştır.

## Sağlayıcılar

Sağlayıcı adları `cloudflare`, `aws`, `google` (veya `gcp`) ve `azure`
şeklindedir. Her bölüm en az izinli kurulumu, alanları ve `max_entries`
değerinin içinde tutulması gereken sınırları verir. Her sürücünün kendi
sağlayıcısının API'siyle nasıl konuştuğu
[EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider)
belgesinde anlatılmaktadır.

### Cloudflare

İstemcileri düşürmesi gereken her bölgede (zone) tek bir **WAF özel
kuralı** tarafından kullanılan hesap düzeyinde bir **IP listesi**.

1. Hesapta IP türünde özel bir liste oluşturun (Manage Account >
   Configurations > Lists), örneğin `shieldon_bans`. Başka hiçbir şey
   için kullanmayın: senkronizasyon kendi koymadığı her şeyi siler.
2. Bölgeye bir WAF özel kuralı ekleyin, ifade `ip.src in $shieldon_bans`,
   eylem Block olsun
   ([ifadelerde liste kullanımı](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. Yalnızca bu hesap için **Account Filter Lists Edit** tek iznine sahip
   bir API belirteci oluşturun
   ([items uç noktalarının izinleri](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. `cloudflare_api_token`, `cloudflare_account_id` ve `cloudflare_list_id`
   ayarlarını yapılandırın (`SHIELDON_EDGE_CLOUDFLARE_*`; kimliklerin her
   biri 32 onaltılık karakterdir; liste kimliği kontrol panelindeki liste
   URL'sinde yer alır veya `GET /accounts/{account_id}/rules/lists`
   üzerinden alınır).

Sınırlar ([özel listeler](https://developers.cloudflare.com/waf/tools/lists/custom-lists/),
[kullanılabilirlik](https://developers.cloudflare.com/waf/tools/lists/#availability),
[Lists API](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- Bir IP listesi `/8` ile `/32` arası IPv4 adreslerini ve aralıklarını,
  `/12` ile `/128` arası IPv6 adreslerini ve aralıklarını kabul eder; daha
  geniş olanlar reddedilir.
- Tüm özel listelerdeki toplam liste öğesi sayısı: Free, Pro ve Business
  planlarında 10.000, Enterprise planında 500.000; Free planda tek özel
  liste. `max_entries` değerini planınızın sınırından diğer listelerin
  tuttuklarını çıkardığınızda kalan değerin altında tutun.
- 12 saat içinde en fazla 1.000.000 öğe değişikliği ve öğeleri değiştiren
  en fazla 30.000 API isteği. Her toplu işlem tek bir istektir, bu nedenle
  toplu işlem boyutunu büyük tutun: varsayılan 1000 değeri ve beş dakikada
  bir çalıştırmayla hiçbir sınıra yaklaşılmaz, ancak 1 boyutunda bir toplu
  işlem istek sınırına ulaşabilir.
- Cloudflare istek başına bir azami öğe sayısı belgelemez; toplu işlem
  boyutu (varsayılan olarak 1000, en fazla 10.000) sürücünün kendi
  seçimidir.

### AWS WAF

Biri `IPV4` ve biri `IPV6` olan iki **IP kümesi** (bir IP kümesi tek bir
adres sürümü tutar) ve her biri web ACL'sinin bir Block kuralında bir IP
kümesi başvuru deyimi tarafından referans alınır. Tek bir sürücü her
ikisini de tutar, böylece hiçbir yasaklama desteklenmiyor olarak
raporlanmaz; ona yalnızca bir küme verirseniz diğer sürümün yasaklamaları
`unsupported` olarak dışarıda bırakılır.

1. Web ACL'sinin Bölgesinde (CloudFront için `us-east-1` içinde
   `CLOUDFRONT` kapsamı), örneğin `shieldon-v4` (IPv4) ve `shieldon-v6`
   (IPv6) adlarında boş IP kümeleri oluşturun. Bunları başka hiçbir şey
   için kullanmayın.
2. Web ACL'sine bir kural ekleyin: her kümede "IP set" eşleşmesi, eylem
   Block (veya her ikisi üzerinde bir OR deyimiyle tek kural).
3. Senkronizasyon için yalnızca şu ilkeye sahip bir IAM kimliği oluşturun
   (iki ARN her IP kümesinin sayfasında yer alır):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   `aws_scope` değeri `CLOUDFRONT` olduğunda kümeler küreseldir, bu nedenle
   ARN'leri `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...`
   şeklinde olur
   ([AWS WAF V2 için eylemler, kaynaklar ve koşul anahtarları](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. `aws_access_key_id`, `aws_secret_access_key`, `aws_region`,
   `aws_ipv4_set_id` ile birlikte `aws_ipv4_set_name`, `aws_ipv6_set_id`
   ile birlikte `aws_ipv6_set_name` ve `aws_scope` (varsayılan `REGIONAL`
   veya `CLOUDFRONT`) ayarlarını yapılandırın (`SHIELDON_EDGE_AWS_*`).
   Geçici kimlik bilgilerinde `aws_session_token` da ekleyin; bunların
   süresi dolar, bu nedenle senkronizasyonu çalıştıran mekanizmanın
   bunları yenilemesi gerekir.

Ticari Bölgeler ve GovCloud (`us-gov-*`) Bölgeleri desteklenir
([AWS WAF uç noktaları](https://docs.aws.amazon.com/general/latest/gr/waf.html));
Çin (`cn-*`) ve yalıtılmış (`*-iso*-*`) Bölgeler `aws_region` ayar hatası
olarak reddedilir. Adresler CIDR gösteriminde (`192.0.2.44/32`) gönderilir;
`/0` dışındaki her aralık kabul edilir.

Sınırlar ([AWS WAF kotaları](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)):
IP kümesi başına CIDR gösteriminde 10.000 adres (sabittir; sürücü daha
fazlasını yazmayı reddeder, bu nedenle `max_entries` değerini sürüm başına
10.000 içinde tutun); varsayılan olarak hesap ve Bölge başına 100 IP
kümesi; hesap ve Bölge başına bir Update eylemi için saniyede bir çağrı ve
bir Get eylemi için saniyede beş çağrı; 10.000'lik toplu işlem boyutu
(varsayılan ve azami değer) bir çalıştırmayı rahatlıkla bu sınırlar içinde
tutar.

### Google Cloud Armor

Bir Cloud Armor güvenlik ilkesi kuralı yalnızca on aralık tutar
([kotalar](https://docs.cloud.google.com/armor/quotas)); bu nedenle
yasaklamalar tek bir reddetme kuralı tarafından referans alınan Network
Security **adres gruplarına** gönderilir. Bir grup oluşturulurken IPv4 veya
IPv6 olarak belirlenir ve kapasitesi de aynı anda sabitlenir
([genel bakış](https://docs.cloud.google.com/armor/docs/address-groups-overview));
dolayısıyla sürücü her sürüm için bir tane olmak üzere iki grup tutar
(biri boş bırakılabilir). Adres grupları **Cloud Armor Enterprise**
gerektirir ve yalnızca küresel arka uç güvenlik ilkeleriyle çalışır.
Sürücü hizmet hesabının anahtarıyla oturum açar; bu da PHP'nin `openssl`
eklentisini gerektirir.

Kurulum ([adres gruplarını yapılandırma](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. Network Security API'sini (`networksecurity.googleapis.com`)
   etkinleştirin.
2. Grupları oluşturun, örneğin:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. Arka uç güvenlik ilkesine bir reddetme kuralı ekleyin; ifade
   `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`
   olsun.
4. Bir hizmet hesabı ve onun için bir JSON anahtarı oluşturun ve proje
   üzerinde yalnızca `networksecurity.addressGroups.get`,
   `networksecurity.addressGroups.update` ve
   `networksecurity.operations.get` izinlerini içeren özel bir rol verin
   ([get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get),
   [addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems)
   ve [removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems)
   başvurularının belirttiği izinler ve başlattıkları işlemleri okuma izni).
   Önceden tanımlı Compute Network Admin rolü de çalışır, ancak çok daha
   fazla yetki verir.
5. `google_credentials` (JSON anahtarının kendisi veya onu tutan ve
   yalnızca senkronizasyon tarafından okunabilen dosyanın yolu),
   `google_ipv4_group` ve/veya `google_ipv6_group` ile isteğe bağlı olarak
   `google_project_id` (varsayılan olarak anahtarın `project_id` değeri)
   ve `google_location` (`global`) ayarlarını yapılandırın
   (`SHIELDON_EDGE_GOOGLE_*`).

Sınırlar ([kotalar](https://docs.cloud.google.com/armor/quotas)): bir grup
oluşturulurken ayarlanan kapasiteye kadar, en fazla 150.000 IPv4 veya
50.000 IPv6 aralığı tutar; tek bir çağrı en fazla 50.000 IPv4 veya 20.000
IPv6 aralığını değiştirir, bu nedenle toplu işlem boyutu (varsayılan
olarak 1000) en fazla 20.000'dir. Proje kapsamındaki tüm grupların
kapasitesi ayrıca proje ve kuruluş başına bir kotaya sayılır; her IPv6
aralığı üç kat sayılır. `max_entries` değerini grupların kapasitesi
içinde tutun; bunun ötesinde Google değişikliği reddeder ve sonuç bunu
bildirir.

### Azure WAF

Bir **Front Door** veya **Application Gateway** WAF ilkesinde `IPMatch`
koşuluna sahip özel kurallar. Sürücü, `azure_first_priority` değerinden
yukarı doğru önceliklere (varsayılan olarak 90 ila 99) sahip
`{prefix}1`, `{prefix}2`, ... (varsayılan olarak `ShieldonBans1`, ...)
adlı kuralların sahibidir ve ilkenin diğer tüm kurallarını ve ayarlarını
okuduğu gibi bırakır. Tek bir kural en fazla 600 aralık tutar, bu nedenle
yasaklamalar `azure_max_rules` (varsayılan olarak 10) sayısına kadar
ihtiyaç duyulan sayıda kurala bölünür.

1. Front Door uç noktası veya Application Gateway ile ilişkilendirilmiş
   WAF ilkesini oluşturun (veya seçin). `azure_first_priority` ile
   `azure_first_priority + azure_max_rules - 1` arasındaki öncelikleri boş
   tutun: başka bir kural bunlardan birini tutarken senkronizasyon
   çalışmayı reddeder.
2. Entra ID'de bir uygulama kaydedin, onun için bir istemci sırrı
   oluşturun ve hizmet sorumlusuna yalnızca söz konusu ilke üzerinde şu
   izinleri içeren özel bir rol verin:
   - Front Door: `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read`
     ve `/write`;
   - Application Gateway: `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read`
     ve `/write`
   ([ağ izinleri](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. `azure_tenant_id`, `azure_client_id`, `azure_client_secret`,
   `azure_subscription_id`, `azure_resource_group`, `azure_policy_name`,
   `azure_policy_type` (varsayılan `front_door` veya `application_gateway`)
   ve isteğe bağlı olarak `azure_rule_prefix`, `azure_first_priority`,
   `azure_max_rules`, `azure_values_per_rule`, `azure_match_variable` ve
   `azure_ipv6` (aşağıya bakın) ayarlarını yapılandırın
   (`SHIELDON_EDGE_AZURE_*`; `config/shieldon.php` `.env` dosyasından
   okunanları listeler).

Bir kuralın karşılaştırdığı adres:

- Front Door'da Front Door'a bağlanan adres olan `SocketAddr` ve genellikle
  istemcinin yazabileceği `X-Forwarded-For` başlığından gelen özgün
  istemci adresi olan `RemoteAddr` vardır
  ([IP kısıtlama kuralları](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)).
  `SocketAddr`, Front Door'un `X-Azure-SocketIP` olarak ilettiği ve en sağdaki
  `X-Forwarded-For` girdisi olarak eklediği TCP eşidir; `RemoteAddr` ise
  Microsoft'un "bir kullanıcı tarafından keyfi olarak üzerine yazılabilir"
  dediği `X-Azure-ClientIP` ile eşleşir
  ([Front Door HTTP başlıkları](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)).
  Sürücü varsayılan olarak yasaklı bir istemcinin değiştiremeyeceği
  `SocketAddr` değerini kullanır. `azure_match_variable`, Shieldon'un
  istemci IP'sini okuduğu başlıkla uyuşmalıdır: `SocketAddr` ile
  `X-Azure-SocketIP` (veya en sağdaki `X-Forwarded-For` girdisi) okunmalı,
  asla `X-Azure-ClientIP` okunmamalıdır; aksi hâlde Shieldon istemcinin
  yazdığı bir adresi yasaklar ve uç kural başka bir adresi karşılaştırır
  (sahte bir `X-Forwarded-For` başkasının adresinin bile engellenmesine
  yol açabilir). `azure` güvenilir vekil sunucu ön ayarı `X-Azure-SocketIP`
  okur. `RemoteAddr` ayarını yalnızca Front Door'un önünde güvenilir bir
  vekil sunucu varsa ve Shieldon onun ilettiği adresi okuyorsa seçin.
- Application Gateway kuralları bağlantının adresi olan `RemoteAddr` ile
  karşılaştırma yapar ve `IPMatch` yalnızca IPv4 kabul eder
  ([özel kurallar](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview));
  IPv6 yasaklamaları `unsupported` olarak dışarıda bırakılır.
- Front Door belgeleri `IPMatch` koşulunun IPv6 alıp almadığını belirtmez;
  bu nedenle `azure_ipv6` ayarlanmadığı sürece IPv6 yasaklamaları orada
  da dışarıda bırakılır; ayarlamadan önce kendi ilkenizde deneyin, çünkü
  reddedilen bir yazma işlemi IPv4 yasaklamalarını da durdurur.

Sınırlar ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits),
[Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)):
her ikisinde de kendi kurallarınızla paylaşılan ilke başına 100 özel
kural; özel kural başına (Front Door classic) veya eşleşme koşulu başına
(Front Door Standard ve Premium) 600 IP aralığı; Application Gateway'de
eşleşme koşulu başına 540 IP aralığı, CRS 3.2 veya DRS ile 600.
`azure_values_per_rule` varsayılan olarak Front Door'da 600 ve Application
Gateway'de 540'tır (en fazla 600) ve Application Gateway öncelikleri 1 ila
100 arasındadır. Sürücü `azure_max_rules × azure_values_per_rule`
(varsayılan olarak 6.000 veya 5.400) değerinden fazla kayıt yazmayı
reddeder; `max_entries` değerini bunun içinde tutun.

## Bir uç arkasındaki gerçek istemci IP adresi

Bir ucun arkasında bağlantı uçtan gelir: her yasaklama ucun kendi adresine
düşerdi. `SHIELDON_TRUSTED_PROXY_PRESET` (`shieldon.trusted_proxies.preset`)
ayarını uca göre belirleyin; Shieldon yalnızca bağlantı ucun yayınlanan
aralıklarından (veya `shieldon.trusted_proxies.proxies` içinde listelenen
vekil sunuculardan) geldiğinde `X-Forwarded-For` başlığını sağdan yürüyerek
istemciyi ucun başlığından okur. Aynı anda tek bir ön ayar kullanılır:
uçlar farklı başlıklar gönderir.

| Ön ayar | Başlık | Güvenilen aralıklar | Kaynaklar |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | Cloudflare'in IP aralıkları | [HTTP başlıkları](https://developers.cloudflare.com/fundamentals/reference/http-headers/), [IP listesi API'si](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | CloudFront'un kaynağa bakan sunucuları (`CLOUDFRONT_ORIGIN_FACING`) | [Özel kaynak davranışı](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html), [ip-ranges.json sözdizimi](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (veya `gcp`) | `X-Forwarded-For`, yük dengeleyicinin kendi adresi hariç | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [Harici Uygulama Yük Dengeleyici](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | `AzureFrontDoor.Backend` hizmet etiketi | [Front Door başlıkları](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol), [kaynak güvenliği](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security), [hizmet etiketleri indirme](https://www.microsoft.com/download/details.aspx?id=56519) |

- Google'ın yük dengeleyicisi `X-Forwarded-For` sonuna `client, load-balancer`
  ekler; bu nedenle ön ayar Google'ın aralıklarından gelen her atlamadan
  sonra bir girdiyi atlar ve yalnızca o zaman bunu yapar; PHP'nin önündeki
  kendi ters vekil sunucunuz istemciyi kaydırmaz.
- `X-Azure-SocketIP`, Front Door'un `SocketAddr` kurallarının
  karşılaştırdığı adrestir; istemci tarafından yazılabilen
  `X-Azure-ClientIP` hiçbir zaman okunmaz.
- Bir AWS Application Load Balancer'ın yayınlanmış aralıkları yoktur: alt
  ağlarını `proxies` içine ekleyin. CloudFront ve bir ALB arkasında ön
  ayar her ikisine de güvenir.
- Aralıklar yayınlanma tarihleriyle birlikte Shieldon ile gelir.
  `php artisan shieldon:edge-ranges [preset]` komutu Cloudflare ve AWS'nin
  listelerini getirir (veya Microsoft bunu bir indirme sayfasının arkasında
  yayınladığı için `--file` ile Azure'un hizmet etiketleri dosyasını okur)
  ve bunları veritabanında (`shieldon_files` tablosunda bir satır) saklar;
  bu da paketle gelen verilere baskın gelir. Her sunucu bu tek kopyayı okur,
  bu nedenle komutu haftalık olarak tek bir sunucuda çalıştırın. Bir istek
  kopyayı ayarlar önbellek deposundan okur (ıskalamada tablodan, ardından
  her `cache_ttl` süresinde bir kez) ve bir yenileme kopyayı hemen
  önbelleğe yazar; uzun ömürlü bir işçi bunu bellekte bir dakika tutar.
  İstek sırasında hiçbir şey getirilmez. Google aralıklarını yalnızca
  düz metin olarak belgeler, bu nedenle bunlar bir Shieldon sürümüyle
  değişir.
- `shieldon:doctor` kullanımdaki aralıklar 90 günden eskiyse veya saklanan
  kopya okunamıyor ya da kullanılamıyorsa uyarı verir. Panel aynı kopyayı
  gösterir ve düzenler ([Uç ağ aralıkları](#uç-ağ-aralıkları)); daha
  sonraki bir yenileme bu düzenlemelerin yerini alır.

Bu yalnızca Shieldon'un kendi `Visitor` nesnesini kapsar. Laravel'in
`TrustProxies` sınıfı ve `Request::ip()` olduğu gibi bırakılır, bu nedenle
uygulamanın geri kalanı için de bunları yapılandırın (Cloudflare için
aralıklarına güvenin ve `CF-Connecting-IP` okuyun ya da bunu yapan bir paket
kullanın). Uç ile PHP arasında bir yük dengeleyici varsa
[Birden fazla sunucuda çalıştırma](several-servers.md) sayfasına bakın.

## Ayrıca bakınız

- [fail2ban](fail2ban.md): uç olmadan doğrudan erişilen tek bir sunucuda
  engelleme.
- [EDGE.md](../../3.x/design/EDGE.md): katkıda bulunanlar için
  senkronizasyonun tasarımı.
- [Artisan komutları](artisan.md): `shieldon:edge-sync`,
  `shieldon:edge-ranges`, `shieldon:doctor --edge`.
