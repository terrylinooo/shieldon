# Genişletme

[Tüm belgeler](README.md)

Shieldon birkaç iyi bilinen noktadan genişletilebilecek şekilde tasarlanmıştır. Bu sayfada kendi aşamanızı yazma ve bunu panel için tanımlama, bir aşamadan engelleme isteme, CAPTCHA sürücüsü ekleme, panelin düzenleyebileceği ayarlar ekleme ve sayaç deposunu veya uyarı bildirimini değiştirme anlatılır.

## Kendi aşamanız

`Shieldon\Core\Inspection\Stage` arayüzünü uygulayın ve sınıfı `shieldon.stages` dizisine ekleyin; sınıf kapsayıcıdan (container) çözümlenir, bu nedenle yapıcısı Laravel'in oluşturabileceği her şeyi isteyebilir ve yalnızca aşama açık olduğunda oluşturulur. Ziyaretçi başına sayım yapıyorsa `Resettable` arayüzünü de uygulayın; böylece çözülen bir CAPTCHA sayımını sıfırlar. Kararlarına `Reason::CustomRule` verin ve ayrıntıda hangi kuralın eşleştiğini belirtin: kayıtlar ve panel her ikisini de gösterir ve yerleşik nedenler yerleşik aşamalara ayrılmış olarak kalır.

[Kural bileşenleri](rule-components.md) sayfasında sınıf adıyla görünür, orada taşınabilir ve kapatılabilir ve sıra kontrolü tarafından asla değerlendirilmez.

```php
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

final class BlockWpLoginProbes implements Stage
{
    public function inspect(Visitor $visitor): ?Verdict
    {
        return str_starts_with($visitor->path, '/wp-login.php')
            ? Verdict::deny(Reason::CustomRule, 'probe for WordPress')
            : null;
    }
}
```

Karar verme işini sonraki aşamaya bırakmak için `null` döndürün. Hiçbir aşama karar vermezse denetim hattının kararı, eylemi `Allow` olan `Verdict::undecided()` olur: bir kararı asla `Verdict::allow()` ile karşılaştırarak değil, `isAllowed()` veya `action` özelliğiyle sınayın.

### Aşamanızı tanımlama

Aşamanıza bir ad, açıklama, seçenekler ve neye karar verdiğini belirtmek için bunun yerine `DescribedStage` arayüzünü uygulayın: statik `describe()` metodu aşama oluşturulmadan okunur; bu yüzden kapalı olan bir aşamanın hiçbir maliyeti yoktur. `id` değeri kaydedilen sıranın adlandırdığı kimliktir (küçük harfle başlayıp küçük harfler, rakamlar, `_`, `.` ve `-` karakterlerinden oluşan en fazla 64 karakter); bu nedenle yayımlandıktan sonra değiştirmeyin; [sıra kontrolü](rule-components.md) aşamayı türüne, kararlarına ve maliyetine göre değerlendirir.

```php
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

final class BlockCountries implements DescribedStage
{
    public function __construct(private GeoIp $geo) {}

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'app.countries',
            name: 'Countries',
            description: 'Denies requests from the blocked countries. One GeoIP lookup in memory.',
            kind: StageKind::Rule,
            verdicts: [Action::Deny],
            cost: StageCost::Memory,
            settings: ['app.countries.'],
            translations: ['zh_TW' => ['name' => '國家']],
        );
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        $country = $this->geo->country($visitor->ip);

        return in_array($country, $this->geo->blocked(), true)
            ? Verdict::deny(Reason::CustomRule, 'country '.$country)
            : null;
    }
}
```

`settings`, seçenekleri olan ayarların anahtar ön eklerini listeler (bunları [kendi `SettingsSchema` tanımınızla](#kendi-ayarlarınız) ekleyin): bu ayarlar Ayarlar sayfasından aşamanın kartına taşınır.

### Engelleme isteme

Bal küpü ve tarama denemelerinin yaptığı gibi bir aşama güvenlik duvarından ziyaretçiyi engellemesini isteyebilir: `Verdict::deny($reason, ban: BanRequest::for(3600))` (veya `BanRequest::forGood()`) döndürün ve bunu `bans: true` ile tanımlayın; böylece sıra kontrolü, ziyaretçileri geçiren bir aşamanın üstünde çalıştığında uyarı verir. `BanRequest::for(3600)->waitingFor(3, 600)` adresten 600 saniye içinde gelen ve sayaç deposunda sayılan üçüncü bu tür isteği bekler. Dahili bir adres asla engellenmez. Engelleme `stage_ban` olarak [uyarı](alerts.md) gönderir; kalıcı bir engel [uç güvenlik duvarlarına](edge-firewalls.md) gönderilir. Laravel dışında `Firewall` sınıfına bir `RequestedBans` verin; bkz. [Laravel olmadan](without-laravel.md).

## Kendi CAPTCHA'nız

`Shieldon\Core\Captcha\CaptchaInterface` arayüzünü uygulayın, kaydedin ve `shieldon.captcha.driver` ile seçin:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

Formu için stil gereken bir sürücü `HasStyles` arayüzünü de uygular; doğrulama düzeni bunları kendi `<style>` etiketine ekler (bkz. [Yapılandırma](configuration.md)).

## Kendi ayarlarınız

Kendi seçeneklerinizi panelde düzenlenebilir hale getirmek için daha fazla anahtarla bir `SettingsSchema` bağlayın:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## Diğer depolar ve kanallar

- Sayaçları başka bir yerde tutmak için kendi `Shieldon\Core\Contracts\CounterStore` uygulamanızı bağlayın. Kural, kayıt ve ayar depoları da aynı şekilde (`RuleRepository`, `LogRepository`, `SettingsRepository`), her biri yalnızca henüz bağlanmamışsa bağlanır.
- Uyarıları herhangi bir bildirim kanalından göndermek için `shieldon.notifications.notification` ayarını `Shieldon\Laravel\Notifications\FirewallAlert` alt sınıfına ayarlayın; bkz. [Uyarılar](alerts.md).

## Ayrıca bkz.

- [Nasıl çalışır](how-it-works.md): aşamanızın katıldığı denetim hattı.
- [Laravel olmadan](without-laravel.md): denetim hattını kendiniz kurma.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): katkıda bulunanlar için tasarım.
