# الاستخدام دون Laravel

[جميع الوثائق](README.md)

لا تحتاج `Shieldon\Core` إلا إلى PHP وواجهات PSR، لذا يعمل Shieldon أيضًا في WordPress أو أي تطبيق PHP. تبني المراحل والمخازن وكائن `Firewall` بنفسك، ثم تتصرف بناءً على الحكم الصادر. تعرض هذه الصفحة وحدة تحكم أمامية (front controller) بلغة PHP صافية، ثم تضيف مصيدة المتسللين، واستطلاعات الماسحات، وتنبيهات الحظر، ومزامنة جدار حماية الحافة، واستخراج عنوان IP الحقيقي للعميل خلف شبكة حافة، وتختم بملاحظات لـ WordPress.

- [وحدة تحكم أمامية](#وحدة-تحكم-أمامية)
- [مصيدة المتسللين](#مصيدة-المتسللين)
- [استطلاعات الماسحات](#استطلاعات-الماسحات)
- [التنبيهات](#التنبيهات)
- [جدار حماية الحافة](#جدار-حماية-الحافة)
- [WordPress](#wordpress)

## وحدة تحكم أمامية

وحدة تحكم أمامية بلغة PHP صافية مع المخازن في SQLite:

```php
use Shieldon\Core\Enums\ChallengeOutcome;
use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Captcha\ImageCaptcha;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Firewall;
use Shieldon\Core\Http\VisitorFactory;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Core\Storage\Pdo\PdoRuleRepository;
use Shieldon\Core\Storage\Pdo\PdoSchema;

require __DIR__.'/vendor/autoload.php';

$config = require __DIR__.'/../app-config.php'; // your own settings, outside the web root

$db = new Database(new PDO('sqlite:/var/lib/myapp/shieldon.sqlite'));
// Once, when installing, and again after an upgrade (it adds what is missing): (new PdoSchema($db))->create();

$clock = new SystemClock;
$rules = new PdoRuleRepository($db, $clock);
$counters = new PdoCounterStore($db, $clock);

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']), // e.g. ['127.0.0.1', '203.0.113.7']
    new RuleListRule($rules, $clock),
    new UserAgentRule(deny: ['Ahrefs', 'MJ12bot']),
    new FrequencyFilter($counters, $clock, perSecond: 5, perMinute: 60),
]);

$firewall = new Firewall($pipeline, temporaryBans: new TemporaryBans($rules, $clock, seconds: 3600));

session_start();
// List your load balancer or CDN here, or the client IP is REMOTE_ADDR.
$visitor = (new VisitorFactory(trustedProxies: []))->fromGlobals();
$verdict = $firewall->inspect($visitor);

if ($verdict->action === Action::Challenge) {
    // A random secret of at least 16 bytes. Or ProofOfWorkCaptcha or
    // SliderCaptcha, with the same arguments. A driver that implements
    // HasStyles (the slider) needs $captcha->styles() in a <style> in
    // the page's <head>, with the CSP nonce if there is one.
    $captcha = new ImageCaptcha($config['captcha_secret'], $counters, $clock);
    $retry = $_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['shieldon_challenge']);

    if ($retry) {
        $outcome = (new ResolveChallenge($rules, $pipeline))($visitor, $captcha, $_POST);

        if ($outcome === ChallengeOutcome::Passed) {
            header('Location: '.$_SERVER['REQUEST_URI'], true, 303);
            exit;
        }
    }

    http_response_code(403);
    echo '<form method="post"><input type="hidden" name="shieldon_challenge" value="1">',
        // Also: the CSP nonce, and texts by driver ("image.label",
        // "pow.working", "noscript"; see FormOptions) instead of English.
        $captcha->form($visitor, new FormOptions('en', retry: $retry)),
        '<button>Continue</button></form>';
    exit;
}

if (! $verdict->isAllowed()) {
    $retryAfter = $verdict->visibleContext()['retry_after'] ?? null;

    if ($retryAfter !== null) {
        header('Retry-After: '.$retryAfter);
    }

    http_response_code($verdict->action === Action::Queue ? 503 : 403);
    exit('Access denied.');
}

// ... your application
```

### ملاحظات

- تعمل مخازن PDO مع MySQL وMariaDB وPostgreSQL وSQLite؛ يجب أن يرمي الاتصال استثناءً عند الأخطاء (وهو الافتراضي منذ PHP 8). والوسيط الثاني لـ `Database` هو بادئة الجداول (`shieldon_` افتراضيًا).
- مع ذاكرة تخزين مؤقت PSR-16، استخدم `SimpleCacheCounterStore` للعدّادات بدلًا من ذلك. وتنشئ `VisitorFactory::fromServerRequest()` الزائر من طلب PSR-7، كما يتيح `Psr18FormPoster` التحقق من reCAPTCHA وTurnstile عبر أي عميل PSR-18.
- مرّر مرسِل أحداث PSR-14 إلى `Firewall` والإجراءات لتسجيل الزوار المحظورين أو إرسال التنبيهات (انظر [التنبيهات](#التنبيهات)). وتوفّر `Shieldon\Core\Dispatch\EventDispatcher` تنفيذًا بسيطًا إذا لم يكن لدى منصتك مرسِل أحداث. وتضم المخازن في `Shieldon\Core\Storage` الصنف `PdoLogRepository` للسجلات.
- جدولْ `PruneExpired` (القواعد المنتهية الصلاحية والسجلات القديمة) و`PdoCounterStore::prune()` (العدّادات المنتهية الصلاحية) بدلًا من تشغيلهما مع الطلبات، على خادم واحد.
- على عدة خوادم، شارِك قاعدة البيانات ومخزن العدّادات؛ انظر [التشغيل على عدة خوادم](several-servers.md).
- اختبر الحكم باستخدام `$verdict->isAllowed()`؛ انظر [التوسيع والتخصيص](extending.md) لمعرفة السبب.
- مع مرشِّح ملف تعريف ارتباط JavaScript، اطبع `$cookieFilter->script($nonce)` داخل `<head>` في صفحاتك؛ انظر [ملف تعريف ارتباط JavaScript](javascript-cookie.md).

## مصيدة المتسللين

أنشئ ملف الفخاخ مرة واحدة عبر `TrapGenerator` واحفظه عبر `TrapFile`، وضع `HoneypotRule` في سلسلة الفحص أسفل قاعدة IP والقواعد المحفوظة، وأعطِ `Firewall` كائن `RequestedBans` لحفظ عمليات الحظر التي تطلبها المرحلة (وسيط مسمّى: وهو الوسيط الأخير). يجب أن يرسل موجّه المسارات مسار كل فخ إلى جدار الحماية (لأي طريقة HTTP)، ويجب أن يضع البناء المسارات في نصوصك البرمجية (`TrapFile::load()?->traps`، وهي قائمة من كائنات `Trap` يمثّل `path` فيها عنوان URL؛ وتكون `null` عندما يكون الملف مفقودًا أو غير صالح):

```php
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapGenerator;
use Shieldon\Core\Inspection\Rules\HoneypotRule;
use Shieldon\Core\Rules\RequestedBans;

$traps = new TrapFile(__DIR__.'/../shieldon-honeypot.json');
// Once: $traps->write((new TrapGenerator)->generate(12)); // the default keywords

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']),
    new RuleListRule($rules, $clock),
    // null bans for good. No crawler is spared: pass crawlers (TrustedBot::defaults())
    // only with a TrustedBotRule above that denies impostors.
    new HoneypotRule($traps, banSeconds: 86400),
    // ...
]);

$firewall = new Firewall(
    $pipeline,
    temporaryBans: new TemporaryBans($rules, $clock, seconds: 3600),
    requestedBans: new RequestedBans($rules, $clock),
);
```

يمكن لأي مرحلة من مراحلك طلب الحظر بالطريقة نفسها: أرجِع `Verdict::deny($reason, ban: BanRequest::for(3600))` (أو `BanRequest::forGood()`)، وصِفها بالخاصية `bans: true` حتى يحذّر فحص الترتيب عندما تعمل فوق مرحلة تسمح للزوار بالمرور. ينتظر `BanRequest::for(3600)->waitingFor(3, 600)` الطلب الثالث من النوع نفسه من العنوان خلال 600 ثانية؛ ويعدّها `RequestedBans` في مخزن العدّادات الذي تعطيه إياه، أو يحظر من الطلب الأول إذا لم يُمرَّر مخزن عدّادات.

## استطلاعات الماسحات

تعيد `DefaultCatalogue::groups()` الكتالوج المضمَّن باستثناء المجموعات المعطَّلة افتراضيًا (`php_files`)؛ مرّر الأسماء المراد استبعادها بدلًا من ذلك، أو أضف مجموعاتك الخاصة. لا يفحص `ProbeRule` إلا الطلبات التي تصل إليه، لذا شغّل جدار الحماية على كل طلب، أو على الأقل على الطلبات التي يردّ عليها موجّه المسارات برمز 404. مرّر `AppRoutes` (دالة واحدة: المسار الذي يستجيب لمسار الزائر، أو `null`) لتتقدّم مساراتك على الأنماط؛ وتأخذ `StaticAppRoutes` قائمة مسارات مكتوبة كأنماط. أبقِ مسارات التطبيق الخاصة هناك واستخدم `exceptions` في الكتالوج للبقية (صفحة يخدمها خادم الويب، أو رابط قديم ما زال عاملًا)؛ فيمرّ الطلب في كلتا الحالتين:

```php
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Probes\StaticAppRoutes;
use Shieldon\Core\Rules\RequestedBans;

$probes = new ProbeCatalogue(
    // The groups in the order they are tried, your own patterns first.
    ['custom' => ['/old-admin/'], ...DefaultCatalogue::groups([DefaultCatalogue::PHP_FILES, 'devices'])],
    exceptions: ['/blog/wp-content/'],
);

$pipeline = new InspectionPipeline([
    new IpRule(allow: $config['ip_allow']),
    new RuleListRule($rules, $clock),
    // A ban of a day at the third probe within 10 minutes; banCrossSite: true
    // also bans what a browser requested for another site.
    new ProbeRule($probes, banSeconds: 86400, banAfter: 3, banWindow: 600, routes: new StaticAppRoutes(['/info.php', '/admin/'])),
    // ...
]);

$firewall = new Firewall(
    $pipeline,
    // The counter store counts the probes before the ban, an IPv6 client by its /64.
    requestedBans: new RequestedBans($rules, $clock, $counters, ipv6Prefix: 64),
);
```

## التنبيهات

ترسل Core تنبيهات الحظر إلى webhook في Slack أو Discord وإلى محادثة Telegram عبر أي عميل HTTP متوافق مع PSR-18، مثل `composer require guzzlehttp/guzzle` (كما يوفّر Guzzle مصانع PSR-17) أو `symfony/http-client` مع `nyholm/psr7`. اربطها بأحداث جدار الحماية:

```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Alerts\AlertChannels;
use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Alerts\Psr18WebhookPoster;
use Shieldon\Core\Alerts\SendBanAlerts;
use Shieldon\Core\Dispatch\EventDispatcher;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Events\VisitorBlocked;

// A short timeout: the request that caused the ban waits for the channels.
// No redirects: a webhook never redirects, and following one would post
// the alert to another host.
$factory = new HttpFactory;
$poster = new Psr18WebhookPoster(new Client(['timeout' => 3, 'allow_redirects' => false]), $factory, $factory);

// Only the channels you configured: an empty or missing setting leaves its
// channel out. A malformed one (a token with a typo) costs its own channel,
// logged, not the request. Telegram needs both its token and the chat id.
$channels = AlertChannels::fromSettings($poster, [
    'slack_webhook_url' => getenv('SHIELDON_SLACK_WEBHOOK_URL') ?: null,
    'discord_webhook_url' => getenv('SHIELDON_DISCORD_WEBHOOK_URL') ?: null,
    'telegram_bot_token' => getenv('SHIELDON_TELEGRAM_BOT_TOKEN') ?: null,
    'telegram_chat_id' => getenv('SHIELDON_TELEGRAM_CHAT_ID') ?: null,
]);

$alerts = SendBanAlerts::throttled(
    $channels,
    // One alert per kind every 10 minutes, then "N more bans during this period".
    new AlertThrottle($counters, $clock, window: 600),
    new AlertComposer(site: 'example.com', timezone: 'Asia/Taipei'),
    kinds: [AlertKind::BanEscalated, AlertKind::TemporaryBan, AlertKind::ManualBan],
);

// The alerts' listeners and your own, such as a log of blocked visitors.
$logBlocked = fn (VisitorBlocked $event) => error_log('Shieldon blocked '.$event->visitor->ip);
$events = new EventDispatcher($alerts->listeners(), [VisitorBlocked::class => [$logBlocked]]);

$firewall = new Firewall($pipeline, $events, new TemporaryBans($rules, $clock, seconds: 3600));
$ban = new BanIp($rules, $clock, $events); // manual bans alert too
```

- احفظ عناوين webhook ورمز البوت في إعداداتك خارج مجلد الويب الجذري: فهي أسرار. ولا تظهر أبدًا فيما ترميه المرسِلات من استثناءات أو تسجله، ولا في مخرجات `var_dump()` أو `print_r()` لها، كما ترفض المرسِلات استدعاء `serialize()`. تحتفظ المرسِلات بها داخل `Shieldon\Core\Alerts\Secret` التي تتولى ذلك؛ ويمكن لمرسِل خاص بك حفظ سره بالطريقة نفسها.
- ترمي الدالة البانية للمرسِل استثناء `InvalidAlertSetting` (وهو `InvalidArgumentException` يسمي `key` فيه الإعداد، مثل `telegram_bot_token`) عندما يكون عنوان URL أو الرمز أو معرّف المحادثة مشوّه الصيغة (مثل عنوان `http://`، أو عنوان يحوي اسم مستخدم أو كلمة مرور، أو رمز فيه خطأ مطبعي). ويلتقط `AlertChannels::fromSettings()` ذلك: تُستبعَد القناة، ويُكتب الخطأ في سجل أخطاء PHP (أو إلى وسيطه الثالث، وهو دالة إغلاق `report`)، وتستمر القنوات الأخرى والطلب. كما يترك الإعداد الفارغ أو المفقود قناته بهدوء؛ بينما يُبلَّغ عن قناة Telegram التي تحوي أحد إعدادَيها فقط. وتُهمَل المفاتيح الأخرى بحيث يمكنك تمرير مصفوفة إعداداتك كلها، كما يوجّه `telegram_api_base` مرسِل Telegram إلى خادم Bot API خاص بك أو وكيل. ولقنواتك الخاصة، يقبل `AlertChannels::build()` دالة إغلاق لكل قناة بالاسم ويلتقط الأخطاء بالطريقة نفسها. ويجب ألا يكون اسم القناة فارغًا أو رقمًا أو يبدأ بـ `@`؛ ويستبعد `build()` مثل هذه القناة بالطريقة نفسها.
- يرمي كل من `AlertComposer` (منطقة زمنية غير معروفة)، و`AlertThrottle` (`window` أو `lookback` أقل من واحد، أو `lookback` فوق 1000، أو حاصل ضرب `window` في `lookback + 1` أطول من 366 يومًا، أو `scope` مشوّه)، و`SendBanAlerts` (نوع غير معروف) الاستثناء `InvalidAlertSetting` أيضًا، عن قصد، حتى لا يُستبدل خطأ مطبعي بصمت. وبما أنك تبنيها مع كل طلب، فإن قيمة سيئة هناك تُفشل كل طلب: مرّر ثوابت كما في الأعلى، وعندما تأتي القيم من إعدادات مستخدميك، تحقّق منها أولًا، أو ابنِها داخل `try` مع العودة إلى القيم الافتراضية.
- القيمة الافتراضية لـ `kinds` هي عمليات الحظر الدائم فقط (`BanEscalated`)، كما في 2.x. وتقبل حالات `AlertKind` أو قيمها، وهي الأسماء نفسها التي يستخدمها `config/shieldon.php` (`'ban_escalated'`، `'temporary_ban'`، `'manual_ban'`، `'honeypot_ban'`، `'probe_ban'`، `'stage_ban'`)، بحيث يمكن لملف الإعداد سردها كنصوص.
- يرسل `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` تنبيه كل حظر بينما ينتظر الطلب، لذا فإن سيلًا من عمليات الحظر قد يبطئ الموقع ويغرق القنوات. لا تستخدمه إلا للأنواع التي لا يمكن لسيل طلبات التسبب بها، مثل `ManualBan` وحده.
- مع المقنِّن، يرسل الحظر رسالتين على الأكثر لكل قناة (ملخص النوافذ السابقة، ثم تنبيه الحظر نفسه)، لذا ينتظر الطلب الذي تسبب فيه في أسوأ الأحوال نحو `2 × القنوات × مهلة العميل`. اجعل المهلة قصيرة، أو أرسل التنبيهات بعد الاستجابة (أدناه). ومع عدم تهيئة أي قناة، لا تفعل التنبيهات شيئًا ولا تمسّ أي مخزن.
- يعدّ المقنِّن داخل `CounterStore`، فيتشارك كل عامل PHP متصل به الحد نفسه. النوافذ ثابتة وتتبع الساعة (`10:00`، `10:10`، ...) لا توقيت الحظر الأول، لذا قد يأتي تنبيهان على جانبي الحد الفاصل بفاصل أقل من ثانية. وتُحفَظ العدّادات حسب طول النافذة، فعندما تغيّر `window` تُسقَط الملخصات التي كانت تنتظر تحت الطول القديم. كما يتشارك مستمعان على مخزن واحد عدّاداتهما أيضًا، فلا ينبّه إلا أحدهما: أعطِ كل `AlertThrottle` نطاقه `scope` الخاص، مثل `scope: 'security'`. ويخرج ملخص النافذة مع أول تنبيه في نافذة لاحقة؛ ولإرساله حتى عند عدم وقوع حظر لاحق، استدعِ `$alerts->flush()` من مهمة مجدولة مرة واحدة على الأقل في كل نافذة. ابنِ كائن `SendBanAlerts` الخاص بالمهمة كما تفعل الطلبات، بالمخزن نفسه و`window` و`scope` و`kinds` نفسها، مثلًا من ملف تمهيد مشترك واحد: إذ تُفهرَس العدّادات حسب النطاق والنافذة، فأي مهمة مبنية بغير ذلك لن تجد شيئًا وتُسقَط الملخصات دون أثر. وينتظر الملخص ست نوافذ (ساعة) لذلك؛ اضبط `lookback` على `AlertThrottle` للاحتفاظ به مدة أطول. مع `PdoCounterStore` لا يرسل إلا عامل واحد أول تنبيه للنافذة وكل ملخص؛ أما مع `SimpleCacheCounterStore`، الذي يقرأ ثم يكتب، فقد يرسل عاملان أحيانًا معًا وقد ينقص العدد قليلًا. وعند فشل المخزن، لا يُرسَل أي تنبيه (فالإرسال دون عدّ قد يغرق القنوات)، ويُسجَّل الفشل.
- لا يُعاد إرسال أي تنبيه فاشل. يحسب المقنِّن التنبيه قبل إرساله، فإذا فشل أول تنبيه في نافذة يظل ملخصها يقول «N more»، والملخص الذي يفشل لا يُرسَل مجددًا. يُسجَّل الفشل، بينما تسرد سجلات جدار الحماية كل حظر.
- فشل قناة لا يوقف القنوات الأخرى، ولا يُرمى شيء إلى الطلب: تذهب الإخفاقات إلى سجل أخطاء PHP، أو إلى دالة الإغلاق `report` التي تمررها (`fn (Throwable $e, string $channel) => ...`؛ ويُبلّغ مخزن المقنِّن والكاتب بالاسمين `@throttle` و`@writer`، ولهذا لا يجوز أن يبدأ اسم القناة بـ `@`). يذكر الإخفاق اسم القناة وما أجابت به الخدمة ("Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found"). لا يقتبس سجل الأخطاء إلا رسائل Core نفسها؛ ولأي شيء آخر، مثل استثناء من عميل HTTP في مرسِل خاص بك قد يقتبس عنوان URL، فيذكر اسم الصنف وحده. ومع مسجِّل PSR-3، مرّر دالة إغلاق تسجّل النص الآمن نفسه `Shieldon\Core\Alerts\AlertLog::describe($e)` بدلًا من `$e->getMessage()`: `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- لفحص القنوات، أرسل رسالة اختبار: يعيد `$channels->send((new AlertComposer)->test(new DateTimeImmutable))` فشل كل قناة، أو `null` عند التسليم.
- يضيف وسيط `url` في `AlertComposer` عنوان موقعك إلى سطر «Site» ("Shop (https://shop.example)")، ولكن ليس إلى العنوان (subject).
- لصياغة التنبيهات بطريقتك، مرّر `messages` إلى `AlertComposer` بالمفاتيح نفسها الموجودة في `AlertComposer::MESSAGES` (`subject.ban_escalated`، `intro.temporary_ban`، `reason`، ...)، أو دالة إغلاق تُرجعها وتُستدعى فقط عند كتابة تنبيه؛ أو نفّذ `Shieldon\Core\Contracts\AlertWriter`.
- الرسائل نص صِرْف في كل مكان: تصل إلى Slack ككتل نص صِرْف، وإلى Discord مع تهريب Markdown، وإلى Telegram دون تنسيق، بحيث يظهر `*` أو `_` في اسم موقعك كما هو.
- لخدمة أخرى، نفّذ `Shieldon\Core\Contracts\AlertSender` وأضفه إلى `AlertChannels`. وللإرسال عبر عميل HTTP آخر، نفّذ `Shieldon\Core\Contracts\WebhookPoster`.
- يقبل `TelegramBotSender` خادم Bot API الخاص بك أو وكيلًا كوسيط رابع `apiBase`. ضع بيانات اعتماد الوكيل في عميل HTTP لا في عنوان URL، الذي يرفضه المرسِل إذا احتوى عليها.
- لا يُرسل Discord إشعارًا لأحد (ping)، مهما احتوى النص. ولا يملك Telegram مفتاح إيقاف مماثلًا: فوجود `@username` في اسم موقعك أو رسائلك الخاصة ينبّه ذلك العضو في المحادثة.

### إرسال التنبيهات بعد الاستجابة

لمنع الزائر من الانتظار للقنوات إطلاقًا، احتجز أحداث الحظر عبر `DeferredAlerts` وأرسل تنبيهاتها بعد خروج الاستجابة. وتحت PHP-FPM، تنهي `fastcgi_finish_request()` الاستجابة أولًا؛ ويبقى العامل مشغولًا حتى تُرسَل التنبيهات، لذا تظل مهلة العميل مهمة:

```php
use Shieldon\Core\Alerts\DeferredAlerts;

$deferred = new DeferredAlerts($alerts);
$events = new EventDispatcher($deferred->listeners(), [VisitorBlocked::class => [$logBlocked]]);

register_shutdown_function(function () use ($deferred): void {
    if (function_exists('fastcgi_finish_request')) {
        fastcgi_finish_request();
    }

    $deferred->send();
});
```

تعمل دالة الإغلاق بعد `exit` أيضًا، فتخرج صفحة الحظر الخاصة بجدار الحماية أولًا.

## جدار حماية الحافة

يمكن دفع عمليات الحظر الدائم إلى قائمة IP في Cloudflare، أو مجموعات IP في AWS WAF، أو مجموعات عناوين في Google Cloud Armor، أو قواعد Azure WAF المخصّصة (Front Door أو Application Gateway)، بحيث يُسقط هؤلاء العملاء عند الحافة قبل وصولهم إلى خادمك. يقوم `EdgeSync` بالمواءمة: تقرأ كل دورة القائمة وتقارنها بعمليات الحظر الدائم السارية وتطبّق الفرق، فتخرج عمليات الحظر المرفوعة والمنتهية من القائمة، ويُصلَح أي تشغيل فاشل أو تعديل يدوي في الدورة التالية. خصّص لـ Shieldon قائمة خاصة به تحظرها قاعدة WAF واحدة؛ وتشرح صفحة [جدران حماية الحافة](edge-firewalls.md) إعداد كل مزوّد ومفاتيح إعداداته (`aws_*` و`google_*` و`azure_*` إلى جانب مفاتيح `cloudflare_*` أدناه) وأقل الصلاحيات المطلوب منحها والحدود، بينما يشرح [EDGE.md](../../3.x/design/EDGE.md) التصميم. ولا حاجة إلى أي حزمة SDK سحابية. شغّله من cron كل خمس دقائق مثلًا، بالإعدادات `$config` ومستودع `$rules` نفسهما المستخدمَين في وحدة التحكم الأمامية:

<!-- tests/Core/PlainPhpEdgeTest.php runs this example. -->
```php
use GuzzleHttp\Client;
use GuzzleHttp\Psr7\HttpFactory;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Edge\EdgeProviders;
use Shieldon\Core\Edge\EdgeSafety;
use Shieldon\Core\Edge\EdgeSync;
use Shieldon\Core\Edge\Psr18EdgeHttp;

$factory = new HttpFactory;
$http = new Psr18EdgeHttp(new Client(['timeout' => 10, 'allow_redirects' => false]), $factory, $factory);

$sync = new EdgeSync(
    new DesiredBlocklist(
        $rules,
        // Never pushed: your own servers and load balancers, and the list IpRule allows.
        new EdgeSafety(neverBlock: ['198.51.100.10', '2001:db8::10'], allowed: $config['ip_allow']),
        maxEntries: 5000, // the most recent bans first; keep it within your plan's list limit
    ),
    EdgeProviders::fromSettings($http, [
        'cloudflare_api_token' => getenv('SHIELDON_CLOUDFLARE_API_TOKEN') ?: null,
        'cloudflare_account_id' => getenv('SHIELDON_CLOUDFLARE_ACCOUNT_ID') ?: null,
        'cloudflare_list_id' => getenv('SHIELDON_CLOUDFLARE_LIST_ID') ?: null,
    ]),
);

// php shieldon-edge.php --dry-run shows the difference and changes nothing.
foreach ($sync->run(dryRun: in_array('--dry-run', $argv, true)) as $result) {
    echo $result->summary(), PHP_EOL;
}
```

- لا تُدفع إلا عمليات الحظر الدائم: الحظر اليدوي، والحظر المُصعَّد، والحظر الذي طلبته مرحلة دون تاريخ انتهاء (`DesiredBlocklist::pushes()`)؛ أما الحظر المؤقت فيبقى لدى جدار الحماية حيث يرفعه اختبار CAPTCHA، وكذلك حظر المرحلة ذو مدة الانتهاء مثل اليوم الواحد في مصيدة المتسللين. ولا تُدفع أبدًا العناوين الخاصة وعناوين الاسترجاع والتوثيق وغيرها من العناوين ذات الأغراض الخاصة، ولا أي عنوان في `neverBlock` أو `allowed`؛ ومرّر `isTrustedBot: $trustedBotRule->isVerified(...)` لإبقاء الزواحف الموثَّقة خارج القائمة أيضًا.
- لا ترمي `run()` استثناءً أبدًا: تبيّن نتيجة كل مزوّد ما تغيّر، وعند الفشل تبيّن السبب مع حجب بيانات الاعتماد. ولا يعمل أي من هذا في مسار الطلب، لذا لا يبطئ أي عطل في الحافة موقعك أبدًا.
- شغّل مزامنةً واحدة في المرة لكل قائمة.

### عنوان IP الحقيقي للعميل خلف شبكة حافة

خلف شبكة حافة، ابنِ الزائر عبر `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (أو `Aws` أو `Google` أو `Azure`) بدلًا من قائمة الوكلاء الموثوقين أعلاه. فهي لا تقرأ ترويسة الحافة إلا عندما يأتي الاتصال من النطاقات المنشورة للحافة أو من الوكلاء الذين تسردهم؛ انظر [جدران حماية الحافة](edge-firewalls.md) لمعرفة ترويسة كل إعداد مسبق ونطاقاته. وتأتي النطاقات مرفقة مع Shieldon. ولاستخدام نطاقات أحدث، مرّر `EdgeRanges::load($edge, $directory)` إلى `ranges` لتُقرأ من ملفات محدَّثة؛ وتكتب `EdgeRanges::write()` ملفًا (بصورة ذرية)، وكذلك يفعل `php artisan shieldon:edge-ranges --path=<dir>` حيث يتوفر Laravel. والملفات خاصة بكل خادم: حدّثها على كل خادم، أو احفظ المجلد على تخزين مشترك ([التشغيل على عدة خوادم](several-servers.md)).

## WordPress

شغّل الشيفرة نفسها من إضافة إلزامية (`wp-content/mu-plugins/shieldon.php`) حتى تعمل قبل الإضافات والقوالب الأخرى. أنشئ اتصال `PDO` من `DB_HOST` و`DB_NAME` و`DB_USER` و`DB_PASSWORD`، ومرّر `$wpdb->prefix.'shieldon_'` كبادئة للجداول، وأنشئ الجداول عند تفعيل الإضافة، واستثنِ `wp-admin` و`wp-cron.php` إذا كان يجب ألا تخضع عمليات تسجيل دخولك للتحدي أبدًا. استخدم `wp_die()` مع رمز حالة بدلًا من `exit` لعرض الصفحات بأسلوب الموقع. وللتنبيهات، مرّر اسم الموقع والمنطقة الزمنية والترجمات إلى `AlertComposer`. يحفظ WordPress الاسم مُهرَّبًا بصيغة HTML ("Terry&#039;s Blog")، بينما التنبيهات نص صِرْف، لذا فكّ ترميزه. ويعمل جدار الحماية قبل `init`، حين يحذّر WordPress 6.7 وما بعده من تحميل الترجمات وقد لا تكون جاهزةً بعد، لذا مرّر الترجمات كدالة إغلاق تُستدعى عند كتابة التنبيه، وأبقِ الإنجليزية إلى أن يعمل `init`:

```php
new AlertComposer(
    wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES),
    wp_timezone(),
    fn (): array => did_action('init') === 0 ? [] : [
        'subject.ban_escalated' => __(':app: :ip is now banned for good', 'my-plugin'),
        'subject.temporary_ban' => __(':app: :ip is banned for a while', 'my-plugin'),
        // ...
    ],
);
```

تقع عمليات الحظر التي يفرضها جدار الحماية أثناء فحص الطلب قبل `init`، فتكون تنبيهاتها بالإنجليزية؛ أما الحظر اليدوي من شاشات الإدارة والملخصات المرسَلة من WP-Cron فتكون مترجَمة.

### ملخصات التنبيهات من WP-Cron

استدعِ `$alerts->flush()` من حدث WP-Cron بفاصل زمني مخصّص لا يتجاوز نافذة المقنِّن، مع بناء `$alerts` بالشيفرة نفسها المتبعة عند عرض الصفحات (المخزن نفسه و`window` و`scope` و`kinds`). يعمل WP-Cron عند زيارة الصفحات، لذا في المواقع الهادئة قد يتأخر الملخص؛ وأي ملخص ينتظر أطول من `lookback` الخاص بالمقنِّن (ساعة واحدة افتراضيًا) يُسقَط، لذا ارفع قيمته أو شغّل `wp-cron.php` من cron النظام إذا كان موقعك قد يمرّ بتلك المدة دون زيارة.

## انظر أيضًا

- [كيف يعمل](how-it-works.md): المراحل والأحكام.
- [التوسيع والتخصيص](extending.md): كتابة مراحل خاصة بك.
- [التشغيل على عدة خوادم](several-servers.md).
