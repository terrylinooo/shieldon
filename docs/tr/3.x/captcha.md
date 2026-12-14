# CAPTCHA sürücüleri

[Tüm dokümantasyon](README.md)

Doğrulamaya tabi tutulan bir ziyaretçi bir CAPTCHA sayfası görür. Bunu
çözmek geçici yasağını kaldırır ve filtre sayaçlarını sıfırlar; böylece bir
sonraki isteği geçer. Bu sayfa sürücüleri karşılaştırır, kendi sunucunuzda
barındırılan sürücülerin belirteçlerini nasıl sakladığını açıklar ve iş
kanıtı (proof of work) ile kaydırmalı bulmacayı ayrıntılı olarak ele alır:
her birinin neyi kanıtladığı, neleri durduramadığı ve maliyetinin ne olduğu.

## Sürücü seçimi

`shieldon.captcha.driver` (`SHIELDON_CAPTCHA_DRIVER`), doğrulamaya tabi
tutulan ziyaretçinin neyi çözeceğini belirler; panelin Ayarlar sayfası bunu
çalışma zamanında değiştirebilir. Geçiş yaptıktan sonra (özellikle
anahtarlarını, önbellek dizinini ve görünümlerini kontrol ettiği `slider`
sürücüsüne geçerken) bir kez `php artisan shieldon:doctor` çalıştırın.

| Sürücü | Ziyaretçi ne yapar? | Üçüncü taraf |
|---|---|---|
| `image` (varsayılan) | GD ile çizilmiş bir görseldeki karakterleri yazar. | Yok. |
| `pow` | Hiçbir şey: tarayıcı kısa bir süre çalışır ve formu kendisi gönderir. | Yok. |
| `slider` | GD ile çizilmiş bir resimdeki boşluğa bir bulmaca parçasını sürükler (veya ok tuşlarını kullanır). | Yok. |
| `recaptcha`, `recaptcha_v3` | Google'ın onay kutusunu işaretler veya hiçbir şey yapmaz (v3 arka planda puanlama yapar). | Google. |
| `turnstile` | Genellikle hiçbir şey; Cloudflare karar verir. | Cloudflare. |

- `image` ve `slider` sürücüleri GD eklentisini (`ext-gd`) gerektirir; bu
  eklenti olmadan doğrulamaya tabi tutulan ilk ziyaretçi bir hata sayfası
  görür.
- `recaptcha` ve `recaptcha_v3` sürücüleri `RECAPTCHA_SITE_KEY` ve
  `RECAPTCHA_SECRET_KEY` değişkenlerini okur; `turnstile` ise
  `TURNSTILE_SITE_KEY` ve `TURNSTILE_SECRET_KEY` değişkenlerini okur.
  `captcha.timeout` (5 saniye), Shieldon'un yanıt için ne kadar
  bekleyeceğini belirler.
- `recaptcha_v3` kullanıldığında, `min_score` (0.5) altında puan alan bir
  ziyaretçinin başvurabileceği yedek bir bulmaca yoktur ve yasak süresi
  dolana kadar "doğrulama başarısız" mesajını görmeye devam eder; bu nedenle
  insanların mutlaka erişmesi gereken sayfalar için tek başına buna
  güvenmeyin.
- Sağlayıcıların betiklerine Content-Security-Policy tarafından izin
  verilmelidir; Shieldon sayfaları, mevcut olduğunda `Vite::useCspNonce()`
  değerindeki nonce'ı kullanır.

Kendi sürücünüzü eklemek için [Genişletme](extending.md) sayfasına bakın.

## Doğrulama rotası

Form `captcha.route.path` (`shieldon/challenge`) yoluna gönderilir ve
ziyaretçiyi talep ettiği sayfaya geri yönlendirir. Bu rota `web` ara katman
grubu dışında çalışır: oturum veya CSRF belirteci gerektirmez ve dili
oturumdan veya kullanıcıdan ayarlayan ara katman yazılımları bu rota için
çalışmaz; dolayısıyla yanlış yanıttan sonra gösterilen sayfa uygulamanın
varsayılan dilinde olur.

`captcha.route.middleware` (`throttle:10,1`, dakikada 10 istek), istemcilerin
bu rota üzerinden sağlayıcıları doğrulama istekleriyle boğmasını engeller ve
betikli çözücüleri yavaşlatan asıl unsurdur.

## Kendi sunucunuzda barındırılan belirteçler

Kendi sunucunuzda barındırılan üç sürücü oturum tutmaz: form, ziyaretçinin
IP adresine bağlı, tek denemelik bir belirteç taşır ve bu belirteç sayaç
deposunda harcanır. Ayarlanmışsa `SHIELDON_CAPTCHA_SECRET` ile, aksi
hâlde `APP_KEY` değerinden türetilen bir anahtarla imzalanır. Birden fazla
sunucuda her sunucunun aynı anahtara ve aynı sayaç deposuna sahip olması
gerekir; [Birden fazla sunucuda çalıştırma](several-servers.md) sayfasına
bakın.

## İş kanıtı

İş kanıtı (`pow`), [ALTCHA](https://altcha.org/) yaklaşımına benzer
şekilde çalışır: sayfa rastgele bir tuz (salt) ile gizli bir sayının
SHA-256 özetini yayınlar; tarayıcıdaki bir betik gizli sayıyı bulana kadar
sayıları dener ve ardından formu gönderir; sunucu yanıtı tek bir özet
hesabıyla doğrular. Betik sayfa içine satır içi olarak yerleştirilir ve HTTP
sayfalarında da çalışır; harici dosya, çerez veya izleme yoktur.

- Kanıtladığı şey istemcinin JavaScript çalıştırdığıdır; amaç CPU yakmak
  değildir. Betikli bir çözücü (aynı aramayı yerel kodda çalıştırarak)
  belirteç başına yalnızca birkaç milisaniye harcar ve çözme işlemi
  doğrulamayı kaldırıp filtre sayaçlarını sıfırlar; bu nedenle böyle bir
  istemci yalnızca doğrulama rotasının hız sınırı (`captcha.route.middleware`,
  dakikada 10) ile sınırlandırılır; kademeli yükseltme de onu yakalamaz.
  Veri kazıyıcıları (scraper) durdurmak için bu hız sınırını daraltın ya da
  `image`, `turnstile` veya `recaptcha` kullanın.
- `max_number` zorluk derecesini, yani tarayıcının deneyeceği en fazla sayı
  adedini belirler (1.000 ile 10.000.000 arasında). Varsayılan 250.000
  değerinde en kötü durum: masaüstü Chrome'da yaklaşık 0,3 saniye
  (ölçülmüştür), orta segment bir telefonda 1 ila 1,5 saniye ve eski, düşük
  donanımlı bir telefonda yaklaşık 3 saniye (tahmini); ortalama süre bunun
  yarısıdır. `max_number` değerini iki katına çıkarmak her süreyi iki
  katına çıkarır.
- Bir Content-Security-Policy kullanılıyorsa sayfanın nonce değerini
  iletmesi gerekir (`Vite::useCspNonce()`; Laravel olmadan `FormOptions`),
  aksi takdirde betik engellenir. Görsel CAPTCHA betik gerektirmez. Betik
  çalışana kadar durum satırı çalışmadığında ne yapılması gerektiğini
  gösterir: JavaScript'i açın veya ayarları doğrulamayı engelliyorsa siteyle
  iletişime geçin.
- Başarısız bir denemeden sonra formu kendiliğinden göndermek yerine
  ziyaretçinin düğmeye basmasını bekler. Arka plan sekmesinde çalışmaya
  devam eder, ancak daha uzun zaman dilimleri hâlinde.

## Kaydırmalı bulmaca

Kaydırmalı bulmaca (`slider`),
[rc-slider-captcha](https://github.com/caijf/rc-slider-captcha) etkileşimini
izler: GD bir resimden yapboz parçası biçiminde bir boşluk keser ve
ziyaretçi parçayı fare, parmak veya kalemle bu boşluğa sürükler ya da ok
tuşlarıyla hareket ettirip (on piksel için Shift, ayrıca Home ve End)
Enter'a veya düğmeye basar. Bırakıldığında tutamaç kilitlenir, yanıtın
gönderildiği belirtilir ve bir an sonra form gönderilir; sunucu kontrol
etmeden önce hiçbir şey başarılıymış gibi görünmez. Başarısız bir
denemeden sonra düğmeye basılmasını bekler ve parça hâlâ hareket
ettirilebilir.

### Neleri durdurmaz?

`image` sürücüsüne göre tek avantajı dokunmatik ekranlardaki kullanım
kolaylığıdır, fazlası değildir. Neleri durdurmadığı konusunda net olun:

- **Kör tahmin.** Resme hiç bakmadan erişim aralığındaki herhangi bir x
  konumunu gönderen bir betik, denemelerinin (2 × tolerance + 1) / konumlar
  kadarında başarılı olur: varsayılanlarda yaklaşık %5 (ölçülen: 4.000
  denemede %5,4). Sürücü %6'nın üzerindeki ayarları reddeder. Her başarılı
  geçiş doğrulamayı kaldırır ve sayaçları sıfırlar.
- **Boşluğu bulma.** Boşluk resimde açıkça görülebilir. Boşluğun
  gölgelendirmesi her oluşturmada değişir, bu da sabit katsayılı bir
  karşılaştırmayı boşa çıkarır; ancak normalleştirilmiş şablon eşleme
  (tek bir OpenCV çağrısı), kenar algılama veya bir görsel yapay zeka
  modeli boşluğu yine de bulur. Sağında başka bir biçimde daha soluk bir
  şaşırtmaca boşluk kesilebilir (hiçbir zaman solunda kesilmez, çünkü
  baştan sürükleyen bir ziyaretçi önce onunla karşılaşırdı): bu insanları
  şekle bakmaya yöneltir, ancak makinelere karşı hiçbir şey eklemez; çünkü
  en koyu boşluk veya en soldaki boşluk hâlâ gerçek olandır.
- **Sahte sürüklemeler.** Sürükleme kontrolleri (en az 300 ms, `min_duration`;
  sabit hızda cetvel gibi düz bir çizgi olmayan işaretçi izi) ziyaretçinin
  tarayıcısı tarafından üretilir ve klavye yanıtında hiçbir iz yoktur;
  dolayısıyla bir bot geçen herhangi bir veri gönderebilir. Bunlar yalnızca
  betik yazma maliyetini artırır, fazlasını değil.

### Hatalı deneme sınırı

Bir betiği yavaşlatan şey doğrulama rotasının hız sınırı
(`captcha.route.middleware`, dakikada 10) ve **hatalı deneme sınırıdır**:
filtrelerin saydığı şekilde sayılan bir istemci (bir IPv4 adresi veya
`ipv6_prefix` bitlik bir IPv6 ağı) `max_misses` kadar (3) yanlış yanıt
verdikten sonra `miss_window` saniyeye (600) kadar bekler ve formunda kaç
dakika bekleyeceği yazar. Her yanıt ulaştığı anda, kontrol edilmeden önce
deneme hakkından düşülür; dolayısıyla aynı anda gönderilen yanıtlar da
sayılır. Kör bir betik bu durumda yaklaşık altı pencereden birinde geçer
(ölçülen: 3.000 adet on dakikalık pencerede %15,8). Yalnızca gerçek bir
belirteç taşıyan yanıtlar sayılır; bu nedenle kimse başka bir adresi
kilitleyemez. Veri kazıyıcılar için `turnstile` veya `recaptcha` kullanın.

Hatalı deneme sınırının maliyeti: **aynı adresin arkasındaki herkes tek
istemci sayılır.** Bir operatörün CGNAT'ı arkasındaki, bir ofisteki veya bir
okulun /64 ağındaki ziyaretçiler bu sınırı paylaşır; biri üç kez hata
yaptığında orada doğrulamaya tabi tutulan her ziyaretçi on dakikaya kadar
bekler. Ayar seçenekleri: `max_misses` değerini artırın, `miss_window`
süresini kısaltın, sınırı kapatmak için `max_misses` değerini `0` yapın (bu
durumda kör bir betik denemelerinin yaklaşık %5,4'ünde geçer ve yalnızca
rotanın hız sınırı ile engellenir) veya paylaşılan adreslerin arkasında çok
sayıda ziyaretçisi olan bir site için başka bir sürücü seçin.

### Yanıt kontrolü

Yalnızca x gizlidir ve sunucudan asla çıkmaz: belirteç x değerinin bir
HMAC'ını taşır ve sunucu gönderilen x ile onun `tolerance` (4, 1 ile 10
arasında) piksel yakınındaki değerleri, yani en fazla 9 HMAC'ı kontrol eder.
Doğru veya yanlış, belirteç başına tek yanıt hakkı vardır.

### Boyut, görseller ve maliyet

Resim `width` × `height` piksel (320 × 160; 200–640 × 100–400 piksel) ve
parça `piece_size` piksel (50; 30–80) boyutundadır. Her `form()` çağrısı
iki görsel çizer ve `data:` URI'leri olarak satır içi ekler. Test
konteynerimizde ölçülen değerler (PHP 8.4, coverage eklentisi olmadan):
`image` için 1,0 ms'ye karşılık yaklaşık 3,6 ms CPU süresi ve yaklaşık
30 KB boyutunda bir sayfa (base64 kodlu yaklaşık 9 KB boyutunda 256 renkli
PNG resim ve yaklaşık 2,5 KB boyutunda parça).

`backgrounds` kendi görsellerinizi alır (en fazla 12 megapiksel boyutunda
JPEG, PNG, GIF veya WebP dosyalarının mutlak yolları; bulmaca boyutunun
yaklaşık iki katı fazlasıyla yeterlidir), sığacak şekilde kırpılır ve GD
destekliyorsa JPEG olarak gönderilir. Büyük bir görselin ilk kullanımı
görseli çözer (12 MP PNG: 95 ila 145 ms ve 83 MB); bulmacanın iki katına
ölçeklenmiş bir kopyası işlem içinde ve `cache_path` dizininde
(`storage/framework/cache/shieldon`; `null` yalnızca işlem içinde tutar)
saklanır; bundan sonra aynı işlemde bir sayfa yaklaşık 6 ms, yeni bir
işlemde ise 17 ms (5 MB) sürer.

### Önbellek dizini

- Yalnızca sunulan sayfalar kopya yazar: dizin ilk istek tarafından,
  Laravel'in dosya önbelleğinin kendi dizinini oluşturduğu gibi varsayılan
  moddan umask düşülerek oluşturulur ve her kopya yalnızca sahibi tarafından
  okunabilir. Artisan komutları buraya hiçbir zaman yazmaz; böylece root
  veya dağıtım kullanıcısı olarak çalıştırılan bir komut web sunucusu
  kullanıcısının kullanamayacağı bir dosya bırakmaz; Octane işçileri kendi
  kopyalarını işlem içinde tutar. Web sunucusu kullanıcısının bu dizine
  yazabilmesi gerekir.
- Bir kopya yalnızca okuyan işlemin kullanıcısı ona sahipse ve ölçeklenmiş
  boyuta sahipse kullanılır; görselin yeni bir sürümü veya yeni bir bulmaca
  boyutu dosyanın eski kopyasının yerini alır. Artık kullanmadığınız
  görsellerin kopyaları kalır: `backgrounds` ayarını değiştirdikten sonra
  `cache_path` dizinini boşaltın.
- Doctor komutu dizini hangi kullanıcı olarak kontrol ettiğini bildirir.
  Panelin Sistem sayfası (`GET /system`) web sunucusu kullanıcısı olarak
  çalışır ve bu kullanıcı dizine yazamıyorsa veya sahibi değilse uyarır.
  Dağıtım kullanıcısı veya root olarak çalıştırılan
  `php artisan shieldon:doctor` komutu yalnızca dizinin sahibini ve modunu
  not eder, çünkü web sunucusunun oluşturduğu bir dizin kendisine ait
  değildir; oradan kontrol edin veya web sunucusu kullanıcısı olarak
  çalıştırın (`sudo -u www-data php artisan shieldon:doctor`). Her ikisi de
  dizin eksikse ve oluşturulamıyorsa, ayrıca yayınlanmış bir şablon veya
  doğrulama görünümü slider stillerini dışarıda bırakıyorsa uyarır.

### Stiller ve erişilebilirlik

- Resim sayfayla birlikte küçülür; betik ekran piksellerini resim
  piksellerine dönüştürür. Stilleri Shieldon'un doğrulama şablonundadır ve
  bu şablon stilleri `HasStyles` arayüzünü uygulayan herhangi bir sürücüden
  alır; kendi sayfanızda `<style>` içinde `$captcha->styles()` çağrısı
  gereklidir. Yayınlanmış bir şablon `@stack('styles')` yönergesini
  korumalıdır; [Yapılandırma](configuration.md) sayfasına bakın. `pow`
  sürücüsünde olduğu gibi CSP bir nonce gerektirir ve durum satırı betik
  engellendiğinde ne yapılacağını belirtir.
- Erişilebilirlik: tutamaç değerini taşıyan bir `role="slider"` öğesidir,
  odaklandığında klavye yönergeleri ekran okuyucu tarafından okunur ve her
  klavye hareketi formun düğmesini etkinleştirir. Resmi göremeyen bir
  ziyaretçi bulmacayı çözemez: doğrulama sayfasının iletişim bağlantısını
  (`pages.contact_url`) açık tutun veya başka bir sürücü sunun.

## Ayrıca bakınız

- [Nasıl çalışır](how-it-works.md): bir CAPTCHA'nın kaldırdığı geçici
  yasaklama.
- [Laravel olmadan](without-laravel.md): düz PHP'de bir sürücü oluşturma.
- [Genişletme](extending.md): kendi sürücünüz.
