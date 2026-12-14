<h1><img src="../docs/images/logo.svg" alt="Shieldon" width="314" height="75"></h1>

<p>
  <a href="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml"><img src="https://github.com/terrylinooo/shieldon/actions/workflows/php.yml/badge.svg?branch=3.x" alt="Build Status"></a>
  <a href="https://codecov.io/gh/terrylinooo/shieldon"><img src="https://codecov.io/gh/terrylinooo/shieldon/graph/badge.svg?token=C7uZis8Qci" alt="Code Coverage"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=alert_status" alt="Quality Gate Status"></a>
  <a href="https://sonarcloud.io/summary/new_code?id=terrylinooo_shieldon"><img src="https://sonarcloud.io/api/project_badges/measure?project=terrylinooo_shieldon&metric=security_rating" alt="Security Rating"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/v/shieldon/shieldon.svg" alt="Latest Version"></a>
  <a href="https://packagist.org/packages/shieldon/shieldon"><img src="https://img.shields.io/packagist/php-v/shieldon/shieldon.svg" alt="PHP Version"></a>
  <a href="https://github.com/terrylinooo/shieldon/blob/3.x/LICENSE"><img src="https://img.shields.io/packagist/l/shieldon/shieldon.svg" alt="MIT License"></a>
</p>

<p>
  <a href="../README.md">English</a> ·
  <a href="README.zh-tw.md">繁體中文</a> ·
  <a href="README.zh-cn.md">简体中文</a> ·
  <a href="README.ja.md">日本語</a> ·
  <a href="README.ko.md">한국어</a> ·
  <a href="README.fr.md">Français</a> ·
  <a href="README.de.md">Deutsch</a> ·
  <a href="README.es.md">Español</a> ·
  <a href="README.pt.md">Português</a> ·
  <a href="README.it.md">Italiano</a> ·
  <a href="README.ru.md">Русский</a> ·
  <a href="README.tr.md">Türkçe</a> ·
  <a href="README.vi.md">Tiếng Việt</a> ·
  <a href="README.id.md">Bahasa Indonesia</a> ·
  <strong>العربية</strong>
</p>

جدار حماية تطبيقات الويب لـ PHP، مع تكامل من الدرجة الأولى مع Laravel.

يفحص Shieldon كل طلب قبل وصوله إلى تطبيقك. فهو يرفض العناوين وبرامج الزحف غير المرغوب فيها، ويتحقق من محركات البحث عبر DNS، ويراقب سرعة ونمط تصفّح كل عميل، ويعرض اختبار CAPTCHA للطلبات التي تبدو كأنها نصوص برمجية آلية. الزائر الذي يجتاز الاختبار يواصل التصفح؛ أما السكربت الذي يستمر في الضغط فيمكن حظره نهائيًا. وتعرض لك لوحة التحكم ما تم حظره وتتيح لك تعديل القواعد والحدود دون الحاجة إلى إعادة نشر التطبيق.

منطق اتخاذ القرار مكتوب بلغة PHP خالصة (`Shieldon\Core`) دون أي اعتماد على إطار عمل، لذا يمكن تشغيله أيضًا في WordPress أو أي تطبيق PHP آخر. أمّا Laravel فيحصل على البرمجية الوسيطة (Middleware)، وملفات الإعداد، وملفات الترحيل (Migrations)، وأوامر Artisan، والأحداث، والإشعارات، وتسجيل السجلات عبر الطوابير، ولوحة التحكم (`Shieldon\Laravel`).

![لوحة معلومات لوحة تحكم Shieldon: الطلبات المرفوضة والخاضعة للتحقق والموضوعة في الطابور خلال آخر 7 أيام، والطلبات المحظورة يوميًا، والقواعد النشطة وحالة الإعداد.](../docs/images/panel-dashboard.png)

## آلية الدفاع

![طبقات Shieldon: تمر الطلبات عبر قائمة الحظر الطرفية (Cloudflare أو AWS WAF أو Google Cloud Armor أو Azure WAF) التي تسقط العملاء المحظورين، ثم طبقة خادم اختيارية تشغّل fail2ban، ثم البرمجية الوسيطة لجدار الحماية ومسار الفحص في تطبيق PHP لديك الذي يُرجع سماح أو رفض 403 أو تحدي CAPTCHA أو طابور 503؛ وتبقى حالات الحظر المؤقتة التي تنتهي صلاحيتها داخل التطبيق بينما تُدفَع حالات الحظر الدائمة (بالتصعيد، وهو معطّل افتراضيًا) وحالات الحظر اليدوية إلى الحافة وتُكتب في سجل ليقرأه fail2ban.](../docs/images/layers.svg)

يمر كل طلب عبر سلسلة من المراحل داخل تطبيقك. تتخذ القواعد قرارها بناءً على شكل الطلب، بينما تعتمد المرشّحات على سلوك العميل. يحصل العميل المشبوه على اختبار CAPTCHA وحظر مؤقت؛ ومن يستمر في المحاولة يُحظر نهائيًا، وتُدفَع حالات الحظر الدائم إلى جدار الحماية الطرفي لديك لإسقاط العميل قبل أن يصل إلى الخادم أصلًا. وعلى خادم واحد دون طبقة طرفية أمامه، يمكن لـ [fail2ban](../docs/ar/3.x/fail2ban.md) إسقاطه على مستوى جدار حماية الخادم نفسه. راجع [آلية العمل](../docs/ar/3.x/how-it-works.md).

## المميزات

- **[القواعد](../docs/ar/3.x/how-it-works.md)**: قوائم السماح والرفض لعناوين IP، وحالات الحظر المخزّنة، ووكلاء المستخدم (User Agents)، والترويسات، وعمليات DNS العكسي.
- **[برامج الزحف الموثوقة](../docs/ar/3.x/how-it-works.md)**: التحقق من Google و Bing وغيرهما عبر DNS؛ مع رفض المنتحلين.
- **[مرشّحات السلوك](../docs/ar/3.x/how-it-works.md)**: معدلات الطلبات، وملف تعريف الارتباط JavaScript، والمُحيل (Referer)، وعدد الجلسات لكل عميل، والزوار المتصلون حاليًا.
- **[CAPTCHA](../docs/ar/3.x/captcha.md)**: اختبار بالصورة أو إثبات العمل (Proof of Work) أو لغز منزلق دون أي طرف ثالث، أو استخدام reCAPTCHA و Turnstile.
- **[مصيدة Honeypot](../docs/ar/3.x/honeypot.md)**: روابط طُعمية مخفية داخل JavaScript تحظر أدوات الفحص التي تطلبها.
- **[مسابر الفحص](../docs/ar/3.x/scanner-probes.md)**: يتم رفض `/.env` و `/wp-login.php` وبقية المسارات التي تحاول أدوات الفحص استهدافها، وإذا استمر الفاحص في المحاولة يتم حظره.
- **[مكوّنات القواعد](../docs/ar/3.x/rule-components.md)**: أعد ترتيب المراحل وشغّلها أو عطّلها، وأنشئ قواعدك الخاصة من داخل لوحة التحكم.
- **[جدران الحماية الطرفية](../docs/ar/3.x/edge-firewalls.md)**: دفع حالات الحظر الدائم إلى Cloudflare أو AWS WAF أو Google Cloud Armor أو Azure WAF.
- **[التنبيهات](../docs/ar/3.x/alerts.md)**: عبر البريد الإلكتروني و Slack و Discord و Telegram، مع حماية من إغراق التنبيهات.
- **[لوحة التحكم](../docs/ar/3.x/admin-panel.md)**: لوحة معلومات، قواعد، سجلات، إعدادات، سجل تدقيق، وفحص صحة النظام، مع [حسابات وأدوار ومصادقة ثنائية](../docs/ar/3.x/panel-accounts.md).
- **[واجهة REST API](../docs/ar/3.x/api.md)** و **[خادم MCP](../docs/ar/3.x/mcp.md)**: تعمل السكربتات ووكلاء الذكاء الاصطناعي عبر مفاتيح API، مع نظام موافقات وحدود صارمة للوكلاء.
- **[التشغيل على عدة خوادم](../docs/ar/3.x/several-servers.md)**: مخازن مشتركة، ومزامنة مجدولة واحدة، دون حالة محلية خاصة بكل خادم.
- **[بدون Laravel](../docs/ar/3.x/without-laravel.md)**: نفس جدار الحماية في PHP الخالصة أو WordPress.

## المتطلبات

- PHP 8.2 أو أحدث.
- Laravel 12 أو 13 لتكامل Laravel (يتطلب Laravel 13 إصدار PHP 8.3).
- قاعدة بيانات (MySQL أو MariaDB أو PostgreSQL أو SQLite) ومخزن ذاكرة مؤقتة (Cache) يتشاركه كل العمال لحفظ العدّادات (Redis أو Memcached أو قاعدة البيانات؛ أو مخزن الملفات على خادم واحد).
- إضافة GD لاستخدام اختبار CAPTCHA الافتراضي بالصور.

يحتوي قسم [التثبيت](../docs/ar/3.x/installation.md) على التفاصيل الكاملة.

## البدء السريع

ثبّت الحزمة، وانشر ملفاتها، وأنشئ جداولها:

```bash
composer require shieldon/shieldon:^3.0
php artisan shieldon:install
php artisan migrate
```

نفّذ الترحيل قبل تفعيل البرمجية الوسيطة: يقرأ جدار الحماية جداوله مع كل طلب، ويفشل بالإغلاق (fail-closed) إذا لم تكن موجودة. بعد ذلك احمِ الموقع بالكامل بإلحاق البرمجية الوسيطة بمجموعة `web` في ملف `bootstrap/app.php`:

```php
use Shieldon\Laravel\Http\Middleware\FirewallMiddleware;

->withMiddleware(function (Middleware $middleware) {
    $middleware->web(append: [FirewallMiddleware::class]);
})
```

عند التشغيل خلف شبكة CDN أو موازِن أحمال، أخبر Shieldon أولًا (`SHIELDON_TRUSTED_PROXY_PRESET` لطبقة طرفية مثل Cloudflare، أو `TrustProxies` في Laravel لموازِن الأحمال)، وإلا فسيبدو كل زائر وكأنه عنوان الوكيل نفسه وسيُحظر الوكيل؛ راجع [التثبيت](../docs/ar/3.x/installation.md).

شغّل عامل طابور (Queue Worker)، لأن الطلبات المحظورة تُسجَّل عبر مهام في الطابور:

```bash
php artisan queue:work
```

وجدول مهمة التنظيف في `routes/console.php`:

```php
use Illuminate\Support\Facades\Schedule;

Schedule::command('shieldon:prune')->daily()->onOneServer();
```

أنشئ أول حساب في لوحة التحكم، وتحقّق من الإعداد، وسجّل الدخول عبر `/shieldon/login`:

```bash
php artisan shieldon:admin create admin
php artisan shieldon:doctor
```

يغطي دليل [التثبيت](../docs/ar/3.x/installation.md) كل خطوة بالتفصيل.

## التوثيق

يصف [فهرس التوثيق](../docs/ar/3.x/README.md) كل مستند ويسرد وثائق التصميم للمساهمين.

- **البدء:** [التثبيت](../docs/ar/3.x/installation.md)،
  [آلية العمل](../docs/ar/3.x/how-it-works.md)،
  [الإعدادات](../docs/ar/3.x/configuration.md).
- **الحماية:** [مكوّنات القواعد](../docs/ar/3.x/rule-components.md)،
  [مصيدة Honeypot](../docs/ar/3.x/honeypot.md)،
  [مسابر الفحص](../docs/ar/3.x/scanner-probes.md)،
  [حظر الطلبات الموجّهة لمواقع أخرى](../docs/ar/3.x/cross-site-bans.md)،
  [ملف تعريف الارتباط JavaScript](../docs/ar/3.x/javascript-cookie.md)،
  [محركات CAPTCHA](../docs/ar/3.x/captcha.md).
- **العمليات:** [التنبيهات](../docs/ar/3.x/alerts.md)،
  [جدران الحماية الطرفية](../docs/ar/3.x/edge-firewalls.md)،
  [الحظر على الخادم باستخدام fail2ban](../docs/ar/3.x/fail2ban.md)،
  [التشغيل على عدة خوادم](../docs/ar/3.x/several-servers.md)،
  [القيود المعروفة](../docs/ar/3.x/known-limitations.md).
- **لوحة التحكم والأتمتة:** [لوحة التحكم](../docs/ar/3.x/admin-panel.md)،
  [حسابات لوحة التحكم](../docs/ar/3.x/panel-accounts.md)،
  [واجهة REST API](../docs/ar/3.x/api.md)، [وكلاء الذكاء الاصطناعي و MCP](../docs/ar/3.x/mcp.md)،
  [أوامر Artisan والواجهة (Facade)](../docs/ar/3.x/artisan.md).
- **ما وراء Laravel:** [التوسيع](../docs/ar/3.x/extending.md)،
  [بدون Laravel](../docs/ar/3.x/without-laravel.md).

## الترقية من 2.x

الإصدار 3.0 هو إعادة كتابة كاملة. يوضح [UPGRADE.md](../UPGRADE.md) ما تغيّر وكيفية نقل إعداد 2.x، بدءًا بالأمر `php artisan shieldon:migrate-config`. ويسرد [CHANGELOG.md](../CHANGELOG.md) التغييرات لكل إصدار.

## المؤلف

من تطوير **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (العربية)](https://terryl.in/ar/blog) · [X (@terrylinooo)](https://x.com/terrylinooo)

## الرخصة

رخصة MIT. راجع [LICENSE](../LICENSE).
