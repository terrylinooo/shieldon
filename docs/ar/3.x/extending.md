# التوسيع والتخصيص

[جميع الوثائق](README.md)

صُمِّم Shieldon ليكون قابلًا للتوسيع عند نقاط محددة وواضحة. تتناول هذه الصفحة كتابة مرحلة فحص خاصة بك ووصفها للوحة التحكم، وطلب الحظر من داخل مرحلة، وإضافة مشغّل CAPTCHA، وإضافة إعدادات يمكن للوحة تعديلها، واستبدال مخزن العدّادات أو إشعار التنبيه.

## مرحلتك الخاصة

نفّذ الواجهة `Shieldon\Core\Inspection\Stage` وأضف الصنف إلى `shieldon.stages`؛ إذ يُحلّ من حاوية الخدمات (container)، بحيث يمكن لدالته البانية طلب أي شيء يستطيع Laravel إنشاءه، وذلك فقط عندما تكون المرحلة مفعَّلة. ونفّذ `Resettable` أيضًا إذا كانت المرحلة تعدّ لكل زائر، بحيث يصفّر اجتياز CAPTCHA عدّادها. أعطِ أحكامها `Reason::CustomRule` واذكر القاعدة التي تطابقت في التفاصيل: إذ تعرض السجلات واللوحة كليهما، بينما تبقى الأسباب المدمجة للمراحل المدمجة.

تظهر المرحلة في صفحة [مكونات القواعد](rule-components.md) باسم صنفها، ويمكن تحريكها وتعطيلها من هناك، ولا تخضع أبدًا لفحص الترتيب.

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

أرجِع `null` لترك القرار للمرحلة التالية. وعندما لا تحسم أي مرحلة، يكون حكم سلسلة الفحص هو `Verdict::undecided()` الذي إجراؤه `Allow`: اختبر الحكم عبر `isAllowed()` أو خاصية `action`، ولا تقارنه أبدًا بـ `Verdict::allow()`.

### وصف مرحلتك

لمنحها اسمًا ووصفًا وخياراتها وما تقرره، نفّذ `DescribedStage` بدلًا من ذلك: تُقرأ دالتها الساكنة `describe()` دون إنشاء كائن المرحلة، فلا تكلّف المرحلة المعطَّلة شيئًا. المعرّف `id` هو ما يذكره الترتيب المحفوظ (حرف إنجليزي صغير، ثم أحرف صغيرة وأرقام و`_` و`.` و`-`، بحد أقصى 64)، لذا حافظ عليه ثابتًا بعد الإطلاق؛ ويحكم [فحص الترتيب](rule-components.md) على المرحلة حسب نوعها وأحكامها وتكلفتها.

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

تسرد `settings` بادئات مفاتيح الإعدادات التي تمثّل خيارات هذه المرحلة (أضفها عبر [`SettingsSchema` الخاصة بك](#إعداداتك-الخاصة)): فتنتقل من صفحة الإعدادات إلى بطاقة المرحلة.

### طلب الحظر

يمكن للمرحلة أن تطلب من جدار الحماية حظر الزائر، كما تفعل مصيدة المتسللين واستطلاعات الماسحات: أرجِع `Verdict::deny($reason, ban: BanRequest::for(3600))` (أو `BanRequest::forGood()`)، وصِفها بالخاصية `bans: true` حتى يحذّر فحص الترتيب عندما تعمل فوق مرحلة تسمح للزوار بالمرور. ينتظر `BanRequest::for(3600)->waitingFor(3, 600)` الطلب الثالث من النوع نفسه من العنوان خلال 600 ثانية، محسوبًا في مخزن العدّادات. ولا يُحظر العنوان الداخلي أبدًا. ويُرسَل [تنبيه](alerts.md) بالحظر بوصفه `stage_ban`؛ كما يُدفع الحظر الدائم إلى [جدران حماية الحافة](edge-firewalls.md). وخارج Laravel، مرّر إلى `Firewall` كائن `RequestedBans`؛ انظر [الاستخدام دون Laravel](without-laravel.md).

## CAPTCHA الخاصة بك

نفّذ `Shieldon\Core\Captcha\CaptchaInterface` وسجّلها ثم اخترها عبر `shieldon.captcha.driver`:

```php
use Shieldon\Laravel\Captcha\CaptchaManager;

$this->app->make(CaptchaManager::class)->extend('hcaptcha', fn ($app) => new HCaptcha(/* ... */));
```

وإذا كان نموذج المشغّل يحتاج إلى أنماط CSS، فينفّذ `HasStyles` أيضًا؛ إذ يضع تخطيط صفحة التحقق تلك الأنماط داخل وسم `<style>` الخاص به (انظر [التهيئة](configuration.md)).

## إعداداتك الخاصة

اربط `SettingsSchema` بمفاتيح إضافية لجعل خياراتك الخاصة قابلة للتعديل في اللوحة:

```php
SettingsSchema::defaults()->with(new Setting('my.option', SettingType::Int, min: 1))
```

## المخازن والقنوات الأخرى

- اربط نسختك الخاصة من `Shieldon\Core\Contracts\CounterStore` لحفظ العدّادات في مكان آخر. وتُربط مستودعات القواعد والسجلات والإعدادات بالطريقة نفسها (`RuleRepository`، `LogRepository`، `SettingsRepository`)، كلٌّ منها فقط إذا لم يكن مربوطًا بعد.
- اضبط `shieldon.notifications.notification` على صنف فرعي من `Shieldon\Laravel\Notifications\FirewallAlert` لإرسال التنبيهات عبر أي قناة إشعارات؛ انظر [التنبيهات](alerts.md).

## انظر أيضًا

- [كيف يعمل](how-it-works.md): سلسلة الفحص التي تنضم إليها مرحلتك.
- [الاستخدام دون Laravel](without-laravel.md): بناء سلسلة الفحص بنفسك.
- [ARCHITECTURE.md](../../3.x/design/ARCHITECTURE.md): التصميم المعماري، للمساهمين.
