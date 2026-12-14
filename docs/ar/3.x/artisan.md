# أوامر Artisan وواجهة Facade

[جميع الوثائق](README.md)

كل ما تفعله لوحة التحكم يمكن تنفيذه أيضًا من الخادم. تسرد هذه الصفحة أوامر Artisan الخاصة بـ Shieldon، وواجهة `Shieldon` البرمجية (facade) لاستخدامها في شيفرتك، والأحداث التي يطلقها Shieldon.

## الأوامر

| الأمر | |
|---|---|
| `shieldon:install [--force]` | نشر ملف الإعداد وملفات اللوحة؛ ويعرض تشغيل الترحيلات (migrations) وإنشاء أول مالك. `--force` يستبدل ملف إعداد منشورًا من قبل. |
| `shieldon:admin {task} [username]` | إدارة حسابات اللوحة: `create` و`password` و`delete` و`list` و`reset-2fa`. انظر [حسابات لوحة التحكم](panel-accounts.md). |
| `shieldon:doctor [--edge]` | فحص الإعداد؛ الخيار `--edge` يسأل أيضًا كل مزوّد حافة عن قائمته. وتنفّذ صفحة النظام في اللوحة الفحوصات نفسها. |
| `shieldon:ban {ip} [--seconds=]` | حظر عنوان، نهائيًا أو لمدة محددة. ولا يستطيع اختبار CAPTCHA رفع هذا الحظر. |
| `shieldon:unban {ip} [--keep-counters]` | رفع الحظر وتصفير عدّادات العنوان (`--keep-counters` يُبقيها، بحيث يظل العميل الذي لا يزال يتجاوز الحد خاضعًا للتحقق). |
| `shieldon:list [--type=] [--limit=] [--page=]` | سرد قواعد السماح والحظر المحفوظة، الأحدث أولًا (`--type`: `allow` أو `deny` أو `temporary_deny`؛ 50 في كل صفحة). |
| `shieldon:prune [--log-days=] [--audit-days=]` | حذف القواعد المنتهية الصلاحية، والسجلات القديمة، وإدخالات سجل التدقيق القديمة، وطلبات الموافقة القديمة؛ جدوله يوميًا. |
| `shieldon:migrate-config {path} [--dry-run]` | تحويل ملف `config.json` من الإصدار 2.x إلى إعدادات. انظر [UPGRADE.md](../../../UPGRADE.md). |
| `shieldon:honeypot [generate\|list\|check] [--count=] [--keyword=*] [--force] [--json]` | إنشاء ملف فخاخ مصيدة المتسللين (honeypot)، أو سرد فخاخه (`--json`: المسارات، للبناء دون Vite)، أو التحقق من عدم وجود مسار يجيب عن أحدها. انظر [مصيدة المتسللين](honeypot.md). |
| `shieldon:pipeline [--reset] [--force]` | طباعة ترتيب الفحص الساري والمراحل التي بدّلتها صفحة مكونات القواعد؛ `--reset` يعيدها إلى `shieldon.stages` بعد التأكيد (`--force` دون طرفية تفاعلية). انظر [مكونات القواعد](rule-components.md). |
| `shieldon:alert-test` | إرسال تنبيه تجريبي إلى كل مسار والإبلاغ عن نتيجة كل منها. انظر [التنبيهات](alerts.md). |
| `shieldon:edge-sync [--dry-run]` | دفع عمليات الحظر الدائم إلى جدران حماية الحافة؛ جدوله. انظر [جدران حماية الحافة](edge-firewalls.md). |
| `shieldon:edge-ranges [preset] [--file=] [--path=]` | تحديث النطاقات المنشورة للحافة للإعداد المسبق للوكيل الموثوق، في قاعدة البيانات التي يقرؤها كل خادم؛ جدوله أسبوعيًا. `--file` يقرأ ملفًا منزَّلًا من المزوّد (وسوم خدمة Azure)؛ و`--path` يكتب ملفًا في مجلد بدلًا من ذلك، للاستخدام مع PHP دون Laravel. |

تُسجَّل أوامر `shieldon:admin` و`shieldon:ban` و`shieldon:unban` و`shieldon:pipeline --reset` في [سجل التدقيق](admin-panel.md).

## واجهة Facade

الإجراءات نفسها من الشيفرة:

```php
use Shieldon\Laravel\Facades\Shieldon;

Shieldon::ban('203.0.113.7');              // for good
Shieldon::ban('203.0.113.8', seconds: 3600);
Shieldon::allow('198.51.100.1');           // skips every later stage
Shieldon::unban('203.0.113.7');
Shieldon::rule('203.0.113.8');             // the stored rule, or null
Shieldon::updateSettings(['filters.frequency.per_minute' => 30]);
```

توفّر الواجهة أيضًا `unban($ip, resetCounters: false)`، و`allow($ip, seconds: ...)` لسماح مؤقت ينتهي، و`revokeAllow($ip)`، و`resetCounters($ip)`، و`settings()` (الإعدادات السارية)، و`updateSettings($values, forget: [...])` لإعادة مفاتيح إلى قيمة ملف الإعداد، و`prune($logDays)`.

تكتب `updateSettings()` الإعدادات مباشرةً، دون [فحص الترتيب](rule-components.md) لمفاتيح `pipeline.*`؛ أبقِ إدارة الترتيب للوحة التحكم والأمر `shieldon:pipeline`.

## الأحداث

يطلق كل إجراء حدثًا (`Shieldon\Core\Events\IpBanned`، و`VisitorBlocked`، و`BanEscalated`، و`CaptchaPassed`، ...) عبر مرسِل الأحداث في Laravel، بحيث يمكنك الاستماع إليها مثل أي حدث آخر. ويعرض [fail2ban](fail2ban.md) مستمعًا يسجّل كل حظر دائم. كما يطلق طلب موافقة الوكيل الحدث `Shieldon\Laravel\Events\ApprovalRequested`.

## انظر أيضًا

- [التثبيت](installation.md): الأوامر التي ينبغي تشغيلها وجدولتها.
- [التوسيع والتخصيص](extending.md).
