# Tarayıcı yoklamaları

[Tüm dokümantasyon](README.md)

Zafiyet tarayıcıları her sitede aynı yolları dener: `/.env`, `/.git/config`, `/wp-login.php`, `/phpmyadmin/`, `/backup.sql`, `/vendor/phpunit/.../eval-stdin.php`, bir web shell adı. `ProbeRule` aşaması bu istekleri reddeder ve denemeye devam eden bir istemciyi yasaklar. Bu sayfa yasaklamayı, yol kataloğunu, grupların nasıl seçilip kalıpların nasıl yazılacağını, kendi rotalarınızın neden her zaman kazandığını ve hiçbir rotanın yanıtlamadığı istekleri aşamanın nasıl gördüğünü kapsar. Laravel dışında bkz. [Laravel olmadan](without-laravel.md).

## Ne yapar

`ProbeRule`, bir yoklama yoluna herhangi bir yöntemle gelen isteği `scan_probe` nedeni ile günlüğe kaydedip reddeder ve istemci `probes.ban_window` saniye içinde `probes.ban_after` kadar bu tür istek yaptığında (varsayılan olarak 10 dakika içinde 3) istemciyi `probes.ban_seconds` (bir gün; kalıcı için 0 veya null, ki bu onu [uç güvenlik duvarlarına](edge-firewalls.md) da gönderir) süresince yasaklar. Her yoklama her durumda reddedilir: sayaç yalnızca eski bir bağlantıyı izlemiş bir insanı korur, oysa bir tarayıcı onlarca kez dener.

- Sayım sayaç deposunda tutulur, dolayısıyla depo paylaşıldığında sunucularınız tarafından da paylaşılır (bir `array` deposu her istekten sonra bunu unutur, bu yüzden `ban_after` 1'in üzerindeyken hiçbir şey yasaklanmaz; doctor bunu uyarır).
- Mevcut pencereyi ve bir öncekini toplar, böylece yoklamalarını pencerenin sınırına göre ayarlayan bir tarayıcı yine sayılır.
- Frekans filtresi gibi bir IPv6 istemcisini ağına göre (`ipv6_prefix`, varsayılan olarak /64) sayar; sayımın yakaladığı her adres yasaklanır.
- Birlikte ulaşan istekler tek bir yasaklama saklar.
- Yasaklama `probe_ban` olarak [uyarılır](alerts.md); yoklamalar halka açık herhangi bir sitenin arka plan gürültüsü olduğundan bu olay `notifications.events` içinde varsayılan olarak kapalıdır.

## Katalog

Yollar `Shieldon\Core\Probes\DefaultCatalogue` içinde gruplar halinde tutulur ve paketle birlikte güncellenir:

| Grup | Örnekler |
|---|---|
| `dotfiles` | `.env`, `.env.*`, `.git/`, `.svn/`, `.aws/`, `.ssh/`, `.htpasswd`, `.DS_Store`, `.idea/`, herhangi bir derinlikte |
| `wordpress` | `wp-login.php`, `xmlrpc.php`, `wp-config.php*`, `wp-admin/`, `wp-includes/`, `wp-content/plugins/` (`wp-content/uploads` değil) |
| `db_admin` | herhangi bir derinlikte `phpmyadmin*/`, `adminer*.php`; kökten `/pma/`, `/adminer/` |
| `server_info` | `phpinfo.php`, `info.php`, `server-status` |
| `cms` | Drupal, Joomla, Magento, TYPO3 ve diğer CMS yolları |
| `frameworks` | `_ignition/`, `telescope/`, `horizon/`, `_debugbar/`, `vendor/phpunit/`; kökten `/actuator/` |
| `config_files` | `config.json`, `config.php.bak`, `web.config`, `docker-compose.yml`, `composer.json` |
| `backups` | `*.sql` ve arşivleri, `backup.zip`, `site.tar.gz`, `*.php.bak` ve diğer düzenleyici kopyaları; kökten `/backup/`, `/backups/` |
| `webshells` | `shell*.php`, `c99.php`, `wso*.php`, `alfa*.php` |
| `devices` | yönlendirici, VPN ağ geçidi, Exchange, Tomcat, WebLogic ve Solr yolları |
| `php_files` | herhangi bir `.php`, `.asp`, `.aspx` veya `.jsp` URL'si; varsayılan olarak kapalı, bunların hiçbirini sunmayan bir uygulama için |

Sıradan bir sözcük olan bir kalıp (`backups`, `adminer`, `actuator`) yalnızca kökten eşleşir, böylece `/settings/backups` sizin kalır.

## Grupları ve kalıpları seçme

`config/shieldon.php` içinde:

| Anahtar | Ne tutar |
|---|---|
| `probes.catalogue` | `DefaultCatalogue::GROUPS`. Güncellemelerin tarayıcıların o zamandan beri kullanmaya başladığı yolları getirmesi için bunu koruyun; kendi listenizi tutmak için değiştirin. |
| `probes.extra` | Kendi gruplarınız veya aynı addaki bir gruba eklenen kalıplar. |
| `probes.disabled_groups` | Kapatılan gruplar. |
| `probes.enabled_groups` | `DefaultCatalogue::OFF` içinden açılan gruplar. |
| `probes.patterns` | Kendi kalıplarınız. |
| `probes.exceptions` | Asla yoklama olmayan yollar: sitenizin bir rota olmadan sunduğu veya eskiden sunduğu yollar (WordPress'ten ayrılan bir site `/wp-content/...` için eski bağlantıları tutar). |
| `probes.ban_seconds`, `ban_after`, `ban_window` | Yasaklama. |
| `probes.ban_cross_site` | Başka bir site için yapılan bir isteğin de yasaklayıp yasaklamayacağı; bkz. [Yasaklamayan istekler](#yasaklamayan-istekler). |
| `probes.catch_unrouted` | Global `CatchProbes` middleware'inin çalışıp çalışmayacağı; bkz. [aşağıda](#hiçbir-rotanın-yanıtlamadığı-yoklamalara-ulaşma). |

`DefaultCatalogue::OFF`, siz açmadıkça kapalı olan grupları adlandırır (`php_files`) ve iki grup ayarı yalnızca bundan yaptığınız değişiklikleri tutar. Sonraki bir sürümün eklediği bir grup, sıradan bir uygulamanın sunabileceği yolları alabileceği için sürüm onu `OFF` içine koymadıkça açık olur; her iki durumda da kaydettiğiniz seçimler olduğu gibi kalır.

Panelin [Kural bileşenleri](rule-components.md) sayfasında aşamanın kartı grupları kapatıp açar, kendi kalıplarınızı ve istisnalarınızı alır, yasaklamayı ayarlar, her grubun kalıplarını listeler ve bir yolu kaydedilen seçeneklere göre, varsa onu yanıtlayan rotayla (ve o rotanın yalnızca yolu arayıp aramadığıyla, aşağıya bakın) birlikte test eder; aşama kapalıyken hiçbir şeyi reddetmediğini belirtir. Her yerde olduğu gibi panelin ayarları yapılandırmayı geçersiz kılar.

## Kalıp yazma

Bir kalıp kataloğunkiler gibi, düzenli ifade olmadan yazılır:

| Kalıp | Eşleştiği yollar |
|---|---|
| `/wp-login.php` | Kökten başlayarak o yol. |
| `/wp-admin/` | Sondaki `/`: yol ve altındaki her şey. |
| `/*.sql` | `*`, tek bir segment içindeki herhangi bir karakter dizisinin yerine geçer. |
| `**/.env` | İlk segment `**` herhangi bir derinlikte eşleşir: `/.env`, `/api/.env` ve `/laravel/core/.env` hepsi eşleşir. |

Harf büyüklüğü yok sayılır. Hiçbir kalıbın her yolu alamaması için bir kalıp `*` ve `/` dışında en az 3 karakter ve en fazla 8 yıldız gerektirir. Bir kalıp bir segmenti nokta ile bitiremez, çünkü karşılaştırılan hiçbir yol bunu tutmaz.

Yollar çözülmüş (decoded) ve çözümlenmiş (resolved) olarak karşılaştırılır, `\` karakteri `/` olarak okunur, her segment bir NUL baytında ve sondaki nokta ve boşluklar olmadan kesilir; böylece `/%2eenv`, `//.env`, `/x/../.env`, `/.ENV` ve `/.env.` hepsi `/.env` olur.

## Uygulamanızın bir rotası her zaman kazanır

Kalıplar ne derse desin bir rotanın yanıtladığı yol asla yoklama değildir: `/info.php` sunan bir uygulama bunu korur.

- Her şeyi yanıtlayan rotalar sayılmaz: fallback rotası, bir catch-all rotası (yalnızca parametreler, biri `/` alan, örneğin `->where('any', '.*')` ile `/{any}` veya `->where('page', '.+\.html')`) ve honeypot'un tuzakları.
- Yolu arayan bir rota, yolu sunduğu sürece sayılır ve 404 yanıtı verdiğinde sayılmayı bırakır: yalnızca parametrelerden oluşan bir rota (`/{user}/{repo}`, `/{slug}`) veya `/` alan bir parametreye sahip bir önek (`storage/{path}` yerel diski sunar, `/docs/{path}`). Bu nedenle `/{slug}` böyle bir sayfası varsa `/backup` yolunu korur, yoksa reddeder ve `/storage/exports/data.sql` dosya oradayken indirilir. Bu durum `shieldon` middleware'i o rotada veya global olduğunda da geçerlidir: güvenlik duvarı isteği geçirdi, rota 404 yanıtı verdi ve bir aşama isteğe doğrudan izin vermedikçe (izin listesi, güvenilir bir tarayıcı) yalnızca yoklamalar aşaması tekrar bakar (başka hiçbir aşama isteği iki kez saymaz).
- Bir parametrenin `/` alıp almadığı kalıbının örnek yollarla eşleştirilmesiyle bulunur, bu yüzden tuhaf bir kalıp gözden kaçabilir; böyle bir rotaya sabit bir segment verin veya yollarını istisna olarak listeleyin.
- Arama, uygulamanın gördüğü şema ve ana bilgisayarı kullanır (alan adı rotaları, `https` rotaları, güvenilen bir vekil sunucunun ilettiği ana bilgisayar) ve asla bir rota bağlamaz; böylece işlenmekte olan istek modellerini korur.
- Bir rotanın yalnızca diğer yöntemler için yanıtladığı bir yol (405) da yakalanmaz.

`shieldon:doctor`, sabit rotalarınızın yanıtladığı katalog yollarını listeler; böylece rotanın kasıtlı olup olmadığını (bunu belirtmek için yolu `probes.exceptions` içine ekleyin) ya da sunmaması gereken bir şeyi sunup sunmadığını anlayabilirsiniz.

### Tek sayfa uygulamalar ve catch-all rotalar

Tek sayfa bir uygulama veya bir catch-all rota her yolu tek bir işleyiciye gönderir, bu nedenle aşama için hiçbir yoklama yolu asla "sizin" değildir ve işleyici çalışmadan önce her birini reddeder. O rotanın aldığı her istek, işleyici çalışmadan önce ayarları okur ve yolunu katalogla (ikisi de konteyner başına bir kez oluşturulur) eşleştirir. Ön yüzünüz bir kalıbın listelediği bir yolu (bir `/backups` sayfası, bir `/adminer` ekranı) yönlendiriyorsa bunu `probes.exceptions` içine ekleyin veya grubunu kapatın; panelin test aracı bir yolu hangi kalıbın aldığını söyler.

## Hiçbir rotanın yanıtlamadığı yoklamalara ulaşma

![Bir tarayıcı yoklamasının güvenlik duvarına nasıl ulaştığı: rotası olmayan 404'ler CatchProbes global middleware'i tarafından yakalanır, fallback veya where('any', '.*') ile /{any} gibi catch-all rotalar RouteMatched üzerinde işleyicileri çalışmadan önce durdurulur, arama rotaları yalnızca 404 yanıtı verdiklerinde denetlenir (güvenlik duvarı zaten çalıştıysa yalnızca yoklamalar aşaması yeniden çalıştırılır) ve sabit uygulama rotaları her zaman kazanır.](../../images/probes.svg)

Çoğu yoklama hiçbir rotayla eşleşmez, bu nedenle rotalarda çalışan `shieldon` middleware'i bunları asla görmez. Sağlayıcı, global middleware'in sonuna `CatchProbes` ekler (`probes.catch_unrouted`, varsayılan olarak açık) ve yönlendiricinin `RouteMatched` olayını dinler:

- Yönlendirici bir yoklama için fallback veya catch-all rotasını seçtiğinde güvenlik duvarı rotanın işleyicisi çalışmadan önce yanıt verir, böylece işleyici onu hiç görmez.
- Aksi halde middleware isteği geçirir ve yalnızca 404 durumunda harekete geçer. Ardından kataloğu derler (konteyner başına bir kez: denetim hattı gibi Octane altında da istek başına) ve bir yoklama için istek üzerinde güvenlik duvarını çalıştırır.

Ana sayfa dahil, sabit bir rotanızın yanıtladığı bir istek yalnızca bir durum okuma maliyetine mal olur ve başka bir şeye değil; her ikisi de nereye yerleştirilirse yerleştirilsin güvenlik duvarı istek başına bir kez çalışır. Host başlığını Symfony'nin reddettiği (bir ana bilgisayar adı olmayan veya güvenilen ana bilgisayarlarınızdan biri olmayan) bir istek yine de denetlenir ve günlüğe kaydedilir; hiçbir rotanız onu sunuyor sayılmaz.

Hiçbir şey aşamanın bu istekleri görmesine izin vermediğinde doctor uyarır: `CatchProbes` global middleware'den kaldırılmışsa veya `catch_unrouted` orada `shieldon` middleware'i olmadan kapalıysa. Uygulamanın önünde önbelleğe alınmış bir sayfa (bir CDN, web sunucusunun sunduğu statik bir dosya) asla PHP'ye ulaşmaz; dotfile'ları reddeden bir kural altında `/.git/config` gibi web sunucusunun kendisinin yanıtladığı bir yoklama da öyle.

## Yasaklamayan istekler

Geri kalanı [honeypot](honeypot.md) ile aynı şekilde çalışır:

- Dahili bir adres reddedilir ancak asla yasaklanmaz.
- Manuel bir yasaklama olduğu gibi kalır.
- Doğrulanmadan güvenilir bir tarayıcının user agent'ını iddia eden bir istemci en fazla 10 dakika yasaklanır.
- Bir tarayıcının başka bir site için yaptığı istek (birinin sayfasında `/.env` yolunu işaret eden bir `<img>`) reddedilir ancak `probes.ban_cross_site` seçeneğini açmadığınız sürece yasaklanmaz; bu anahtarın neleri yakalayıp neleri yakalamadığı için bkz. [Başka siteler için yapılan istekleri yasaklama](cross-site-bans.md).

Aşamayı varsayılan olarak olduğu gibi IP kuralının, saklanan kuralların ve güvenilir tarayıcıların altında tutun; kendi güvenlik tarayıcılarınıza siteye yönlendirmeden önce izin verin.

## Ayrıca bkz.

- [Honeypot](honeypot.md).
- [Başka siteler için yapılan istekleri yasaklama](cross-site-bans.md).
- [Kural bileşenleri](rule-components.md): aşamanın kartı ve yol test aracı.
