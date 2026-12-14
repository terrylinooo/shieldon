# Uyarılar

[Tüm dokümantasyon](README.md)

Shieldon bir adresi yasakladığında size e-posta, Slack, Discord veya
Telegram üzerinden ek bir paket gerektirmeden haber verir. Bu sayfada
iletim yollarının ayarlanması, test edilmesi, olayların seçilmesi, aşırı
istek koruması ve diğer kanallar üzerinden uyarı gönderilmesi ele
alınmaktadır. Laravel dışında kullanım için [Laravel olmadan](without-laravel.md)
sayfasına bakın.

## İletim yollarını ayarlama

İstediğiniz iletim yollarını `.env` dosyasında tanımlayın, diğerlerini boş
bırakın:

```dotenv
SHIELDON_NOTIFY_MAIL=ops@example.com
SHIELDON_NOTIFY_SLACK_WEBHOOK=https://hooks.slack.com/services/...
SHIELDON_NOTIFY_DISCORD_WEBHOOK=https://discord.com/api/webhooks/...
SHIELDON_NOTIFY_TELEGRAM_TOKEN=123456789:AAE...
SHIELDON_NOTIFY_TELEGRAM_CHAT_ID=-1001234567890
```

`shieldon.notifications.routes` her kanalı kendi iletim yoluna eşler:
`mail` tek bir adres veya adres listesi alır. Hiçbir iletim yolu
ayarlanmadığında hiçbir şey gönderilmez.

Ardından her iletim yoluna bir test uyarısı gönderin:

```bash
php artisan shieldon:alert-test
```

Komut kuyruk kullanmadan hemen gönderim yapar ve her iletim yolu için
uyarının gidip gitmediğini veya neden gitmediğini (örneğin servisin verdiği
yanıt: "Telegram answered with HTTP 400: Bad Request: chat not found" ya da
hangi ayarın hatalı biçimlendirildiği) bildirir. `shieldon:doctor` da
gönderim yapmadan iletim yollarını kontrol eder.

## Olaylar

`notifications.events` uyarı gönderecek olayları listeler:

| Olay | Ne zaman |
|---|---|
| `ban_escalated` | Geçici bir yasaklama kalıcı hâle geldiğinde ([kademeli yükseltme](how-it-works.md)). |
| `temporary_ban` | Doğrulamaya tabi tutulan bir ziyaretçi bir süreliğine yasaklandığında; yoğun bir sitede sık gerçekleşir. |
| `manual_ban` | Bir yönetici bir adresi yasakladığında. |
| `honeypot_ban` | Bir istemci bir [honeypot URL'si](honeypot.md) talep edip yasaklandığında. |
| `probe_ban` | Bir istemci [tarayıcıların denediği yolları](scanner-probes.md) yoklamaya devam edip yasaklandığında; herkese açık her sitede sık gerçekleşir. |
| `stage_ban` | [Kendi yazdığınız bir aşama](extending.md) bir ziyaretçiyi reddedip yasaklama istediğinde. |
| `approval_requested` | Bir API anahtarının yazma işlemi bir kişinin onayını beklediğinde; [Yapay zekâ ajanları ve MCP](mcp.md) sayfasına bakın. |

Varsayılan değerler `ban_escalated` ve `approval_requested` olaylarıdır.
Yönetim panelinin Ayarlar sayfasından liste değiştirilebilir.
`approval_requested` Laravel entegrasyonuna özgüdür (Core'da onay yoktur):
servis sağlayıcı, hangi `SettingsSchema` bağlı olursa olsun bunu ayarın
seçeneklerine ekler; böylece Ayarlar sayfası ve `GET {panel}/api/settings`
onu diğerleriyle birlikte listeler.

## Uyarılar nasıl gönderilir?

- **Kuyruklu.** Uyarılar kuyruğa alınan bildirimlerdir; bu nedenle
  yasaklanan istek hiçbir zaman bir e-posta sunucusunu veya webhook'u
  beklemez. Bunları bir kuyruk işçisi gönderir ve başarısız olan bir
  teslimat işini başarısız sayar; işçinin `--tries` parametresi yeniden
  dener. `notifications.queue` bağlantıyı ve kuyruğu seçer, webhook'lar ise
  yanıt için `notifications.timeout` (5) saniye bekler.
- **Aşırı istek koruması.** Pencere başına her türden bir uyarı gönderilir;
  varsayılan olarak 10 dakikadır (`SHIELDON_NOTIFY_THROTTLE_WINDOW`,
  saniye cinsinden; `null` veya `0` her uyarıyı gönderir). Bundan sonraki
  yasaklamalar sayılır ve pencere bittiğinde kaç tane olduğunu belirten tek
  bir özet gönderilir ("Shop: 37 more temporary bans during this period").
  Özeti gecikmeli bir iş veya o türden bir sonraki yasaklama (hangisi önce
  gelirse) gönderir. `sync` kuyruk bağlantısında gecikmeli iş yoktur: özet
  o türden bir sonraki yasaklamayı bekler ve `lookback` süresi içinde
  (varsayılan olarak altı pencere, bir saat) hiçbiri gelmezse düşürülür.
  Sayaç, sayaçların önbellek deposunda (`shieldon.counters`) tutulur; bu
  nedenle onu paylaşan her işçi ve sunucu sınırı da paylaşır. Pencereler ilk
  yasaklamayı değil saati izler (10:00, 10:10, ...); pencere süresini
  değiştirmek bekleyen özetleri düşürür. İşi en fazla 15 dakika geciktiren
  SQS'te pencereyi o kadar kısa tutun. `approval_requested` hız sınırına
  tabi tutulmaz, çünkü her biri bir karar bekler.
- **Gizli bilgiler.** Webhook URL'leri ve bot belirteci `.env` dosyasında
  kalır. Kuyruğa alınan bildirim yalnızca yapılandırmaya bir işaretçi taşır;
  bu sayede `jobs` veya `failed_jobs` tablolarına asla ulaşmazlar ve
  hatalarda, günlüklerde veya komut çıktılarında asla görünmezler.
- **İfade dili.** İletiler `shieldon.notifications.locale` dilinde veya
  uygulamanın geçerli dilinde gönderilir (İngilizce, Geleneksel Çince,
  Basitleştirilmiş Çince ve Japonca paketle birlikte gelir; değiştirmek için
  `--tag=shieldon-lang` ile yayınlayın). Bir ara katman yazılımı dili
  ziyaretçiye göre değiştiriyorsa `locale` ayarını belirleyin. İletiler her
  yerde düz metindir.

## Telegram

@BotFather ile bir bot oluşturun, grubunuza veya kanalınıza ekleyin (ya da
botla bir sohbet başlatın) ve sohbetin sayısal kimliğini (gruplar ve kanallar
için `-100...`) veya herkese açık bir kanalın `@name` adını kullanın.
`SHIELDON_NOTIFY_TELEGRAM_API_BASE` kendi Bot API sunucunuza işaret eder.
Telegram bir mesajın bildirim göndermesini engelleyemez; bu nedenle
uygulamanızın adındaki bir `@username` ifadesi o üyeye bildirim gönderir;
Discord kimseyi etiketlemez.

## Diğer kanallar

`notifications.notification` ayarını, kendi kanalınızın `to<Channel>()`
yöntemini içeren bir `Shieldon\Laravel\Notifications\FirewallAlert` alt
sınıfına ayarlayın ve iletim yolunu `notifications.routes` içine ekleyin.
Slack, Discord ve Telegram'a gönderilen içeriği değiştirmek için
`toAlert()` yöntemini geçersiz kılın.

Başka her şey için, her yasaklama dinleyebileceğiniz bir olay gönderir;
[Artisan komutları ve facade](artisan.md) ile [fail2ban](fail2ban.md)
örneğine bakın.

## Ayrıca bakınız

- [Yapılandırma](configuration.md).
- [Birden fazla sunucuda çalıştırma](several-servers.md): kuyruk işçileri ve
  paylaşılan sayaç deposu.
