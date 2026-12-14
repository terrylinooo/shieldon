# JavaScript çerezi

[Tüm dokümantasyon](README.md)

`CookieFilter`, JavaScript çalıştırmayan istemcileri doğrulamaya tabi tutar.
Bu sayfada filtrenin etkinleştirilmesi, çerezi ayarlayan betik, hangi
isteklerin bu çerezi taşıdığı (AJAX, tek sayfalı uygulamalar, farklı
sunucu adları, API istemcileri) ve filtrenin neleri durduramadığı ele
alınmaktadır. Varsayılan olarak kapalıdır.

## Etkinleştirme

1. `config/shieldon.php` içindeki `stages` dizisinde
   `Filters\CookieFilter::class` satırının yorumunu kaldırın (veya panelin
   [Kural bileşenleri](rule-components.md) sayfasından açın).
2. Korunan her sayfanın kullandığı şablonun `<head>` bölümüne, `@vite` ve
   kendi betiklerinizden önce bileşeni ekleyin:

   ```blade
   <x-shieldon::cookie-script />
   {{-- With a Content-Security-Policy nonce: --}}
   <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />
   ```

   Bu bileşen, çerezi 30 gün boyunca ayarlayan tek bir satır içi betik yazdırır:

   ```html
   <script>document.cookie="ssjd=1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>
   ```

Tarayıcı bundan sonra aynı ana bilgisayara yapılan her istekle (sayfadan
yapılan `fetch` ve XHR çağrıları dahil) bu çerezi gönderir ve istekler geçer.
Çerezi taşımayan istekler istemci başına sayılır: ilk ziyarette henüz çerez
olmayacağından `filters.cookie.window` saniye (bir saat) içinde
`filters.cookie.limit` kadarı (5) geçer; bir sonraki istek doğrulamaya tabi
tutulur ve istemci diğer doğrulanan ziyaretçiler gibi yasaklanır.

## AJAX ve API'ler

Önemli olan isteğin AJAX olup olmaması değil, istemcinin betiği çalıştırıp
çalıştırmadığıdır:

| İstek | Çerez var mı? |
|---|---|
| Betiği yazdıran bir sayfadan yapılan `fetch` / XHR / Inertia / Livewire çağrıları | Evet, aynı ana bilgisayarda. |
| Aynı ana bilgisayarda HTML'si Laravel tarafından oluşturulmayan tek sayfalı bir uygulama | Yalnızca uygulama çerezi kendisi ayarlarsa (aşağıya bakın). |
| Başka bir ana bilgisayardaki ön yüz (`app.example.com` üzerinden `api.example.com` çağrısı) | Hayır: çerez yalnızca sayfanın kendi ana bilgisayarı için ayarlanır. |
| curl, mobil uygulamalar, webhook'lar, diğer sunucular, API istemcileri | Hayır. |

Çereze sahip olmayan istemciler `limit` isteğin ardından doğrulamaya tabi
tutulur; JSON isteyen bir istemci `403` `{"message", "action": "challenge"}`
yanıtı alır ve bir API istemcisi bunu çözemez. Bu nedenle bu tür
istemcilerin kullandığı rotaları `shieldon` ara katman yazılımının dışında
tutun: ara katman yazılımını `web` grubuna eklemek `routes/api.php`
dosyasını zaten dışarıda bırakır. Aşamalar, ara katman yazılımının çalıştığı
her rota için geçerlidir; dolayısıyla filtre yalnızca belirli rotalar için
kapatılamaz.

## Blade tarafından oluşturulmayan bir ön yüz

Blade tarafından oluşturulmayan bir ön yüz, ilk isteğinden önce
`filters.cookie.name` ve `.value` ayarlarındaki ad ve değerle aynı çerezi
ayarlar:

```js
document.cookie = 'ssjd=1; path=/; max-age=2592000; SameSite=Lax' + (location.protocol === 'https:' ? '; Secure' : '');
```

## Neleri durdurmaz?

Çerez bir sır taşımaz ve JavaScript tarafından yazıldığı için `HttpOnly`
olamaz. Çerezi elle ayarlayan bir bot geçer: filtre yalnızca hiç betik
çalıştırmayan istemcileri eler ve sıklık filtresi herkesi saymaya devam
eder.

Laravel olmadan, bileşen yerine `$cookieFilter->script($nonce)` çıktısını
yazdırın.

## Ayrıca bakınız

- [Nasıl çalışır](how-it-works.md): diğer filtreler.
- [CAPTCHA sürücüleri](captcha.md): doğrulamaya tabi tutulan istemcinin
  gördüğü ekran.
