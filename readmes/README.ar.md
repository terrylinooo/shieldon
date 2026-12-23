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

يمر كل طلب عبر سلسلة من المراحل داخل تطبيقك. تتخذ القواعد قرارها بناءً على شكل الطلب، بينما تعتمد المرشّحات على سلوك العميل. يحصل العميل المشبوه على اختبار CAPTCHA وحظر مؤقت؛ ومن يستمر في المحاولة يُحظر نهائيًا، وتُدفَع حالات الحظر الدائم إلى جدار الحماية الطرفي لديك لإسقاط العميل قبل أن يصل إلى الخادم أصلًا. وعلى خادم واحد دون طبقة طرفية أمامه، يمكن لـ [fail2ban](https://terrylinooo.github.io/shieldon/ar/3.x/fail2ban.html) إسقاطه على مستوى جدار حماية الخادم نفسه. راجع [آلية العمل](https://terrylinooo.github.io/shieldon/ar/3.x/how-it-works.html).

## المميزات

- **[القواعد](https://terrylinooo.github.io/shieldon/ar/3.x/how-it-works.html)**: قوائم السماح والرفض لعناوين IP، وحالات الحظر المخزّنة، ووكلاء المستخدم (User Agents)، والترويسات، وعمليات DNS العكسي.
- **[برامج الزحف الموثوقة](https://terrylinooo.github.io/shieldon/ar/3.x/how-it-works.html)**: التحقق من Google و Bing وغيرهما عبر DNS؛ مع رفض المنتحلين.
- **[مرشّحات السلوك](https://terrylinooo.github.io/shieldon/ar/3.x/how-it-works.html)**: معدلات الطلبات، وملف تعريف الارتباط JavaScript، والمُحيل (Referer)، وعدد الجلسات لكل عميل، والزوار المتصلون حاليًا.
- **[CAPTCHA](https://terrylinooo.github.io/shieldon/ar/3.x/captcha.html)**: اختبار بالصورة أو إثبات العمل (Proof of Work) أو لغز منزلق دون أي طرف ثالث، أو استخدام reCAPTCHA و Turnstile.
- **[مصيدة Honeypot](https://terrylinooo.github.io/shieldon/ar/3.x/honeypot.html)**: روابط طُعمية مخفية داخل JavaScript تحظر أدوات الفحص التي تطلبها.
- **[مسابر الفحص](https://terrylinooo.github.io/shieldon/ar/3.x/scanner-probes.html)**: يتم رفض `/.env` و `/wp-login.php` وبقية المسارات التي تحاول أدوات الفحص استهدافها، وإذا استمر الفاحص في المحاولة يتم حظره.
- **[مكوّنات القواعد](https://terrylinooo.github.io/shieldon/ar/3.x/rule-components.html)**: أعد ترتيب المراحل وشغّلها أو عطّلها، وأنشئ قواعدك الخاصة من داخل لوحة التحكم.
- **[جدران الحماية الطرفية](https://terrylinooo.github.io/shieldon/ar/3.x/edge-firewalls.html)**: دفع حالات الحظر الدائم إلى Cloudflare أو AWS WAF أو Google Cloud Armor أو Azure WAF.
- **[التنبيهات](https://terrylinooo.github.io/shieldon/ar/3.x/alerts.html)**: عبر البريد الإلكتروني و Slack و Discord و Telegram، مع حماية من إغراق التنبيهات.
- **[لوحة التحكم](https://terrylinooo.github.io/shieldon/ar/3.x/admin-panel.html)**: لوحة معلومات، قواعد، سجلات، إعدادات، سجل تدقيق، وفحص صحة النظام، مع [حسابات وأدوار ومصادقة ثنائية](https://terrylinooo.github.io/shieldon/ar/3.x/panel-accounts.html).
- **[واجهة REST API](https://terrylinooo.github.io/shieldon/ar/3.x/api.html)** و **[خادم MCP](https://terrylinooo.github.io/shieldon/ar/3.x/mcp.html)**: تعمل السكربتات ووكلاء الذكاء الاصطناعي عبر مفاتيح API، مع نظام موافقات وحدود صارمة للوكلاء.
- **[التشغيل على عدة خوادم](https://terrylinooo.github.io/shieldon/ar/3.x/several-servers.html)**: مخازن مشتركة، ومزامنة مجدولة واحدة، دون حالة محلية خاصة بكل خادم.
- **[بدون Laravel](https://terrylinooo.github.io/shieldon/ar/3.x/without-laravel.html)**: نفس جدار الحماية في PHP الخالصة أو WordPress.

## المتطلبات

- PHP 8.2 أو أحدث.
- Laravel 12 أو 13 لتكامل Laravel (يتطلب Laravel 13 إصدار PHP 8.3).
- قاعدة بيانات (MySQL أو MariaDB أو PostgreSQL أو SQLite) ومخزن ذاكرة مؤقتة (Cache) يتشاركه كل العمال لحفظ العدّادات (Redis أو Memcached أو قاعدة البيانات؛ أو مخزن الملفات على خادم واحد).
- إضافة GD لاستخدام اختبار CAPTCHA الافتراضي بالصور.

يحتوي قسم [التثبيت](https://terrylinooo.github.io/shieldon/ar/3.x/installation.html) على التفاصيل الكاملة.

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

عند التشغيل خلف شبكة CDN أو موازِن أحمال، أخبر Shieldon أولًا (`SHIELDON_TRUSTED_PROXY_PRESET` لطبقة طرفية مثل Cloudflare، أو `TrustProxies` في Laravel لموازِن الأحمال)، وإلا فسيبدو كل زائر وكأنه عنوان الوكيل نفسه وسيُحظر الوكيل؛ راجع [التثبيت](https://terrylinooo.github.io/shieldon/ar/3.x/installation.html).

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

يغطي دليل [التثبيت](https://terrylinooo.github.io/shieldon/ar/3.x/installation.html) كل خطوة بالتفصيل.

## التوثيق

يصف [فهرس التوثيق](https://terrylinooo.github.io/shieldon/ar/3.x/) كل مستند ويسرد وثائق التصميم للمساهمين.

- **البدء:** [التثبيت](https://terrylinooo.github.io/shieldon/ar/3.x/installation.html)،
  [آلية العمل](https://terrylinooo.github.io/shieldon/ar/3.x/how-it-works.html)،
  [الإعدادات](https://terrylinooo.github.io/shieldon/ar/3.x/configuration.html).
- **الحماية:** [مكوّنات القواعد](https://terrylinooo.github.io/shieldon/ar/3.x/rule-components.html)،
  [مصيدة Honeypot](https://terrylinooo.github.io/shieldon/ar/3.x/honeypot.html)،
  [مسابر الفحص](https://terrylinooo.github.io/shieldon/ar/3.x/scanner-probes.html)،
  [حظر الطلبات الموجّهة لمواقع أخرى](https://terrylinooo.github.io/shieldon/ar/3.x/cross-site-bans.html)،
  [ملف تعريف الارتباط JavaScript](https://terrylinooo.github.io/shieldon/ar/3.x/javascript-cookie.html)،
  [محركات CAPTCHA](https://terrylinooo.github.io/shieldon/ar/3.x/captcha.html).
- **العمليات:** [التنبيهات](https://terrylinooo.github.io/shieldon/ar/3.x/alerts.html)،
  [جدران الحماية الطرفية](https://terrylinooo.github.io/shieldon/ar/3.x/edge-firewalls.html)،
  [الحظر على الخادم باستخدام fail2ban](https://terrylinooo.github.io/shieldon/ar/3.x/fail2ban.html)،
  [التشغيل على عدة خوادم](https://terrylinooo.github.io/shieldon/ar/3.x/several-servers.html)،
  [القيود المعروفة](https://terrylinooo.github.io/shieldon/ar/3.x/known-limitations.html).
- **لوحة التحكم والأتمتة:** [لوحة التحكم](https://terrylinooo.github.io/shieldon/ar/3.x/admin-panel.html)،
  [حسابات لوحة التحكم](https://terrylinooo.github.io/shieldon/ar/3.x/panel-accounts.html)،
  [واجهة REST API](https://terrylinooo.github.io/shieldon/ar/3.x/api.html)، [وكلاء الذكاء الاصطناعي و MCP](https://terrylinooo.github.io/shieldon/ar/3.x/mcp.html)،
  [أوامر Artisan والواجهة (Facade)](https://terrylinooo.github.io/shieldon/ar/3.x/artisan.html).
- **ما وراء Laravel:** [التوسيع](https://terrylinooo.github.io/shieldon/ar/3.x/extending.html)،
  [بدون Laravel](https://terrylinooo.github.io/shieldon/ar/3.x/without-laravel.html).

## الترقية من 2.x

الإصدار 3.0 هو إعادة كتابة كاملة. يوضح [UPGRADE.md](../UPGRADE.md) ما تغيّر وكيفية نقل إعداد 2.x، بدءًا بالأمر `php artisan shieldon:migrate-config`. ويسرد [CHANGELOG.md](../CHANGELOG.md) التغييرات لكل إصدار.

## متوفر أيضًا لـ

نُقلت نواة Shieldon أيضًا إلى ثلاث لغات أخرى، ولكل منها حزمتها الخاصة و middleware عام ووثائقها:

- **Python**: [shieldon.py](https://github.com/terrylinooo/shieldon.py) · [الوثائق](https://terrylinooo.github.io/shieldon.py/ar/) (ASGI, WSGI)
- **JavaScript / TypeScript**: [shieldon.js](https://github.com/terrylinooo/shieldon.js) · [الوثائق](https://terrylinooo.github.io/shieldon.js/ar/) (Node.js, Express, connect)
- **Go**: [shieldon.go](https://github.com/terrylinooo/shieldon.go) · [الوثائق](https://terrylinooo.github.io/shieldon.go/ar/) (net/http)

## المؤلف

من تطوير **Terry Lin** — [terryl.in](https://terryl.in) · [Blog (العربية)](https://terryl.in/ar/blog) · [X (@terrylinooo)](https://x.com/terrylinooo) · [PCDIY](https://pcdiy.com)

## الرخصة

MIT
