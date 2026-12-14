# Honeypot

[Tüm dokümantasyon](README.md)

Tarayıcılar bir sitenin betiklerinden API uç noktalarını çekip dener. Honeypot onlara bulabilecekleri bazı uç noktalar verir: derlenmiş JavaScript'inizde gizlenmiş, ödeme, sipariş ve hesap uç noktaları gibi görünen ve hiçbir insanın asla istemeyeceği tuzak URL'ler. Bu sayfa bunlardan biri istendiğinde ne olduğunu, yasaklama olmadan reddedilen istekleri, Vite eklentisiyle tuzakların nasıl kurulacağını ve çalışır durumda nasıl tutulacaklarını kapsar. Laravel dışında bkz. [Laravel olmadan](without-laravel.md).

![Honeypot: shieldon:honeypot generate tuzak yollarını shieldon-honeypot.json dosyasına yazar; Vite eklentisi tuzak kodunu derlenmiş JavaScript parçalarına dağıtır; tuzağı isteyen bir tarayıcı reddedilir ve yasaklanır, siteler arası bir tarayıcı isteği ise varsayılan olarak reddedilip günlüğe kaydedilir ancak yasaklanmaz.](../../images/honeypot.svg)

## Bir tuzak ne yapar

Bir tuzağa herhangi bir yöntemle yapılan istek reddedilir ve adres `honeypot.ban_seconds` (bir gün; kalıcı için 0 veya null, ki bu onu [uç güvenlik duvarlarına](edge-firewalls.md) da gönderir; süresi dolan bir yasaklama uygulamada kalır) süresince yasaklanır. `honeypot` nedeni ile günlüğe kaydedilir ve `honeypot_ban` olarak [uyarı](alerts.md) gönderilir. Yasaklama süresi çalışma zamanında [Kural bileşenleri](rule-components.md) sayfasındaki aşama kartından değiştirilebilir.

## Yasaklamayan istekler

Bazı istekler yasaklama olmadan reddedilir, böylece kimse honeypot'u kendi ziyaretçilerinize karşı kullanamaz:

- Sitenin kendi betiğinin yaptığı bir fetch olmayan tarayıcı isteği: yalnızca `Sec-Fetch-Site` `same-origin` (veya `none`), `Sec-Fetch-Dest` `empty`, `Sec-Fetch-Mode` `cors` (veya `same-origin`) olan ve `Sec-Purpose` içermeyen istekler yasaklanır. Başka bir sitedeki bir tuzağı işaret eden bir `<img>`, bir tuzağa verilen bağlantı ve kullanıcılarınızın gönderdiği HTML'deki bir `<a ping>` veya `<link rel=prefetch>` kimseyi yasaklamaz. Bu başlıkların hiçbirine sahip olmayan bir istek (tarayıcılar, betikler, komut satırı istemcileri), `Sec-Purpose` (bir prefetch veya prerender) göndermediği sürece yasaklanır.

  Başlıklar istemcinin kendi beyanıdır: her istekle `Sec-Fetch-Site: cross-site` gönderen bir tarayıcı yasaklamadan kurtulur. Bir tuzağa yaptığı her istek yine reddedilir ve günlüğe kaydedilir, ancak adresi sitenin geri kalanı için yasaklanmaz. Yine de yasaklamak için `honeypot.ban_cross_site` seçeneğini (paneldeki *Ban requests made for other sites*, varsayılan olarak kapalı) açın: o zaman `Sec-Fetch-Site: cross-site` veya `same-site` diyen bir istek, diğer başlıkları ne derse desin yasaklar. Bedeli, varsayılanın önlediği saldırıdır: ziyaretçilerinizin açtığı herhangi bir sayfa bir `<img>` içine bir tuzak koyup onları yasaklatabilir. Bir tuzak betiklerinizde gizlidir, bu yüzden bir sayfanın onu bulmak için paketinizi okuması gerekir; bkz. [Başka siteler için yapılan istekleri yasaklama](cross-site-bans.md).
- Dahili bir adres (loopback, private, CGNAT). `TrustProxies` tarafından güvenilmeyen bir vekil sunucu arkasında her istemci vekil sunucu gibi görünür; onu yasaklamak herkesi yasaklamak olur. Önce vekil sunucularınıza güvenin; `shieldon:doctor` her adrese güvenildiğinde uyarır, çünkü sahte bir `X-Forwarded-For` başlığı vekil sunucu olmadan erişilebilen bir sunucuda herhangi bir adresin yasaklanmasına neden olabilir.

## Kurulum

1. Tuzak dosyasını oluşturun ve uygulamayla birlikte commit'leyin:

   ```bash
   php artisan shieldon:honeypot generate            # 12 traps, the keywords in shieldon.honeypot
   php artisan shieldon:honeypot generate --count=20 --keyword=paypal --keyword=invoice
   ```

   Bu işlem `/api/v2/payments/paypal/capture/8f3a1c` veya `/billing/invoices/2210984/pdf` gibi yolları `shieldon-honeypot.json` (`shieldon.honeypot.file`, `SHIELDON_HONEYPOT_FILE`) dosyasına yazar. Uygulamanızdaki bir rotanın, panelin veya doğrulama formunun yanıtladığı bir yol asla üretilmez. Varsayılanları `shieldon.honeypot.count` ve `shieldon.honeypot.keywords` tutar.

2. Derleme sırasında dosyayı okuyan Vite eklentisini ekleyin:

   ```js
   // vite.config.js
   import honeypot from './vendor/shieldon/shieldon/resources/vite/honeypot.js';

   export default defineConfig({
       plugins: [laravel({ /* ... */ }), honeypot()],
   });
   ```

   Küçültme (minification) sonrasında ilk, orta ve son JavaScript parçasının başına, ortasına ve sonuna tuzakları adlandıran kodlar (uç nokta haritaları, rota tabloları, istek yardımcıları) ekler. Bu kod asla çağrılmaz: hiçbir şey çalıştırmaz ve hiçbir istek yapmaz. Kaynak haritaları (source map) doğru kalır; CSS ve diğer dosyalara dokunulmaz, bir sunucu (SSR) paketine de dokunulmaz. Derlenen dosyaları karma (hash) alan veya listeleyen eklentilerden (subresource integrity, bir PWA önbellek manifesti) önce listeleyin ki son kodu görsünler. `vite dev` altında hiçbir şey yapmaz ve hiçbir paket gerektirmez.

   | Seçenek | Ne yapar |
   |---|---|
   | `file` | Vite yapılandırmasının dizininden tuzak dosyası (`shieldon-honeypot.json`). |
   | `base` | `/shop` gibi bir alt dizinden sunulan uygulamanın her tuzaktan önce konulan yolu. |
   | `positions` | Kodun bir parçada nereye gideceği (`['start', 'middle', 'end']`). |
   | `chunks` | Kullanılacak parçaların filtresi. |
   | `missing` | Tuzak dosyası olmadığında `'warn'` (varsayılan), `'error'` veya `'ignore'`. |
   | `enabled` | `false` eklentiyi kapatır. |

3. Tuzak dosyasıyla birlikte dağıtım yapın. Sağlayıcı her tuzağı güvenlik duvarından yönlendirir, bu yüzden tuzak `shieldon` middleware'i yalnızca `web` grubunda çalışsa bile yakalanır. Üretimde `php artisan route:cache` çalıştırın: o olmadan her istek tuzak dosyasını okur ve rotalarını kaydeder (doctor uyarır). Yeni bir tuzak dosyasından sonra rotaları yeniden önbelleğe alın; Octane altında çalışanları yeniden başlatın. [Birden fazla sunucuda](several-servers.md), dosya kod gibi her dağıtımla birlikte gönderilir.

### Vite olmadan

`php artisan shieldon:honeypot list --json`, derleme aracınızın seçtiğiniz şekilde bir betiğe koyması için yolları bir JSON listesi olarak yazdırır: betiği okuyan herhangi bir tarayıcının uç nokta sanacağı dizeler olarak. Dosya düz JSON'dır, bu nedenle yolları elle de düzenleyebilirsiniz (artık okunamıyorsa `shieldon:doctor` bunu bildirir).

### Ziggy ve Wayfinder

Tuzak rotalarının adı yoktur, bu yüzden Ziggy'nin `@routes` yönergesi ve Wayfinder'ın adlandırılmış rotaları bunları hiçbir zaman bir sayfada listelemez; bunun yerine `_shieldon_trap` rota varsayılanıyla işaretlenirler. Kullandığınız bir araç her rotanın yolunu listeliyorsa bu varsayılana sahip rotaları hariç tutun. Wayfinder ayrıca denetleyici başına bir eylem dosyası yazar; `HoneypotController` dosyası tuzak yollarını ele veren bir ad altında içerir: bunu (veya `Shieldon` ad alanının bir barrel dosyasını) asla içe aktarmayın ya da `php artisan wayfinder:generate` sonrasında `resources/js/actions/Shieldon` dizinini silin.

## Tuzakları yönetme

`shieldon:honeypot list` tuzakları gösterir; `shieldon:honeypot check` o zamandan beri uygulamanın bir rotası bunlardan birini yanıtlıyorsa başarısız olur; `shieldon:doctor` kaç tuzak olduğunu veya honeypot'un kurulmadığını söyler. Tuzakları döndürmek (rotate) için `generate --force` çalıştırın, ön yüzü yeniden derleyin ve ikisini birlikte dağıtın. Aşama yeni veya düzenlenmiş bir tuzak dosyasını bir sonraki istekte okur, ancak önbelleğe alınmış rotalarla siz `php artisan route:cache` komutunu yeniden çalıştırana kadar tuzak rotaları önbellekteki rotalar olarak kalır (Octane çalışanlarını da yeniden başlatın).

Laravel rotaları harf büyüklüğüne duyarlı eşleştirir, bu nedenle `/api/v2/...` tuzağı için `/API/V2/...` yalnızca `shieldon` middleware'inin her istekte çalıştığı yerlerde güvenlik duvarına ulaşır; başka yerlerde bilinmeyen her yolda olduğu gibi 404 döner. Rotalar aşama kapalıyken bile kaydedilir ve 404 yanıtı verir.

## Sırada nerede yer alır

`HoneypotRule`, `shieldon.stages` içindedir ve varsayılan olarak açıktır; bir tuzak dosyası olmadan istek başına bir `stat()` çağrısı dışında hiçbir şey yapmaz. Varsayılan olarak olduğu gibi IP kuralının, saklanan kuralların ve güvenilir tarayıcıların altında tutun (aksi halde [sıralama denetimi](rule-components.md) uyarır): izin verilen bir adres ve betikleri işleyip bulduğu bir URL'yi izleyebilen güvenilir bir tarayıcı bunu atlar.

Güvenilir tarayıcılar aşamasının doğrulayamadığı (arama bütçesi tükendiği veya DNS başarısız olduğu için) bir tarayıcının user agent'ını iddia eden bir istemci en fazla 10 dakika yasaklanır; o aşama kapalıyken, honeypot'un altındayken veya `deny_impostors` false iken iddiayı hiçbir şey denetlemez ve herkes gibi yasaklanır. Halihazırda geçici yasaklama altında olan bir ziyaretçi bir tuzakta da herhangi bir sayfada olduğu gibi doğrulama sayfası alır: yasaklama geçici yasaklamadan sonra gelir. Kendi izleyicilerinize ve güvenlik tarayıcılarınıza siteye yönlendirmeden önce izin verin.

## Ayrıca bkz.

- [Tarayıcı yoklamaları](scanner-probes.md): hiçbir ziyaretçinin istemediği bir URL için yasaklama yapan diğer aşama.
- [Başka siteler için yapılan istekleri yasaklama](cross-site-bans.md).
- [Artisan komutları](artisan.md): `shieldon:honeypot`.
