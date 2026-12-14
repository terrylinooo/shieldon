# REST API

[Tüm belgeler](README.md)

`{panel.path}/api/v1` (`/shieldon/api/v1`) altındaki bir REST API, betiklerin ve ajanların panelin yaptıklarını okumasını ve değiştirmesini sağlar. Bu sayfada anahtar oluşturma, API'yi çağırma, sayfalama ve hatalar, sınırlar, OpenAPI belgesi ve paneldeki API belgeleri anlatılır. Yapay zekâ ajanları aynı anahtarları [MCP sunucusu](mcp.md) üzerinden de kullanabilir.

## Neleri kapsar

API; panoyu, kuralları, kayıtları, uç güvenlik duvarlarını (durum, eşitleme, bağlantı testi, engelleme listeleri), yürürlükteki ayarları (salt okunur), denetim kaydını ve [Sistem sayfasının](admin-panel.md) raporunu (`GET /system`, salt okunur, ağ kontrolleri olmadan) okur ve değiştirir. Oturum değil bir API anahtarı alır: çerez yok, CSRF token'ı yok.

Hesaplar, API anahtarları, ayarlar ve uç kimlik bilgileri yalnızca panelde değiştirilir. Orada bir ayarı değiştirmek `settings:update` izni gerektirir; hesapları yönetmek, anahtar oluşturmak, uç kimlik bilgisini değiştirmek ve korumayı gevşeten bir denetim hattı değişikliği ayrıca parolayı (veya bir kodu) yeniden ister ([sudo modu](panel-accounts.md)). Denetim hattı ve kural bileşenleri henüz API'de yer almaz.

API'yi kapatmak için `SHIELDON_API_ENABLED=false` (`shieldon.api.enabled`) ayarlayın; rotalar önbelleğe alınmışsa `php artisan route:cache` komutunu yeniden çalıştırın. `shieldon.api.middleware` anahtar kontrol edilmeden önce çalışır. Anahtarlar panelin kendi hesaplarına aittir; bu nedenle gate modunda API ve API anahtarları sayfası bulunmaz.

## Anahtarlar

![API anahtarları sayfası: yapay zekâ ajanı bağlama veya anahtar oluşturma düğmeleri, hesaplarını, kapsamlarını, sınırlarını, bitiş tarihini ve son kullanımını gösteren anahtarlar tablosu ve MCP sunucusu uç noktası kartı.](../../images/panel-api-keys.png)

Panelin API anahtarları sayfasından (`api_keys:create`; 15 dakikanın ardından parolanızı yeniden ister) bir anahtar oluşturun. Bir ad, bir geçerlilik süresi (başka bir süre seçmezseniz 90 gün, `shieldon.api.key_days`, en fazla `shieldon.api.max_key_days`, 365; yalnızca Sahipler süresiz bir anahtar oluşturabilir), isteğe bağlı olarak kullanılabileceği adresler veya CIDR aralıkları ve kendi dakika başına istek sınırı (en fazla `shieldon.api.max_rate_limit`, 1.000) belirleyin ve kapsamlarını işaretleyin. Yalnızca kendi sahip olduğunuz izinler işaretlenebilir ve başlangıçta yalnızca Görüntüleme işaretlidir; bu yüzden siz daha fazlasını vermedikçe anahtar yalnızca okur. Bir ajan için oluşturulan bir anahtar, yazma işlemleri için bir kişinin onayını da gerektirebilir; bkz. [Yapay zekâ ajanları ve MCP](mcp.md).

Anahtar bir kopyalama düğmesiyle birlikte yalnızca bir kez gösterilir: `shd_` ve anahtarın kimliği, ardından gizli anahtarı. Shieldon gizli anahtarın yalnızca SHA-256 özetini saklar; bu nedenle kaybolan bir anahtar geri okunamaz; yeni bir tane oluşturun ve eskisini iptal edin. `shd_` ön eki, sızdırılan bir anahtarı gizli bilgi tarayıcılarının fark etmesini sağlar (`shd_[a-z0-9]{16}_[A-Za-z0-9]{40}`).

Bir anahtar hiçbir zaman hesabından fazlasını yapamaz: hesabın izinleri her istekte okunur; bu yüzden hesabı bir kapsamı kaybettiği anda anahtar da kaybeder. Süresiz bir anahtar, hesabı artık Sahip olmadığında çalışmayı durdurur. Bir hesabı silmek, anahtarlarını da onunla birlikte iptal eder. Sayfa her anahtarı hesabıyla, kapsamlarıyla (ve hesap bazılarını kaybettiğinde geriye kalanlarla), bitiş tarihiyle ve son kullanımıyla (zaman ve adres) listeler; bir anahtarı iptal etmek (`api_keys:delete`) onu hemen durdurur.

Anahtar oluşturma, iptal etme ve bir anahtarla yapılan her değişiklik, anahtarın ve hesabının adıyla [denetim kaydına](admin-panel.md) girer; reddedilen bir anahtar da aynı şekilde kaydedilir (yanlış gizli anahtar, süresi dolmuş, izin vermediği bir adresten gelen veya hesabı artık Sahip olmayan süresiz bir anahtar).

## API'yi çağırma

```bash
KEY=shd_...   # from the API keys page
API=https://example.com/shieldon/api/v1

# What the key may do.
curl -s "$API/key" -H "Authorization: Bearer $KEY"

# Ban an address for an hour, then lift the ban.
curl -s -X POST "$API/rules" -H "Authorization: Bearer $KEY" \
     -H 'Content-Type: application/json' \
     -d '{"ip": "203.0.113.7", "type": "deny", "seconds": 3600}'
curl -s -X DELETE "$API/rules/203.0.113.7" -H "Authorization: Bearer $KEY"

# The last day's blocked requests from an address, 50 a page.
curl -s -G "$API/logs" -H "Authorization: Bearer $KEY" \
     --data-urlencode "ip=203.0.113.7" --data-urlencode "action=deny" \
     --data-urlencode "since=$(date -u -d '1 day ago' +%FT%TZ)" -d per_page=50

# Push the bans to the edge firewalls now.
curl -s -X POST "$API/edge/sync" -H "Authorization: Bearer $KEY"

# The doctor's checks that did not pass, for monitoring (system:view).
curl -s "$API/system" -H "Authorization: Bearer $KEY" | jq '.health.checks[] | select(.status != "ok")'
```

## Sayfalama ve hatalar

Listeler `page` ve `per_page` (en fazla 100) alır ve `{"data": [...], "meta": {"total", "page", "per_page", "last_page"}}` yanıtını döndürür. Nedeni ne olursa olsun her hata tek bir biçimdedir:

```json
{"error": {"code": "invalid", "message": "\"nope\" is not a valid IP address.", "fields": {"ip": ["\"nope\" is not a valid IP address."]}}}
```

| `code` | Durum | Ne zaman |
|---|---|---|
| `unauthenticated` | 401 | Anahtar yok veya anahtar reddedildi. |
| `forbidden` | 403 | Anahtar, yanıtın adlandırdığı `permission` iznine sahip değil. |
| `not_found` | 404 | |
| `method_not_allowed` | 405 | Yolun kabul ettiği yöntemleri adlandıran bir `Allow` başlığıyla birlikte. |
| `conflict` | 409 | Adresin zaten bir kuralı var. |
| `invalid` | 422 | `fields` ile birlikte. |
| `throttled` | 429 | `retry_after` ile birlikte. |
| `server_error` | 500 | İstisna asla gösterilmez. |

## Sınırlar

- Her anahtar, kendisine ayrı bir sınır verilmemişse dakikada `shieldon.api.rate_limit` (60) istek gönderebilir; yanıtlar `X-RateLimit-Limit` ve `X-RateLimit-Remaining` başlıklarını taşır.
- Bir dakika içinde 20 kez reddedilen anahtar gönderen bir adres, dakikanın geri kalanında geri çevrilir.
- Bir anahtarla yapılan engelleme, MCP sunucusunun [kesin sınırlarına](mcp.md) tabidir: `invalid` ve nedenini söyleyen bir `refusal` (`reserved`, `never_block`, `allowed`, `trusted_bot`, `unchecked`) ile reddedilir veya anahtarın saatlik engelleme sınırını (`shieldon.api.bans_per_hour`, kendisine ayrı bir sınır verilmemişse 20) aştığında `refusal: "limit"` ile `throttled` döndürür.
- Yazma işlemleri bir kişinin onayını gerektiren bir anahtar burada yalnızca okur: sahip olduğu bir yazma işlemi `approval_required: true` ile `forbidden` yanıtı alır (bunu MCP sunucusu üzerinden yapın veya onay gerektirmeyen bir anahtar kullanın).

## OpenAPI belgesi

OpenAPI 3.1 belgesi `/shieldon/api/v1/openapi.json` adresinde (bir anahtarla) sunulur ve [openapi.json](../../3.x/openapi.json) dosyasında tutulur; her işlem kendi iznini `x-shieldon-permission` içinde belirtir.

## Panelde

![API belgeleri sayfası: bu kurulumun temel URL'sini, OpenAPI indirme düğmesini, kimlik doğrulama başlığını ve sayfalama parametrelerini gösteren REST API sekmesi.](../../images/panel-api-docs.png)

Panelin sağ üstündeki **API belgeleri** bağlantısı (`api_keys:view` iznine sahip hesaplar için) aynı belgeyi panelin içinde okunabilir biçimde açar: **REST API** sekmesi bu kurulumun temel URL'sini ve API'nin açık olup olmadığını, nasıl oturum açılacağını, hata biçimini ve sayfalamayı, ardından etikete göre her uç noktayı gereken kapsam, parametreler, gövde ve yanıtlarla birlikte, anahtar yerine `shd_YOUR_KEY` kullanan bir curl örneği ve bir **openapi.json dosyasını indir** düğmesiyle gösterir. Buradaki hiçbir şey istek göndermez. Sayfa panelin dilinde okunur; indirilen belge İngilizce kalır. Panel bunu kendi oturumuyla `GET {panel.path}/api/docs/openapi.json` adresinden okur; bu belge API'nin kopyası ve depoya kaydedilen dosya ile aynı `OpenApi::document()` tarafından, sunucu olarak bu kurulumun URL'siyle oluşturulur. **MCP** sekmesi [Yapay zekâ ajanları ve MCP](mcp.md) sayfasında anlatılır.

## Ayrıca bkz.

- [Yapay zekâ ajanları ve MCP](mcp.md): aynı anahtarlar, yapay zekâ ajanları için.
- [Panel hesapları](panel-accounts.md): bir anahtarın kapsamlarının alındığı izinler.
