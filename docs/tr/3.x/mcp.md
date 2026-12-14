# Yapay zekâ ajanları ve MCP

[Tüm belgeler](README.md)

Shieldon, `{panel.path}/mcp` (`/shieldon/mcp`) adresinde bir [MCP](https://modelcontextprotocol.io) (Model Context Protocol) sunucusu sunar; böylece Claude Code gibi bir yapay zekâ ajanı veya başka herhangi bir MCP istemcisi, güvenlik duvarının neyi neden engellediğini görebilir ve siz izin verdiğinizde bir adresi engelleyebilir, engelini kaldırabilir veya engelleri uç güvenlik duvarlarına gönderebilir. [REST API](api.md) ile aynı anahtarlar olan bir API anahtarıyla oturum açar ve anahtarın kapsamlarından fazlasını yapamaz. Bu sayfada sunucuyu açma, ajan için anahtar oluşturma, araçlar, onaylar, kesin sınırlar ve bir istemci bağlama anlatılır.

## Sunucuyu açma

Sunucu, Shieldon'un önerdiği ancak zorunlu tutmadığı resmi [laravel/mcp](https://github.com/laravel/mcp) paketi (`^1.4`) üzerine kuruludur:

```bash
composer require laravel/mcp
```

Paket kurulduğunda uç nokta kullanıma hazır olur; paket yoksa veya `SHIELDON_MCP_ENABLED=false` (`shieldon.mcp.enabled`) ayarlıysa `/mcp` rotası hiç tanımlanmaz. Shieldon'u yükselttikten sonra `php artisan migrate` çalıştırın: onay bekleyen istekler `shieldon_approvals` tablosunda tutulur ve anahtarlar iki yeni sütun kazanır.

Rotanın varlığı, rotalar kaydedilirken kararlaştırılır. Uygulama rotaları önbelleğe alıyorsa (`php artisan route:cache` veya `optimize`, çoğu dağıtımda olduğu gibi), `laravel/mcp` kurduktan veya `SHIELDON_MCP_ENABLED` değerini değiştirdikten sonra bu komutu yeniden çalıştırın; yapılandırma da önbelleğe alınmışsa önce `.env` değişikliğini yaptıktan sonra `php artisan config:clear` (veya `config:cache`) çalıştırın. API anahtarları sayfası ve panelin Sistem sayfası uç noktayı bu önbelleğe alınmış rotalardan bildirir; bu sayede rotası olmayan bir uç noktayı asla hazır olarak göstermez ("Önbelleğe alınmış rotalarda yok").

REST API gibi bu uç nokta da durumsuzdur: oturum, çerez veya CSRF token'ı yoktur; her istekte bir anahtar (`Authorization: Bearer shd_...`) gönderilir, anahtarın dakika başına istek sınırı geçerlidir ve anahtarların bulunmadığı gate modunda hiçbir şey sunulmaz. `shieldon.mcp.middleware` anahtar kontrol edilmeden önce çalışır.

## Panelde

Panelin **API anahtarları** sayfasında bir **Yapay zekâ ajanı bağla (MCP)** kartı bulunur (sayfanın üstündeki düğme doğrudan bu karta atlar). Kart şunları gösterir:

- panelin ulaşıldığı adresten, `shieldon.panel.path` (ve `shieldon.panel.domain`) ayarından oluşturulan bu kurulumun uç nokta URL'si;
- sunucunun hazır olup olmadığı, `SHIELDON_MCP_ENABLED=false` ile kapalı olup olmadığı, `laravel/mcp` paketini bekleyip beklemediği (çalıştırılacak `composer require` satırıyla birlikte) veya önbelleğe alınmış rotalarda eksik olup olmadığı;
- önerilen anahtar kurulumu (aşağıda), her birinin gerektirdiği kapsamlarla birlikte araçlar ve anahtar yerine `shd_YOUR_KEY` içeren kopyalanabilir Claude Code komutu ile bir `mcpServers` bloğu.

Bir anahtar oluşturulduktan hemen sonra aynı komut ve blok, yeni anahtar doldurulmuş olarak gösterilir. Bu tek seferliktir: Shieldon yalnızca anahtarın özetini saklar; bu yüzden kart kapatıldıktan sonra anahtar bir daha gösterilemez.

Panelin **API belgeleri** bölümündeki **MCP** sekmesi (sağ üstteki bağlantı, `api_keys:view`) başvuru kaynağıdır: uç nokta ve var olup olmadığı, aktarım (Streamable HTTP) ve anahtar başlığı, istemci kurulumları, güvenlik önlemleri ve kesin sınırlar, sunucunun ajanlara verdiği talimatlar ile başlığı, açıklaması, parametreleri (adı, türü, zorunlu olup olmadığı, açıklaması), gerektirdiği kapsamlar, yazma yapıp yapmadığı, `dry_run` ve onay durumuyla birlikte her araç. Sunucunun kendi araç tanımlarından (`Shieldon\Laravel\Enums\McpTool`, sunucunun kaydettiği liste) oluşturulur; bu nedenle `laravel/mcp` kurulmadan önce bile araçları ve parametrelerini listeler ve neyin eksik olduğunu söyler. Parametreler için Laravel 12.41 veya sonrası gerekir; sekme daha eski bir Laravel sürümünde bunu belirtir. Sekme panelin dilinde okunur; bir ajanın okudukları İngilizce kalır.

## Ajan için anahtar oluşturma

Bir betik için olduğu gibi, anahtarı panelin [API anahtarları](api.md) sayfasında oluşturun:

1. Denetim kaydı ve Onaylar sayfası isteğin kimden geldiğini göstersin diye anahtara ajanın ve çalıştığı yerin adını verin ("Ada'nın dizüstündeki Claude Code").
2. Yalnızca istediğiniz araçların gerektirdiği kapsamları işaretleyin (aşağıda). Başlangıçta Görüntüleme işaretlidir; bu yüzden siz daha fazlasını vermedikçe yeni bir anahtar yalnızca okur.
3. **Yazma işlemleri bir kişinin onayını gerektirsin** seçeneğini işaretli bırakın (varsayılan). Ajanın engelleme, engel kaldırma ve eşitleme istekleri, biri onaylayana kadar Onaylar sayfasında bekler.
4. Geçerlilik süresini kısa tutun, sabitse kullanıldığı adresleri ekleyin ve isterseniz **Saat başına engel** değerini varsayılandan daha düşük bir değere ayarlayın.

Önerilen kurulum, okuma yapan ve onayı açık olan `rules:create` (ve istenirse `rules:delete` veya `edge:sync`) kapsamlı bir anahtardır: ajan kendi başına araştırır ve değişiklik önerir, kararı ise bir kişi verir. Onay işaretini yalnızca tek başına hareket etmesine güvendiğiniz bir ajan için kaldırın; bu durumda bile aşağıdaki kesin sınırlar geçerliliğini korur.

Yazma işlemleri onay gerektiren bir anahtar REST API'de yalnızca okur: onay kuyruğu MCP sunucusuna aittir; bu yüzden aynı anahtar `curl` ile onayı atlayıp yazamaz. Orada denediği bir yazma işlemi 403, `error.approval_required: true` ve bunu bildiren bir mesajla reddedilir.

## Araçlar

| Araç | Ne yapar | Kapsamlar |
|---|---|---|
| `get_dashboard` | Güvenlik duvarının son gün ve günlerde engelledikleri, tuttuğu kurallar, nasıl yapılandırıldığı | `dashboard:view` |
| `search_logs` | En yenisi en üstte, adrese, işleme, nedene ve zamana göre filtrelenmiş güvenlik duvarı kaydı, sayfalar halinde | `logs:view` |
| `list_rules` | Bitiş süreleri ve uçtaki durumlarıyla birlikte kayıtlı izinler ve engeller | `rules:view` |
| `check_ip` | Bir adresin durumu ve bir anahtarın onu engelleyip engelleyemeyeceği | `rules:view` |
| `explain_ip` | Bir adresin neden engellendiği: kuralı (kim veya hangi filtre, ne zamandan beri, ne zamana kadar) ve tek bir cümlede özetlenmiş en son kayıt girdileri | `rules:view`, `logs:view` |
| `get_edge_status` | Uç güvenlik duvarları, yapılandırma sorunları ve son eşitlemeleri (asla bir kimlik bilgisi içermez) | `edge:view` |
| `ban_ip` | Henüz kuralı olmayan bir adresi `seconds` süreliğine veya kalıcı olarak engeller | `rules:create` |
| `unban_ip` | Bir engeli kaldırır ve `reset_counters` false olmadığı sürece filtrelerin sayımlarını sıfırlar | `rules:delete` |
| `sync_edge` | Kalıcı engellerin uç güvenlik duvarlarına eşitlenmesini şimdi kuyruğa alır | `edge:sync` |

Sunucu yalnızca anahtarın kullanabileceği araçları listeler ve hesabın kendi izinleri azaldıkça kapsamları her çağrıda yeniden kontrol eder. Araçlar panelin kendi denetleyicilerini ve Core Actions sınıflarını çağırır; bu nedenle bir ajan panelin gösterdiğini okur ve bir değişiklik aynı kontrollerden geçer.

### Yazma araçları

Her yazma aracı şunları alır:

- `dry_run`: `true` çağrının ne yapacağını (`would`), onay bekleyip beklemeyeceğini ve bir engelleme için anahtarın bu saatte kaç engelleme hakkı kaldığını yanıtlar ve hiçbir şeyi değiştirmez. Deneme çalıştırması için hiçbir şey kaydedilmez.
- `note`: ajanın kendi sözleriyle nedeni (en fazla 500 karakter); onaylayacak kişiye gösterilir.

Yanıt, yapılan işlemle birlikte `status: "done"` veya yazma işlemleri onay gerektiren bir anahtar için isteğin kimliği ve bitiş zamanıyla birlikte `status: "pending"` olur: henüz hiçbir şey yapılmamıştır ve ajan tekrar istememelidir.

Bir ret (kesin bir sınır, zaten kuralı olan bir adres, kaldırılacak engel olmaması, açık uç güvenlik duvarı olmaması), ajanın buna göre hareket edebileceği bir mesaj içeren bir araç hatasıdır.

## Onaylar

![Onaylar sayfası: bir yapay zekâ ajanının API anahtarından gelen bekleyen istekler; her biri önerilen değişikliği, ajanın gerekçesini, anahtarı, ne zaman ve nereden istendiğini, süresinin ne zaman dolacağını ve onaylama ya da reddetme düğmelerini gösterir.](../../images/panel-approvals.png)

Panelin Onaylar sayfası (`approvals:view`) ajanların istediklerini listeler: sözlerle ifade edilen değişiklik, ajanın gerekçesi, anahtar, ne zaman ve nereden istendiği ve isteğin süresinin ne zaman dolacağı. Bir isteği onaylamak (`approvals:update` ve değişikliğin kendi izni; böylece kimse kendi yapamayacağı bir şeyi onaylayamaz) değişikliği hemen yapar ve onaylayan kişinin adıyla kaydeder; reddetmek ise hiçbir şey yapmaz. Her istek bir kez karara bağlanır. Operatör ve Yönetici hazır ayarları onaylayabilir; Görüntüleyiciler listeyi görebilir.

Kimsenin sayfayı izlemesi gerekmez: her istek geldiği anda anahtarı, değişikliği, adresi ve ajanın gerekçesini adlandırarak sayfaya bir bağlantıyla [uyarı kanallarına](alerts.md) gönderilir. Bu, varsayılan olarak açık olan `approval_requested` olayıdır; durdurmak için bunu `notifications.events` (yapılandırma veya Ayarlar sayfası) içinden çıkarın. Her biri karar beklediği için bu uyarılar hız sınırına takılmaz. Bağlantı `app.url` altındadır; bu nedenle uygulamanın sunulduğu tüm alt dizinleri buna dahil edin. Her istek ayrıca kendi dinleyiciniz için `Shieldon\Laravel\Events\ApprovalRequested` olayını da gönderir. Kurulu bir kanal yoksa hiçbir şey gönderilmez ve isteklerin süresi görülmeden dolar; bu nedenle onayı açık anahtarlar dağıtmadan önce bir kanal kurun.

Bir anahtarın aynı anda bekleyen en fazla 50 isteği olabilir (karara bağlanan veya süresi dolan bir istek yerini boşaltır); birlikte gönderilen isteklerin bunu aşamaması için bir kilit altında sayılır. Kilit, tüm sunucuların paylaşması gereken ayarlar önbellek deposunda tutulur: `redis` veya `database` (`file` yalnızca tek ana bilgisayarda; asla `array` değil).

Onaylanan bir istek çalıştırılmadan önce yeniden kontrol edilir: anahtar hala var olmalı, süresi dolmamış olmalı ve kapsamı tutmalıdır; değişiklik de kesin sınırlar dahil hala mümkün olmalıdır. Aksi halde başarısız olarak işaretlenir, hiçbir şey yapılmaz ve sayfa nedenini söyler. `shieldon.mcp.approval_minutes` (1440, bir gün) içinde karara bağlanmayan bir isteğin süresi dolar. `shieldon:prune` komutu `shieldon.mcp.approval_retention_days` (30) günden daha önce karara bağlanan veya süresi dolan istekleri siler; denetim kaydı ise kararları saklar.

## Kesin sınırlar

Hiçbir anahtar, kapsam veya onay hem MCP sunucusunda hem de REST API'de bunları aşamaz. Bir anahtar şunları asla engelleyemez:

- özel veya ayrılmış bir aralık (RFC 1918, loopback, link-local, belgeleme ve diğer özel amaçlı aralıklar, IPv4 ve IPv6);
- `shieldon.edge.never_block` içindeki bir adres: sunucunun kendi adresleri, yük dengeleyicileri, ofis;
- ayarlarda izin listesinde bulunan veya izin kuralı olan izinli bir adres;
- `edge.skip_trusted_bots` ne derse desin, DNS ile doğrulanmış güvenilir bir tarayıcı, arama motoru veya sosyal ağ botu (`TrustedBotRule`).

Bu listeler okunamıyorsa, okunana kadar bir anahtarla yapılan her engelleme reddedilir. Ayrıca her anahtar saatte en fazla `shieldon.api.bans_per_hour` (20) veya kendisine verilen sayı kadar (0 ile 1000 arası; hiç engel için 0) engelleme yapabilir; bunu aştığında saat dolana kadar engelleme reddedilir (REST API'de `Retry-After` ile 429). Deneme çalıştırması sayılmaz. Onay açıkken her engelleme, daha sonra onaylansa da reddedilse de süresinin dolmasına bırakılsa da istendiği anda sayılır: sınır, bir ajanın kaç engelleme önerebileceğini de kapsar. Panelden engelleme yapan kişiler bu sınırlara tabi değildir: neyi engellediklerini görürler.

`check_ip`, bir adresin korumalı olup olmadığını (`never_banned_by_keys`) ajana önceden söyler; böylece ajanın denemesine gerek kalmaz.

## Denetim kaydı

MCP sunucusu üzerinden yapılan her değişiklik, anahtarla yapılmış olarak (genel kimliği, adı ve hesabı) [denetim kaydına](admin-panel.md) yazılır: engellemenin, engel kaldırmanın veya eşitlemenin kendisi, her onay isteği (`approvals.request`) ve kesin bir sınırın reddettiği her engelleme (`rules.ban_refused`). Kararlar kararı veren kişinin adıyla kaydedilir (`approvals.approve`, `approvals.reject`, `approvals.approve_failed`) ve bir onayın yaptığı değişiklik geldiği isteği adlandırır.

## İstemci bağlama

Uç nokta MCP'nin Streamable HTTP aktarımını konuşur. Kendi makinenizin dışında HTTPS kullanın: anahtar bir başlıkta taşınır.

**Claude Code**

```bash
claude mcp add --transport http shieldon https://example.com/shieldon/mcp \
  --header "Authorization: Bearer $SHIELDON_KEY"
```

Veya anahtarın depodan uzak durması için ortam değişkeninden okuyan projenin `.mcp.json` dosyasında:

```json
{
  "mcpServers": {
    "shieldon": {
      "type": "http",
      "url": "https://example.com/shieldon/mcp",
      "headers": {
        "Authorization": "Bearer ${SHIELDON_KEY}"
      }
    }
  }
}
```

**Diğer istemciler.** Streamable HTTP konuşabilen ve başlık gönderebilen herhangi bir MCP istemcisi aynı şekilde çalışır: yukarıdaki URL ve `Authorization: Bearer shd_...`. Yalnızca stdio konuşan bir istemci ise `mcp-remote` gibi bir köprü üzerinden ulaşabilir (bazı istemciler argümanları boşluklara göre böldüğü için başlık iki nokta üst üsteden sonra boşluk olmadan bir ortam değişkeni üzerinden geçirilir):

```json
{
  "mcpServers": {
    "shieldon": {
      "command": "npx",
      "args": ["mcp-remote", "https://example.com/shieldon/mcp", "--header", "Authorization:${SHIELDON_AUTH}"],
      "env": { "SHIELDON_AUTH": "Bearer shd_..." }
    }
  }
}
```

Ardından örneğin şunu sorun: "203.0.113.7 dün neden engellendi?" veya "Son bir saatte nelerin engellendiğine bak ve en kötü ihlalciler için engelleme öner." Onay açıkken engellemeler onaylamanız için Onaylar sayfasında görünür.

## Anahtarı güvende tutma

- Anahtara bir parola gibi davranın: onu bir ortam değişkeninde veya gizli bilgi deposunda tutun, asla depoya gönderilen bir dosyada değil. `shd_` ön eki gizli bilgi tarayıcılarının sızan bir anahtarı tespit etmesini sağlar; API anahtarları sayfasından iptal ettiğinizde hemen durur.
- Ajan ve makine başına bir anahtar kullanın; böylece birini iptal etmek yalnızca o ajanı durdurur ve denetim kaydı onları birbirinden ayırır.
- Bir ajan güvenilmeyen metinleri (kayıt yolları, user agent'lar) okur; onay açıkken bir kayda enjekte edilen bir istem en fazla bir kişinin okuyacağı bir değişiklik önerebilir.

## Ayrıca bkz.

- [REST API](api.md): anahtarlar ve HTTP üzerinden aynı işlemler.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md#panel-api-docs-and-the-mcp-catalog): katkıda bulunanlar için araç kataloğunun ve API belgelerinin nasıl oluşturulduğu.
