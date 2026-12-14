# Kural bileşenleri

[Tüm dokümantasyon](README.md)

Panelin **Kural bileşenleri** sayfası denetim aşamalarını sıralar, açıp kapatır, seçeneklerini tutar ve kod yazmadan yeni bileşenler oluşturur. Bu sayfa sıranın nereden geldiğini, her değişikliği değerlendiren sıralama denetimini, birden fazla kişiden gelen değişikliklerin nasıl ayrı tutulduğunu, panelde oluşturduğunuz bileşenleri ve bir isteği denetim hattında deneyen kuru çalıştırmayı (dry run) kapsar. Aşamaların kendileri için bkz. [Nasıl çalışır](how-it-works.md).

## Sayfa

![Kural bileşenleri sayfası: her denetim aşaması çalıştığı sırayla bir kart olarak gösterilir; neye karar verdiği, bir istekte ne kadara mal olduğu, seçenekleri, bir anahtar ve yukarı-aşağı düğmeleri yer alır.](../../images/panel-components.png)

Sayfa (`components:view`), denetim hattının her aşamasını çalıştığı sırayla bir kart olarak listeler: neye göre karar verdiği ve bir istekte maliyetinin ne olduğu (bellekte denetim, bir veritabanı araması, sayaç yazma işlemleri veya DNS sorguları), seçenekleri (daha önce Ayarlar sayfasında bulunan, karttan `settings:update` ile kaydedilen ayarlar), bir anahtar ile yukarı ve aşağı düğmeleri. Bir ekran okuyucu her taşımayı seslendirir ("Request frequency moved to position 3 of 12"). Her değişiklik bir sonraki istekten itibaren geçerli olur ve [denetim günlüğüne](admin-panel.md) kaydedilir.

Sayfayı dört izin kapsar:

| İzin | Neye izin verir |
|---|---|
| `components:view` | Sayfayı görme, bir sırayı denetleme ve bir isteği deneme. |
| `components:create` | Bir bileşen oluşturma. |
| `components:update` | Bir bileşeni değiştirme, sırayı ve anahtarları kaydetme ve denetim hattını yapılandırmaya geri döndürme. |
| `components:delete` | Bir bileşeni silme. |

![Kural bileşenleri sayfasının Hakkında sekmesi: denetim hattının nasıl çalıştığı ve sunucu tarafı sıralama denetiminin düzeltilecek bir şey bildirmediği görünüm.](../../images/panel-components-about.png)

Sayfanın **Hakkında** sekmesi sıranın nasıl çalıştığını açıklar ve [sıralama denetiminin](#sıralama-denetimi) düzenlenmekte olan sırada bulduklarını listeler; hata veya uyarı olduğunda sekmede bir nokta görünür.

## Sıra nereden gelir

`shieldon.stages` varsayılan olarak kalır ve sayfa yalnızca bunun üzerinde yaptığınız değişiklikleri, yalnızca bu sayfanın değiştirdiği üç ayarda saklar (Ayarlar uç noktası bunları reddeder):

- `pipeline.order`: sıra; yalnızca varsayılandan farklı olduğunda saklanır.
- `pipeline.enabled` ve `pipeline.disabled`: varsayılanlarına karşı açılan veya kapatılan aşamalar. Hiç değiştirmediğiniz bir aşama yapılandırmayı izlemeye devam eder.

Bunlar her istekte yapılandırmayla birleştirilir:

- Hiçbir şey kaydedilmemişse, yapılandırılmış aşamalar kendi sıralarında çalışır. `shieldon.stages` listesinin dışında bıraktığı Shieldon'un kendi aşamaları da varsayılan sırada kendilerinden önce gelen yerleşik aşamadan sonra, kapalı olarak listelenir; panelde oluşturulan bileşenler ise ilk filtreden önce, kapalı olarak gelir.
- Kaydedilmiş bir sıra korunur. Sonradan eklenen bir aşama (`shieldon.stages` listesine eklenen bir sınıf, yeni bir bileşen) varsayılan sırada kendisinden önceki aşamadan sonraya yerleştirilir; kaldırılmış bir aşama ise dışarıda bırakılır ve sıra tekrar kaydedilene kadar `shieldon:doctor` ile sayfa tarafından adıyla bildirilir.
- `pipeline.disabled` içindeki bir aşama kapalıdır, `pipeline.enabled` içindeki açıktır ve diğerleri `shieldon.stages` içinde listelendiğinde açıktır. Bu nedenle `shieldon.stages` listesine bir sınıf eklemek veya çıkarmak, sayfa bir sırayı kaydettikten sonra bile (o aşama orada değiştirilmediği sürece) çalışmaya devam eder.

Kapalı olan bir aşama hiç oluşturulmaz, bu yüzden yapıcısının hiçbir maliyeti yoktur ve bozuk seçenekleri bir isteği bozamaz.

### Yapılandırmaya geri dön

Sayfa, orada ayarlanan her anahtarı işaretler ("Set here"). **Yapılandırmaya geri dön** (`components:update`, denetlenir; API adresi `DELETE /shieldon/api/components/pipeline`), üç ayarın tümünü unutur. Onayı, orada oluşturulmuş kaç bileşeni kapatacağını söyler (bir bileşen orada açılmadıkça kapalıdır) ve bir sıra gibi değerlendirilir: yasaklamalar açıkken saklanan kuralları kapalı bırakan bir sıfırlama, parolayı yeniden ister.

`php artisan shieldon:pipeline --reset` sunucudan aynı şeyi yapar: kapatacağı aşamaları ve sıralama denetiminin sonrasında ne bulduğunu listeler ve onay ister; bir terminal olmadan (örneğin bir dağıtım betiğinde) `--force` gerekir. Bu işlem de denetim günlüğüne kaydedilir. Tek başına `shieldon:pipeline` geçerli sırayı ve sayfanın hangi aşamaları değiştirdiğini yazdırır; `shieldon:doctor` ve [Sistem sayfası](admin-panel.md) da aynısını yapar.

## Sıralama denetimi

Her sıra kaydedilmeden önce sunucuda değerlendirilir (açık olan bir bileşende yapılan her değişiklik de öyle) ve siz düzenlerken sayfa bulduklarını gösterir. Hata içeren bir sıra reddedilir (422, bulgularla birlikte). Yalnızca ne olduklarını belirten aşamalar ([`DescribedStage`](extending.md)) değerlendirilir.

Bazı kurallar, ne yaptığını söylemesine göre her aşamaya uygulanır:

| Bulgu | Tür | Nedeni |
|---|---|---|
| İzin verebilen bir aşama bir filtrenin altında çalışıyor | Shieldon'un kendi aşamaları için hata, bir bileşen veya uygulama aşaması için uyarı | İçeri aldığı ziyaretçi önce sayılır ve doğrulamaya (challenge) düşebilir. Bir bileşen bunu kasten yapıyor olabilir (herkesi say, sonra bir API'yi çerez denetiminden geçir). |
| Reddeden veya doğrulama sunan (filtre olmayan ve izin veremeyen) bir aşama bir filtrenin altında çalışıyor | uyarı | İstek önce sayılır ve filtre bunun yerine ona doğrulama sunabilir veya yasaklayabilir. |
| İzin veremeyen bir DNS sorgusu, reddeden daha ucuz bir aşamadan önce çalışıyor | uyarı | Ucuz aşamanın reddedeceği istek bir DNS sorgusu maliyetine yol açar. |
| Tüm aşamalar kapalı | uyarı | Her istek içeri geçirilir. |

Diğerleri ise bir yöneticinin Shieldon'un kendi aşamalarından beklediklerini kimliklerine (id) göre korur:

| Bulgu | Tür | Nedeni |
|---|---|---|
| Saklanan kurallar (`rule_list`), IP kuralı ve izin verebilen bir aşama (bir sonraki satır) dışında engelleyen (filtre olmayan) bir aşamanın altında çalışıyor | hata | Kurallar sayfasında izin verilen bir adres yine de engellenebilir. |
| IP kuralı dışında izin verebilen bir aşama saklanan kuralların üstünde çalışıyor | güvenilir tarayıcılar için hata, bir bileşen veya uygulama aşaması için uyarı | İçeri aldığı kişi manuel ve geçici yasaklamaları atlar. |
| IP kuralı (`ip`), saklanan kurallar dışında engelleyen bir aşamanın altında çalışıyor | hata | İzin listesi artık önceliği kazanamaz. |
| Saklanan kurallar IP kuralının üstünde çalışıyor | uyarı | Bir yasaklama IP izin listesine üstün gelir. |
| İzin verebilen bir bileşen veya uygulama aşaması IP kuralının üstünde çalışıyor | uyarı | İçeri aldığı kişi IP red listesini atlar. |
| IP kuralı, saklanan kurallar ve yasaklama isteyen bir aşama dışında engelleyen (filtre olmayan) ve izin veremeyen bir aşama güvenilir tarayıcıların üstünde çalışıyor | uyarı | Eşleştiği gerçek bir arama motoru doğrulanmadan önce engellenir. |
| Yasaklama isteyen bir aşama (honeypot, tarayıcı yoklamaları), IP kuralı ve saklanan kurallar dışında izin verebilen bir aşamanın üstünde çalışıyor | uyarı | O aşamanın içeri alacağı biri (örneğin güvenilir bir tarayıcı) bunun yerine yasaklanır. |
| Çevrimiçi sınırı üstünde frekans filtresi olmadan çalışıyor | uyarı | Çerezini bırakan bir bot her istekte yeni bir yer kapar. |
| Geçici yasaklamalar açıkken saklanan kurallar kapalı | uyarı | Yasaklamalar saklanır ancak hiçbiri uygulanmaz. |

Bu nedenle [honeypot'u](honeypot.md) ve [tarayıcı yoklamalarını](scanner-probes.md) varsayılan olarak olduğu gibi IP kuralının, saklanan kuralların ve güvenilir tarayıcıların altında tutun.

### Güvenlik duvarını gevşeten değişiklikler

Güvenlik duvarını gevşeten bir bulgu getiren değişiklik, diğer hassas değişiklikler gibi parolayı tekrar ister (verilene kadar 423): tüm aşamaların kapalı olması, geçici yasaklamalar açıkken saklanan kuralların kapalı olması veya izin verebilen bir bileşenin ya da uygulama aşamasının saklanan kuralların veya IP kuralının üstüne konması (herkesin gönderebileceği bir başlık veya user agent ile içeri aldığı kişi yasaklamaları veya IP red listesini atlar). Bu kural bir sırayı kaydetmek, açık olan bir bileşeni değiştirmek (reddi izne çevirmek) ve sıfırlama için geçerlidir. Her zamanki [onay penceresidir](panel-accounts.md): parolayı verdikten sonraki 15 dakika içinde tekrar sorulmaz ve bulgular kartı yine de değişikliğin neyi gevşettiğini adlandırır.

## Aynı anda kaydetme

Sırada ve bileşenlerde yapılan değişiklikler bir önbellek kilidi (`settings.cache_store`) altında tek seferde bir tane olmak üzere yapılır ve her biri kilidin içindeki duruma göre değerlendirilir; böylece aynı anda kaydeden iki kişi, tek başına hiçbir denetimin izin vermeyeceği bir durumu birlikte kaydedemez; çok uzun bekleyen biri 409 alır ve tekrar dener. Kilit ancak depo kadar iyidir: kilitsiz bir depo veya `null` ya da `array` sürücüsü iki istek arasında hiçbir şeyi kilitlemez ve `file` veya `apc` yalnızca tek bir sunucuda kilitler (bileşenler kullanılmaya başlandığında `shieldon:doctor` bunu bildirir).

Sayfa ayrıca yüklediği denetim hattının sürümünü (`GET /shieldon/api/components` içindeki `version`, üç ayarın ve saklanan bileşenlerin bir özeti) bir kaydetme, sıfırlama veya bileşen değişikliğiyle geri gönderir: o zamandan beri başka biri denetim hattını değiştirdiyse sunucu 409 yanıtı verir, sayfa bunu yeniden yükler, düzenlemenizi ona uyarlar ve tekrar kaydedersiniz. Panel API'sini çağıran bir betik `version` alanını dışarıda bırakıp son sözü alabilir.

`Shieldon::updateSettings()` ve `shieldon:migrate-config` ayarları sıralama denetimi ve kilit olmadan doğrudan yazar. `updateSettings()` `pipeline.*` anahtarlarını da alır, dolayısıyla bu şekilde yazılan bir sıra değerlendirilmez; `migrate-config` bunları asla yazmaz (`shieldon.stages` listesine hangi sınıfların ekleneceğini söyler). Sıra yönetimini sayfaya ve `shieldon:pipeline` komutuna bırakın.

## Panelde oluşturulan bileşenler

`components:create` izniyle kod yazmadan bir bileşen oluşturun: bir ad, ne için olduğu, 1 ile 20 arasında koşul ve bir isteğin bunların tümünü mü yoksa herhangi birini mi karşılaması gerektiği; ardından buna allow, deny veya challenge uygulayın. Bir koşul yolu (path), yöntemi (method), bir başlığı (gönderilmiş mi, eşit mi, içeriyor mu), user agent'ı (içeriyor mu, eşit mi) veya adresi (bir IPv4 veya IPv6 aralığında mı) okur ve tersine çevrilebilir (negated).

### Bir yol nasıl eşleştirilir

- Bir isteğin yolu iki şekilde okunur, her ikisi de bir kez çözülerek (decode): Laravel yönlendiricisinin eşleştirdiği gibi (sondaki `/` kırpılır, ardından çözülür, böylece baştaki `//`, `.`, `..` ve kodlanmış `/` kalır) ve çözümlenmiş (resolved) haliyle, bunlar daraltılarak. Yani `/%61dmin` ve `/admin/` her iki şekilde de `/admin` olurken, `/x/../admin`, `//admin` ve `/admin%2F` yönlendirici için başka rotalardır (catch-all bir rota bunları yanıtlar) ve çözümlenmiş halde `/admin` olur. Başka yönlendiriciler bir yolu farklı okuyabilir; bir izin (allow) her iki okumayı da gerektirdiğinden bu güvenli tarafta kalır. "Starts with" hiçbir zaman boş bir segmenti yolun altında saymaz, bu nedenle `/webhooks//x`, `/webhooks` altında değildir.
- Reddeden veya doğrulama sunan bir bileşen, koşulları her iki okumadan birinde sağlandığında eşleşir; dolayısıyla `/x/../admin`, `/admin` üzerindeki bir red ile yine engellenir. İzin veren bir bileşen yalnızca her iki okumada da sağlandığında eşleşir; bu nedenle `/x/../webhooks` veya `/webhooks/../admin`, `/webhooks` için yazılmış bir izni ödünç alamaz. Tersine çevrilmiş (negated) bir yol koşulu da aynı kuralı izler: "POST ve `/api` değil" üzerindeki bir red, `POST /login/../api` isteğini engeller.
- Bir koşulun yolu çözümlenmiş olarak yazılır (form `%`-kaçışlarını, `//`, `.`, `..` ve sondaki `/` işaretini reddeder).
- "Is" tüm yolu karşılaştırır; "starts with" bir segmentte durur, yani `/webhooks` hem `/webhooks` hem `/webhooks/github` ile eşleşir ama `/webhooksevil` ile eşleşmez; bir kalıptaki `*`, `/` dahil herhangi bir karakter dizisinin yerine geçer.
- `GET` yöntemi, Laravel'in aynı şekilde yönlendirdiği `HEAD` yöntemini de eşleştirir.

Düzenli ifadeler (regex) yoktur, bu nedenle bir koşul yavaşlatılamaz; bir kalıp en fazla 8 `*` tutar ve en kötü durumda O(n·m) sürede eşleştirilir (yol uzunluğu çarpı kalıp uzunluğu, her ikisi de sınırlıdır).

### Bir bileşeni kullanma

Bir bileşenin engellediği istek `custom_rule` nedeni ve bileşenin adıyla günlüğe kaydedilir. Yeni bir bileşen kapalı olarak başlar: önce bir isteği deneyin, sonra açıp sırayı kaydedin.

Bileşenler `shieldon_components` tablosunda tutulur (en fazla 100 adet) ve ayarlarla birlikte önbelleğe alınır (`settings.cache_store`, `settings.cache_ttl`); her sunucu tablonun her sürümü için bir bileşeni bir kez oluşturur ve yalnızca açık olan bileşenler okunur, dolayısıyla hiç bileşen çalıştırmayan bir site bunun için hiçbir maliyet ödemez.

Artık şemaya uymayan bir satır (veritabanında elle düzenlenmiş) neyin yanlış olduğuyla birlikte sayfada listelenir ve oradan silinebilir. Kapalı olduğu sürece hiçbir şey onu okumaz; açık olduğu sürece middleware'den geçen her istek, güvenlik duvarı bir kuralı atlamak yerine kapalı (fail-closed) davrandığı için sayfada silinene kadar 500 hatasıyla başarısız olur; `shieldon:doctor` da o zamana kadar başarısız olur.

Bileşenler sorgu dizesini (query string) veya gövdeyi (body) okuyamaz (bir `Visitor` ikisini de tutmaz). Bir koşulun ifade edemediği her şey için [kendi aşamanızı](extending.md) yazın.

## Bir isteği deneyin

Sayfa, örnek bir isteği (adres, yöntem, yol, user agent, başlıklar) kaydedilmiş sırada veya düzenlenmekte olan sırada çalıştırır ve hangi aşamanın buna karar vereceğini ve nedenini söyler. Yalnızca bellekte denetlenen aşamalar çalışır: saklanan kurallar, güvenilir tarayıcılar, ters DNS kuralı ve filtreler atlanır; böylece bir deneme hiçbir şey saymaz, saklamaz ve aramaz.

## Ayrıca bkz.

- [Nasıl çalışır](how-it-works.md): aşamalar ve kararları.
- [Genişletme](extending.md): bu sayfada görünen kendi aşamalarınız.
- [Bilinen kısıtlamalar](known-limitations.md): REST API ve MCP sunucusu henüz denetim hattını okumaz veya değiştirmez.
