# Başka siteler için yapılan istekleri yasaklama

[Tüm dokümantasyon](README.md)

[Honeypot](honeypot.md) ve [tarayıcı yoklamaları](scanner-probes.md),
sitenizin hiçbir ziyaretçisinin istemeyeceği bir URL'yi talep eden istemciyi
yasaklar. Bu sayfada, bir tarayıcının başka bir site için yaptığı isteğin
neden varsayılan olarak reddedildiği hâlde yasaklanmadığı, bu istekleri de
yasaklayan anahtarın neleri yakaladığı ve maliyetinin ne olduğu açıklanmaktadır.

## Risk

Her iki URL de herkese açıktır; dolayısıyla herkes bir sayfaya ekleyebilir:
örneğin bir forumdaki `<img src="https://your-site/.env">` etiketi, sayfayı
okuyan her kullanıcının tarayıcısının kendi IP adresinden bu isteği yapmasına
neden olur. Bu istekleri yasaklamak, herhangi bir sayfanın sizin
ziyaretçilerinizi yasaklayabilmesine yol açardı.

## Tarayıcıların gönderdiği bilgiler

Tarayıcılar bir isteğin nereden geldiğini `Sec-Fetch-Site` başlığında belirtir:

| Değer | İstek |
|---|---|
| `same-origin` | Kendi sayfalarınızdan. |
| `none` | Doğrudan yazılan bir adres veya yer imi. |
| `same-site` | Aynı sitenin başka bir kökeninden (kardeş alt alan adı). |
| `cross-site` | Başka herhangi bir siteden. |

Varsayılan olarak başka bir site veya köken için yapılan bir istek
(`cross-site` veya `same-site`) reddedilir ve günlüğe kaydedilir, ancak
kimseyi yasaklamaz. Her iki aşamanın da bu istekleri yasaklamak için ayrı
bir anahtarı vardır: `honeypot.ban_cross_site` ve `probes.ban_cross_site`
([Kural bileşenleri](rule-components.md) sayfasındaki ilgili aşama kartında
*Başka siteler için yapılan istekleri yasakla* seçeneği); her ikisi de
varsayılan olarak kapalıdır.

## Anahtar

- **Kapalı** (varsayılan): URL'yi sayfasına gömerek hiç kimse
  ziyaretçilerinizi yasaklatamaz. Ancak bu başlık istemcinin beyanına
  dayandığı için, her istekle `Sec-Fetch-Site: cross-site` gönderen bir
  tarayıcı her seferinde reddedilir ve hiçbir zaman yasaklanmaz.
- **Açık**: Bu tür tarayıcılar yasaklanır; ancak aynı şekilde, herhangi bir
  sitedeki bir sayfanın bu URL'yi istemesine neden olduğu (bir görsel, bir
  bağlantı ping'i, bir ön getirme veya tıklanan bir bağlantı yoluyla) her
  ziyaretçi de o sayfa yayında kaldığı sürece yasaklanır.

Anahtar yalnızca `cross-site` değerini sahteleyen basit tarayıcıları yakalar.
Doğrudan yazılmış bir adresin gönderdiği başlıkları (`Sec-Fetch-Site: none`
ve `Sec-Fetch-Dest: document`) gönderen bir tarayıcı, anahtar ne şekilde
ayarlanırsa ayarlansın her seferinde reddedilir ve günlüğe kaydedilir, ancak
hiçbir zaman yasaklanmaz: URL'yi tarayıcıya yapıştıran bir kişi de aynı
başlıkları gönderir.

## Neden iki ayrı anahtar var?

Anahtarlar ayrıdır çünkü riskleri farklıdır. Bir yoklama yolu herkes
tarafından bilinir, bu nedenle herhangi bir sayfa bunu gömebilir. Bir
honeypot tuzağı ise betiklerinizin içinde gizlidir ve bir sayfanın bunu
bulmak için önce paket dosyanızı okuması gerekir; honeypot anahtarını açmanın
maliyeti daha düşüktür. Bu tür tarayıcılar sizi söz konusu riskten daha fazla
rahatsız etmediği sürece yoklamaların anahtarını kapalı bırakın.

`Sec-Fetch-*` göndermeyecek kadar eski bir tarayıcı (2023 öncesi Safari),
anahtarın durumundan bağımsız olarak bir tarayıcı gibi yasaklanır.

## Ayrıca bakınız

- [Honeypot](honeypot.md): honeypot'un yasaklama yapmadan reddettiği diğer
  isabetler.
- [Tarayıcı yoklamaları](scanner-probes.md).
