# جدران الحماية الطرفية

[جميع الوثائق](README.md)

يحدد Shieldon من يُحظر؛ ويمكن لجدار حماية طرفي (Cloudflare، أو AWS WAF، أو Google Cloud Armor، أو Azure WAF) إسقاط أولئك العملاء قبل أن يصلوا إلى الخادم. تغطي هذه الصفحة ما يتم دفعه وما لا يُدفع أبداً، وإعداده في Laravel وفي صفحة جدران الحماية الطرفية بلوحة التحكم، وإعداد كل مزود وحدوده، وقراءة العنوان الحقيقي للعميل خلف الطرف. خارج Laravel، راجع [بدون Laravel](without-laravel.md)؛ ولمعرفة تصميم المزامنة، راجع [EDGE.md](../../3.x/design/EDGE.md).

- [ما يتم دفعه](#ما-يتم-دفعه)
- [ما لا يدفع أبدا](#ما-لا-يدفع-أبدا)
- [آلية عمل المزامنة](#آلية-عمل-المزامنة)
- [الإعداد](#الإعداد)
- [صفحة جدران الحماية الطرفية](#صفحة-جدران-الحماية-الطرفية)
- [المزودون](#المزودون)
- [عنوان IP الحقيقي للعميل خلف الطرف](#عنوان-ip-الحقيقي-للعميل-خلف-الطرف)

## ما يتم دفعه

- **عمليات الحظر الدائمة وعمليات الحظر اليدوية**: كل حظر يدوي (بمدة انتهاء أو بدونها)، وعمليات الحظر المؤقتة التي تصاعدت إلى دائمة، وعمليات الحظر الدائمة التي طلبتها مرحلة ما (تلك الخاصة بـ [مصيدة الجذب](honeypot.md) أو [مجسات الفحص](scanner-probes.md)). أما الحظر الذي تطلبه مرحلة ما مع مدة انتهاء فلا يُدفع: إذ سيسبب تقلباً مستمراً في القائمة الطرفية وقد يدفع عمليات الحظر اليدوية لتجاوز الحد الأقصى.
- **عمليات الحظر المؤقتة تبقى في التطبيق.** يتحدى جدار الحماية أولئك الزوار، وحل اختبار CAPTCHA يرفع الحظر، وهو أمر لا يمكن لعميل تم إسقاطه عند الطرف فعله أبداً.
- **عمليات الحظر اليدوية أولاً، ثم الأحدث، حتى حد أقصى** (`SHIELDON_EDGE_MAX_ENTRIES`، 1,000)، حتى لا تأخذ عمليات الحظر التلقائية مكان حظر يدوي أبداً. تبقى عمليات الحظر الأقدم التي تتجاوز الحد لدى جدار الحماية، الذي يواصل رفضها. أبقِ الحد الأقصى ضمن حدود المزود (راجع كل [مزود](#المزودون)).

## ما لا يدفع أبدا

لا يُدفع أي إدخال أبداً عندما يتشارك أي عنوان مع:

- نطاق ذي غرض خاص: النطاقات الخاصة، وحلقة الاسترجاع (loopback)، والارتباط المحلي (link-local)، وCGNAT، والتوثيق، والقياس المرجعي (benchmarking)، والبث المتعدد (multicast)، والنطاقات المحجوزة؛
- `shieldon.edge.never_block`: العناوين والنطاقات التي تدرجها، مثل عناوين الخادم نفسه، وموازنات التحميل الخاصة به، والمكتب؛
- قائمة السماح لعناوين IP السارية (في الإعدادات وملف التكوين)؛
- زاحف تحقق منه `TrustedBotRule` (`edge.skip_trusted_bots`، مفعّل افتراضياً).

## آلية عمل المزامنة

تقرأ كل عملية تشغيل قائمة المزود، وتقارنها بعمليات الحظر التي يجب أن تكون هناك، وتطبّق الفرق؛ وبذلك تغادر القائمة عمليات الحظر المرفوعة والمنتهية الصلاحية، ويتم تصحيح أي تشغيل فاشل أو انقطاع لدى المزود أو تعديل يدوي في التشغيل التالي. يزيل Shieldon أي شيء لم يضعه هناك بنفسه، لذا **امنح Shieldon قائمة خاصة به**، محجوبة بقاعدة WAF واحدة. لا يبطئ المزود المتعطل أي طلب أبداً: لا شيء هنا يعمل ضمن مسار الطلب. ولا حاجة لأي حزمة SDK سحابية.

## الإعداد

أعدّ المزودين من [صفحة جدران الحماية الطرفية](#صفحة-جدران-الحماية-الطرفية) في لوحة التحكم (فعّل مزوداً، واملأ حقوله، واضغط "Test connection" و"Sync now")، أو سمّ المزودين وبيانات اعتمادهم في `.env`:

```dotenv
SHIELDON_EDGE_DRIVERS=cloudflare           # or "cloudflare,aws" (cloudflare, aws, google or gcp, azure); empty turns the sync off
SHIELDON_EDGE_MAX_ENTRIES=1000
SHIELDON_EDGE_DRY_RUN=false

SHIELDON_EDGE_CLOUDFLARE_API_TOKEN=...
SHIELDON_EDGE_CLOUDFLARE_ACCOUNT_ID=...
SHIELDON_EDGE_CLOUDFLARE_LIST_ID=...
```

تتبع مفاتيح المزودين الآخرين النمط نفسه (`SHIELDON_EDGE_AWS_*`، و`SHIELDON_EDGE_GOOGLE_*`، و`SHIELDON_EDGE_AZURE_*`) وتطابق واحداً لواحد الحقول الواردة تحت [المزودون](#المزودون): إذ يطابق `shieldon.edge.providers.aws.region` المتغير `SHIELDON_EDGE_AWS_REGION`. يسرد `config/shieldon.php` كل مفتاح. وأي مزود يتعذر بناؤه يُذكر اسمه مع مفتاح التكوين المسبب للخطأ (`shieldon.edge.providers.cloudflare.list_id`)، وتستمر البقية في المزامنة. يقبل `never_block` عناوين ونطاقات CIDR.

افحص الإعداد، ثم شاهد ما ستغيّره عملية المزامنة:

```bash
php artisan shieldon:doctor --edge          # asks each provider for its list
php artisan shieldon:edge-sync --dry-run    # what a sync would change
```

يثبت الخيار `--edge` صحة بيانات الاعتماد والأذونات دون تغيير أي شيء؛ كما يتحقق الفحص من إمكانية بناء كل مزود مدرج، والاستثناءات، والحد الأقصى، والتشغيل التجريبي، والطابور، وآخر عملية تشغيل.

بعد ذلك، جدول المزامنة مرة واحدة لجميع خوادمك:

```php
// routes/console.php
Schedule::command('shieldon:edge-sync')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('shieldon:edge-ranges')->weekly()->onOneServer(); // with a trusted-proxy preset
```

يتطلب `onOneServer()` مخزن تخزين مؤقت افتراضياً مشتركاً بين كل الخوادم؛ راجع [التشغيل على عدة خوادم](several-servers.md).

### أمر المزامنة والمزامنة عبر الطابور

- يوفق `php artisan shieldon:edge-sync [--dry-run]` كل مزود مدرج، ويطبع سطراً واحداً لكل مزود (`+added -removed`، والمحتفظ به، والمستبعد، وما يتجاوز الحد الأقصى؛ ويسرد `-v` التغييرات) ويخرج بالرمز 1 عند فشل أحدها.
- مع `edge.sync_on_change` (مفعّل افتراضياً)، يؤدي الحظر الدائم، أو رفع حظر دائم، أو السماح، أو تعديل قائمة السماح في الإعدادات (`rules.ip.allow`)، أو التصعيد، أو عملية تقليم أزالت قواعد، إلى وضع مزامنة في الطابور بعد `edge.delay` ثانية (10)؛ وتضع موجة من عمليات الحظر مهمة واحدة فقط. لا يُعاد تنفيذ المهمة عند الفشل: فالمهمة المجدولة تتكفل بالتقارب. وأي طابور معطّل يُبلَّغ عنه لمعالج الاستثناءات ولا يتسبب أبداً في فشل الطلب الذي نفذ الحظر. شغّل عامل طابور: فعلى اتصال `sync` ينتظر الطلب الذي نفذ الحظر استجابة المزود.
- يأخذ الأمر والمهمة قفل تخزين مؤقت واحد (`edge.lock_store`، 30 دقيقة)، فلا يعملان معاً أبداً (وعلى عدة خوادم، فقط عندما يكون `lock_store` مخزناً مشتركاً بينها: redis، أو memcached، أو database، أو dynamodb؛ ويحذّر `shieldon:doctor` من file وarray). وجود قفل مشغول يجعل الأمر يتخطى التشغيل (خروج برمز 0) والمهمة تضع مهمة جديدة بعد 30 ثانية (ما لم يضع حظر جديد واحدة منذ ذلك الحين).
- يجعل `edge.dry_run` كل تشغيل يقتصر على الإبلاغ عما سيغيّره، كما يفعل `--dry-run`.
- تمر الاستدعاءات إلى المزودين عبر عميل HTTP الخاص بـ Laravel (لذا يعمل `Http::fake()` في الاختبارات)، دون تتبع عمليات إعادة التوجيه، وخلال `edge.timeout` ثانية (10).
- يُسجَّل كل تشغيل (`shieldon_edge_syncs`، و`shieldon_edge_entries`؛ ولا يُسجَّل التشغيل التجريبي). تعرض لوحة معلومات لوحة التحكم آخر تشغيل لكل مزود، ويوضح كل حظر دائم في صفحة القواعد ما إذا كان موجوداً عند الطرف، أو جزئياً، أو بانتظار المزامنة التالية، أو مستبعداً عنه مع السبب (استثناء، أو مزود لا يستطيع استيعابه، مثل حظر IPv6 دون مجموعة IPv6 في AWS). يعيد المسار `GET {panel.path}/api/edge` النتيجة نفسها.

## صفحة جدران الحماية الطرفية

![صفحة جدران الحماية الطرفية: تبويبات للنظرة العامة ولكل مزود، وجدول حالة المزامنة الذي يظهر مزامنة Cloudflare وAWS مع روابط لعناوينهما المحتجزة، وجدول نطاقات شبكة الطرف.](../../images/panel-edge.png)

تتيح صفحة **Edge firewalls** في لوحة التحكم (صلاحية `edge:view` لعرضها، و`settings:update` لحفظها) إعداد المفاتيح نفسها دون نشر جديد: مفتاح تشغيل كل مزود (`edge.drivers`)، و`dry_run`، و`sync_on_change`، و`skip_trusted_bots`، و`max_entries`، و`never_block`، وكل حقل لكل مزود (`edge.providers.<provider>.<field>`). وتُقرأ `delay` و`timeout` و`lock_store` و`queue` من ملف التكوين فقط. وتنطبق القواعد نفسها المتبعة في صفحة الإعدادات:

- القيمة المحفوظة هناك تحل محل القيمة الموجودة في `config/shieldon.php` و`.env` بدءاً من المزامنة التالية، دون نشر؛ ويقوم "Use config value" بنسيانها وإعادة تلك القيمة الأصلية. يوضح كل حقل مصدر قيمته. ومع `sync_on_change`، يضع التغيير نفسه مزامنة في الطابور.
- يُرفض تشغيل مزود عندما يتعذر بناؤه (حقل مفقود أو غير صالح الصيغة)، مع ظهور الرسالة بجانب الحقل.
- بيانات الاعتماد (`cloudflare.api_token`، و`aws.secret_access_key`، و`aws.session_token`، و`google.credentials`، و`azure.client_secret`) مخصصة للكتابة فقط: تُحفظ مشفرة بواسطة `APP_KEY` حصراً، ولا تُرسل أبداً إلى المتصفح، ولا تُسجَّل في السجلات، ولا ترد في أي رسالة. تتطلب معرفة ما إذا كان أحدها مضبوطاً ومصدره صلاحية `edge_credentials:view`؛ ويتطلب تغييره صلاحية `edge_credentials:update` و[تأكيد كلمة المرور](panel-accounts.md) مؤخراً. توفر الصفحة خيارات الإدخال أو الاستبدال، والمسح (دون أي بيانات اعتماد، حتى لو احتوى `.env` عليها)، واستخدام قيمة التكوين. يجب أن يكون مفتاح Google هو نص JSON نفسه (ملصوقاً أو محمّلاً من ملفه)؛ إذ لا يُقرأ مسار ملف المفتاح إلا من `config/shieldon.php`، حتى لا تتمكن اللوحة من جعل الخادم يقرأ ملفات.
- بعد تدوير `APP_KEY`، يتعذر فك تشفير بيانات الاعتماد المخزنة ما لم يُدرج المفتاح القديم في `APP_PREVIOUS_KEYS`: يبلغ أولئك المزودون عن "stored encrypted with another key"، ويسمّي `shieldon:doctor` الإعدادات التي يجب إعادة إدخالها.
- يبني زر **Test connection** (`edge:test`، 10 مرات في الدقيقة) المزود من الإعدادات المحفوظة، سواء أكان مفعلاً أم لا، ويقرأ قائمته: عدد الإدخالات المحتجزة، أو رسالة المزود الآمنة. ويضع زر **Sync now** (`edge:sync`، 6 مرات في الدقيقة) مزامنة في الطابور فوراً، كما يفعل الحظر، لذا ينطبق `dry_run` والقفل؛ وعلى اتصال `sync` ينفذها قبل أن تتلقى الصفحة الرد.
- يظهر الإعداد المسبق للوكيل الموثوق (`shieldon.trusted_proxies.preset`) للقراءة فقط: إذ يُقرأ مرة واحدة لكل عملية، وأي طرف خاطئ سيعطي كل زائر عنوان الطرف نفسه.

كل تغيير يتم إجراؤه في الصفحة يُسجَّل في [سجل التدقيق](admin-panel.md).

### ما يحتجزه كل مزود

![العناوين التي يحجبها Cloudflare: وقت المزامنة التي تعكسها القائمة، ونموذج لحظر عنوان ودفعه، والإدخالات المحتجزة المعلمة بـ removed at next sync مع روابط إلى صفحة القواعد، إضافة إلى تبويبات لعمليات الحظر المنتظرة والمستبعدة.](../../images/panel-edge-blocklist.png)

يسرد رابط "View addresses" في حالة المزامنة، لكل مزود مفعّل، ما احتجزه بعد آخر مزامنة له. ويُقرأ من المزامنة المسجلة، ويُبحث فيه ويُقسّم إلى صفحات على الخادم، وليس من المزود أبداً، حتى لا يتم إرسال مزود يحتجز عشرات الآلاف من الإدخالات دفعة واحدة. تُدرج الإدخالات بالترتيب النصي لعنوانها (ثابت، بحيث تكون الصفحات مستقرة، لكن IPv4 وIPv6 يتداخلان)؛ يطابق البحث جزءاً من العنوان، ويُكتب العنوان الكامل أولاً بالصيغة المعيارية (`2001:0DB8::1` يجد `2001:db8::1/128`). توجد ثلاثة تبويبات:

- **Held (المحتجزة)**: الإدخالات التي احتجزها المزود بعد المزامنة التي تعرض الصفحة وقتها، كل منها مع الحظر الدائم الذي يمثله (السبب، منذ متى، ورابط إليه في صفحة القواعد) وما ستفعله به المزامنة التالية: الإبقاء عليه، أو "Removed at next sync" مع السبب (لم يعد هناك حظر دائم، أو استثناء مثل `never_block`، أو تجاوز الحد الأقصى).
- **Waiting (المنتظرة)**: عمليات الحظر الدائمة التي لا يحتجزها المزود بعد.
- **Kept off (المستبعدة)**: عمليات الحظر الدائمة التي تستبعدها المزامنة التالية، مع ذكر الاستثناء.

تبقى عمليات الحظر الدائمة لديك هي المصدر الوحيد لما يُدفع، لذا فإن التغييرات المجراة هناك هي تغييرات عليها:

- **Add address** (`edge:create`) يحظر عنواناً بشكل دائم، كما تفعل صفحة القواعد. تحتفظ القواعد بعناوين مفردة، لذا يُرفض النطاق (أبقِ النطاق بعيداً عن الطرف باستخدام `never_block`)؛ والعنوان الذي لديه قاعدة مسبقاً يرد برمز 409، ليتم تعديله في صفحة القواعد.
- **Remove** (`edge:delete`)، لإدخال واحد أو تحديد يصل إلى 100، يسأل أولاً عن الكيفية: رفع الحظر (وتبدأ عدادات المرشّحات من جديد، كما في صفحة القواعد)، أو إبقاء الحظر على الموقع وإضافة العناوين إلى `never_block`. عندها يحتفظ إعداد وقت التشغيل بالقائمة السارية متضمنةً قائمة التكوين، لذا فإن أي تعديل لاحق لـ `never_block` في `config/shieldon.php` لا يطبق إلا بعد "Use config value"؛ ويوضح مربع الحوار ذلك.

كلا الإجراءين يُحفظان في قاعدة البيانات، ويُعلَن عنهما بالأحداث المعتادة (`IpBanned`، و`IpUnbanned`، و`SettingsUpdated`)، ويُسجَّلان في سجل التدقيق، ويضعان مزامنة في الطابور عند تفعيل `sync_on_change`؛ وإلى أن تعمل المزامنة يظهر الإدخال كمنتظر أو "Removed at next sync". تقتصر هذه التغييرات على 30 تغييراً في الدقيقة.

### نطاقات شبكة الطرف

تعرض بطاقة **Edge network ranges** النطاقات التي يثق بها كل [إعداد مسبق للوكيل الموثوق](#عنوان-ip-الحقيقي-للعميل-خلف-الطرف)، كما يقرأها كل خادم (النسخة في قاعدة البيانات، أو النطاقات التي يشحنها Shieldon): ما إذا كان هو الإعداد المسبق قيد الاستخدام، ومن أين تأتي (مرفقة، أو محدّثة في تاريخ معين، أو معدّلة من قبل مشرف في تاريخ معين، مع رابط المصدر)، وعدد نطاقات IPv4 وIPv6، وسبب تعذر استخدام نسخة مخزنة إن وجد. يمكن البحث في قائمة كل طرف وتقسيمها إلى صفحات، والتحقق مما إذا كان عنوان ما داخلها، وتعديل نسخة قاعدة البيانات تلك:

- **Add ranges** (`edge:create`): بالإضافة إلى العرض المسموح به في قائمة المزود (لا `0.0.0.0/0`، ولا شيء أوسع مما يملكه الطرف)، يُرفض أي نطاق خاص أو حلقة استرجاع أو توثيق أو أي نطاق ذي غرض خاص آخر، لأن أي طرف لا يتصل من أحدها والثقة به ستتيح لأي شخص تسمية عنوان IP العميل الخاص به. مكان موازن التحميل الخاص بك هو `shieldon.trusted_proxies.proxies`.
- **Remove** (`edge:delete`) يطلب التأكيد أولاً، ويجب أن يبقى نطاق واحد على الأقل.
- **Refresh** (`edge:update`، 6 مرات في الدقيقة) يجلب قائمة Cloudflare أو AWS المنشورة (يتغير ملف Azure كل أسبوع: استخدم `shieldon:edge-ranges azure --file`؛ ولا تنشر Google أياً منها).
- **Reset** (`edge:update`) يحذف النسخة، فتسري النطاقات المرفقة مجدداً؛ ويتاح هذا الخيار كلما وُجدت نسخة مخزنة، بما في ذلك النسخة التي يتعذر قراءتها، حتى يمكن مسح نسخة تالفة من اللوحة.

يُجرى التعديل على النطاقات السارية ويُحفظ بالكامل مؤرخاً. ويستبدل التحديث القائمة بقائمة المزود شاملةً التعديلات، وتذكر الصفحة ذلك. يُكتب كل تغيير في قاعدة البيانات وفي مخزن التخزين المؤقت للإعدادات، فيستخدمه كل خادم خلال دقيقة واحدة دون نشر. يقتصر الإضافة والإزالة وإعادة الضبط على 30 عملية في الدقيقة.

## المزودون

أسماء المزودين هي `cloudflare` و`aws` و`google` (أو `gcp`) و`azure`. يقدم كل قسم الإعداد بأقل الأذونات الممكنة، والحقول، والحدود التي يجب إبقاء `max_entries` ضمنها. وترد كيفية تخاطب كل محرك مع واجهة برمجة تطبيقات مزوده في [EDGE.md](../../3.x/design/EDGE.md#how-each-driver-talks-to-its-provider).

### Cloudflare

**قائمة IP (IP list)** واحدة على مستوى الحساب، تستخدمها **قاعدة WAF مخصصة** واحدة على كل نطاق (zone) يجب أن يسقط العملاء.

1. أنشئ قائمة مخصصة من نوع IP في الحساب (Manage Account > Configurations > Lists)، مثلاً `shieldon_bans`. لا تستخدمها لأي غرض آخر: فالمزامنة تحذف أي شيء لم تضعه هناك.
2. أضف قاعدة WAF مخصصة إلى النطاق، بالتعبير `ip.src in $shieldon_bans`، والإجراء Block ([استخدام القوائم في التعبيرات](https://developers.cloudflare.com/waf/tools/lists/use-in-expressions/)).
3. أنشئ رمز API بالصلاحية الوحيدة **Account Filter Lists Edit** لذلك الحساب ([صلاحيات نقاط نهاية العناصر](https://developers.cloudflare.com/api/resources/rules/subresources/lists/subresources/items/methods/list/)).
4. اضبط `cloudflare_api_token` و`cloudflare_account_id` و`cloudflare_list_id` (`SHIELDON_EDGE_CLOUDFLARE_*`؛ 32 محرفاً ست عشرياً لكل من المعرّفين؛ يظهر معرّف القائمة في رابطها بلوحة التحكم، أو من `GET /accounts/{account_id}/rules/lists`).

الحدود ([القوائم المخصصة](https://developers.cloudflare.com/waf/tools/lists/custom-lists/)، [التوفر](https://developers.cloudflare.com/waf/tools/lists/#availability)، [واجهة برمجة القوائم](https://developers.cloudflare.com/waf/tools/lists/lists-api/)):

- تقبل قائمة IP عناوين ونطاقات IPv4 من `/8` إلى `/32` وعناوين ونطاقات IPv6 من `/12` إلى `/128`؛ وتُرفض النطاقات الأوسع.
- عناصر القائمة عبر جميع القوائم المخصصة: 10,000 في خطط Free وPro وBusiness، و500,000 في Enterprise؛ وقائمة مخصصة واحدة في Free. اضبط `max_entries` أقل من حد خطتك مطروحاً منه ما تحتجزه القوائم الأخرى.
- بحد أقصى 1,000,000 تغيير عنصر، وبحد أقصى 30,000 طلب API يغيّر العناصر، خلال 12 ساعة. كل دفعة (batch) هي طلب واحد، لذا أبقِ حجم الدفعة كبيراً: مع القيمة الافتراضية 1000 والتشغيل كل خمس دقائق لا يقترب الأمر من أي من الحدين، أما حجم دفعة قدره 1 فقد يصل إلى حد الطلبات.
- لا توثّق Cloudflare حداً أقصى للعناصر في الطلب الواحد؛ وحجم الدفعة (1000 افتراضياً، بحد أقصى 10,000) هو اختيار المحرك نفسه.

### AWS WAF

**مجموعتا IP (IP sets)**، واحدة `IPV4` وواحدة `IPV6` (تحتفظ مجموعة IP بإصدار عنوان واحد فقط)، وتُشار إلى كل منهما ببيان مرجع مجموعة IP في قاعدة Block ضمن قائمة التحكم بالوصول للويب (web ACL). يدير محرك واحد كلتيهما، فلا يُبلَّغ عن أي حظر كغير مدعوم؛ وإذا أعطيته مجموعة واحدة فقط فستُستبعد عمليات حظر الإصدار الآخر بصفتها `unsupported`.

1. أنشئ مجموعتي IP في منطقة (Region) قائمة web ACL (بالنسبة لـ CloudFront، النطاق `CLOUDFRONT` في `us-east-1`)، مثلاً `shieldon-v4` (لـ IPv4) و`shieldon-v6` (لـ IPv6)، فارغتين. لا تستخدمهما لأي غرض آخر.
2. أضف قاعدة إلى قائمة web ACL: مطابقة "IP set" على كل مجموعة، بالإجراء Block (أو قاعدة واحدة بعبارة OR على كلتيهما).
3. أنشئ هوية IAM للمزامنة بهذه السياسة فقط (تظهر معرّفات ARN في صفحة كل مجموعة IP):

   ```json
   {
     "Version": "2012-10-17",
     "Statement": [{
       "Effect": "Allow",
       "Action": ["wafv2:GetIPSet", "wafv2:UpdateIPSet"],
       "Resource": [
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v4/a1b2c3d4-...",
         "arn:aws:wafv2:us-east-1:123456789012:regional/ipset/shieldon-v6/a1b2c3d4-..."
       ]
     }]
   }
   ```

   مع `aws_scope` بقيمة `CLOUDFRONT` تكون المجموعات عالمية، فتصبح صيغة ARN الخاصة بها `arn:aws:wafv2:us-east-1:123456789012:global/ipset/shieldon-v4/...` ([الإجراءات والموارد ومفاتيح الشروط لـ AWS WAF V2](https://docs.aws.amazon.com/service-authorization/latest/reference/list_awswafv2.html)).
4. اضبط `aws_access_key_id`، و`aws_secret_access_key`، و`aws_region`، و`aws_ipv4_set_name` مع `aws_ipv4_set_id`، و`aws_ipv6_set_name` مع `aws_ipv6_set_id`، و`aws_scope` (`REGIONAL`، الافتراضي، أو `CLOUDFRONT`) (`SHIELDON_EDGE_AWS_*`). ومع بيانات الاعتماد المؤقتة، أضف أيضاً `aws_session_token`؛ وبما أنها تنتهي صلاحيتها، يجب أن يجدّدها ما يشغّل المزامنة.

المناطق التجارية ومناطق GovCloud (`us-gov-*`) مدعومة ([نقاط نهاية AWS WAF](https://docs.aws.amazon.com/general/latest/gr/waf.html))؛ وتُرفض مناطق الصين (`cn-*`) والمناطق المعزولة (`*-iso*-*`) كخطأ في إعداد `aws_region`. تخرج العناوين بصيغة CIDR (`192.0.2.44/32`)؛ ويُقبل كل نطاق باستثناء `/0`.

الحدود ([حصص AWS WAF](https://docs.aws.amazon.com/waf/latest/developerguide/limits.html)): 10,000 عنوان بصيغة CIDR لكل مجموعة IP (ثابت؛ يرفض المحرك كتابة المزيد، لذا أبقِ `max_entries` ضمن 10,000 لكل إصدار)؛ و100 مجموعة IP لكل حساب ومنطقة افتراضياً؛ واستدعاء واحد في الثانية لإجراء Update وخمسة في الثانية لإجراء Get، لكل حساب ومنطقة، وهو ما يبقي حجم الدفعة البالغ 10,000 (الافتراضي والأقصى) التشغيل ضمنه بأمان.

### Google Cloud Armor

لا تحتمل قاعدة سياسة أمان Cloud Armor سوى عشرة نطاقات ([الحصص](https://docs.cloud.google.com/armor/quotas))، لذا تذهب عمليات الحظر إلى **مجموعات عناوين** في Network Security يُشار إليها بقاعدة رفض واحدة. تكون المجموعة لـ IPv4 أو IPv6، ثابتة عند الإنشاء، وكذلك سعتها ([نظرة عامة](https://docs.cloud.google.com/armor/docs/address-groups-overview))، لذا يحتفظ المحرك باثنتين، واحدة لكل إصدار (يمكن ترك إحداهما). تتطلب مجموعات العناوين **Cloud Armor Enterprise** ولا تعمل إلا مع سياسات الأمان الخلفية العالمية. يسجل المحرك الدخول بمفتاح حساب الخدمة، الذي يحتاج إلى إضافة openssl في PHP.

الإعداد ([إعداد مجموعات العناوين](https://docs.cloud.google.com/armor/docs/address-groups-using)):

1. فعّل واجهة Network Security API (`networksecurity.googleapis.com`).
2. أنشئ المجموعات، مثلاً:

   ```sh
   gcloud network-security address-groups create shieldon-v4 \
       --location global --type IPv4 --capacity 10000 --purpose CLOUD_ARMOR
   gcloud network-security address-groups create shieldon-v6 \
       --location global --type IPv6 --capacity 10000 --purpose CLOUD_ARMOR
   ```

3. أضف قاعدة رفض إلى سياسة الأمان الخلفية، بالتعبير `evaluateAddressGroup('shieldon-v4', origin.ip) || evaluateAddressGroup('shieldon-v6', origin.ip)`.
4. أنشئ حساب خدمة ومفتاح JSON له، وامنحه، على المشروع، دوراً مخصصاً يحتوي فقط على `networksecurity.addressGroups.get` و`networksecurity.addressGroups.update` و`networksecurity.operations.get` (الأذونات التي تسميها مراجع [get](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/get) و[addItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/addItems) و[removeItems](https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups/removeItems)، وقراءة العمليات التي تبدؤها). كما يعمل الدور المحدد مسبقاً Compute Network Admin، لكنه يمنح صلاحيات أكثر بكثير.
5. اضبط `google_credentials` (مفتاح JSON نفسه، أو مسار الملف الذي يحمله، بحيث يكون قابلاً للقراءة من عملية المزامنة فقط)، و`google_ipv4_group` و/أو `google_ipv6_group`، واختيارياً `google_project_id` (`project_id` الخاص بالمفتاح افتراضياً) و`google_location` (`global`) (`SHIELDON_EDGE_GOOGLE_*`).

الحدود ([الحصص](https://docs.cloud.google.com/armor/quotas)): تستوعب المجموعة حتى السعة المحددة عند إنشائها، بحد أقصى 150,000 نطاق IPv4 أو 50,000 نطاق IPv6؛ ويغيّر الاستدعاء الواحد بحد أقصى 50,000 نطاق IPv4 أو 20,000 نطاق IPv6، لذا فإن حجم الدفعة (1000 افتراضياً) يكون بحد أقصى 20,000. كما تُحسب سعة جميع المجموعات على مستوى المشروع ضمن حصة المشروع وحصة المؤسسة، حيث يُحسب نطاق IPv6 ثلاث مرات. أبقِ `max_entries` ضمن سعة المجموعات؛ فبعدها ترفض Google التغيير وتوضح النتيجة ذلك.

### Azure WAF

قواعد مخصصة بشرط `IPMatch` في سياسة WAF لـ **Front Door** أو **Application Gateway**. يمتلك المحرك القواعد المسماة `{prefix}1`، `{prefix}2`، ... (`ShieldonBans1`، ... افتراضياً) بالأولويات من `azure_first_priority` صعوداً (90 إلى 99 افتراضياً)، ويترك كل قاعدة وإعداد آخر في السياسة كما قرأه. تستوعب القاعدة الواحدة 600 نطاق بحد أقصى، لذا تُقسّم عمليات الحظر على عدد القواعد اللازم، حتى `azure_max_rules` (10 افتراضياً).

1. أنشئ (أو اختر) سياسة WAF المرتبطة بنقطة نهاية Front Door أو Application Gateway. أبقِ الأولويات من `azure_first_priority` إلى `azure_first_priority + azure_max_rules - 1` شاغرة: ترفض المزامنة العمل ما دامت قاعدة أخرى تشغل إحداها.
2. سجّل تطبيقاً في Entra ID، وأنشئ سر عميل (client secret) له، وامنح كيان الخدمة (service principal) الخاص به، على السياسة فقط، دوراً مخصصاً يتضمن:
   - Front Door: `Microsoft.Network/frontDoorWebApplicationFirewallPolicies/read` و`/write`؛
   - Application Gateway: `Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies/read` و`/write`
   ([أذونات الشبكات](https://learn.microsoft.com/en-us/azure/role-based-access-control/permissions/networking)).
3. اضبط `azure_tenant_id`، و`azure_client_id`، و`azure_client_secret`، و`azure_subscription_id`، و`azure_resource_group`، و`azure_policy_name`، و`azure_policy_type` (`front_door`، الافتراضي، أو `application_gateway`)، واختيارياً `azure_rule_prefix`، و`azure_first_priority`، و`azure_max_rules`، و`azure_values_per_rule`، و`azure_match_variable`، و`azure_ipv6` (أدناه) (`SHIELDON_EDGE_AZURE_*`؛ يسرد `config/shieldon.php` ما يقرؤه من `.env`).

العنوان الذي تقارنه القاعدة:

- يمتلك Front Door كلاً من `SocketAddr`، وهو العنوان الذي اتصل بـ Front Door، و`RemoteAddr`، وهو عنوان العميل الأصلي، عادةً من `X-Forwarded-For` الذي يستطيع العميل كتابته ([قواعد تقييد IP](https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction)). `SocketAddr` هو نظير TCP، الذي يمرره Front Door في `X-Azure-SocketIP` ويلحقه كأبعد إدخال إلى اليمين في `X-Forwarded-For`؛ بينما يطابق `RemoteAddr` ترويسة `X-Azure-ClientIP` التي تقول Microsoft إنها "can be arbitrarily overwritten by a user" ([ترويسات Front Door HTTP](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)). يستخدم المحرك `SocketAddr` افتراضياً، وهو عنوان لا يستطيع العميل المحظور تغييره. يجب أن يتوافق `azure_match_variable` مع الترويسة التي يقرأ منها Shieldon عنوان IP العميل: مع `SocketAddr`، اقرأ `X-Azure-SocketIP` (أو أبعد إدخال إلى اليمين في `X-Forwarded-For`)، وليس `X-Azure-ClientIP` أبداً، وإلا فسيحظر Shieldon عنواناً كتبه العميل وتقارن قاعدة الطرف عنواناً آخر (بل قد يتسبب `X-Forwarded-For` مزوّر في حجب عنوان شخص آخر). يقرأ الإعداد المسبق للوكيل الموثوق `azure` ترويسة `X-Azure-SocketIP`. لا تضبط `RemoteAddr` إلا عندما يقف وكيل موثوق أمام Front Door ويقرأ Shieldon العنوان الذي يمرره.
- تقارن قواعد Application Gateway القيمة `RemoteAddr`، وهي عنوان الاتصال، ولا يقبل `IPMatch` الخاص بها سوى IPv4 ([القواعد المخصصة](https://learn.microsoft.com/en-us/azure/web-application-firewall/ag/custom-waf-rules-overview))؛ وتُستبعد عمليات حظر IPv6 بصفتها `unsupported`.
- لا تذكر مراجع Front Door ما إذا كان `IPMatch` يقبل IPv6، لذا تُستبعد عمليات حظر IPv6 هناك أيضاً ما لم يُضبط `azure_ipv6`؛ جرّبه على سياستك قبل ضبطه، لأن رفض الكتابة يوقف عمليات حظر IPv4 أيضاً.

الحدود ([Front Door](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-front-door-standard-and-premium-service-limits)، [Application Gateway](https://learn.microsoft.com/en-us/azure/azure-resource-manager/management/azure-subscription-service-limits#azure-application-gateway-limits)): 100 قاعدة مخصصة لكل سياسة في كليهما، مشتركة مع قواعدك الخاصة؛ و600 نطاق IP لكل قاعدة مخصصة (Front Door classic) أو لكل شرط مطابقة (Front Door Standard وPremium)؛ و540 نطاق IP لكل شرط مطابقة في Application Gateway، و600 مع CRS 3.2 أو DRS. القيمة الافتراضية لـ `azure_values_per_rule` هي 600 في Front Door و540 في Application Gateway (بحد أقصى 600)، وتمتد أولويات Application Gateway من 1 إلى 100. يرفض المحرك كتابة أكثر من `azure_max_rules × azure_values_per_rule` إدخال (6,000 أو 5,400 افتراضياً)؛ أبقِ `max_entries` ضمن هذا الحد.

## عنوان IP الحقيقي للعميل خلف الطرف

خلف طرف ما، يأتي الاتصال من الطرف نفسه: لذا سيقع كل حظر على عنوان الطرف. اضبط `SHIELDON_TRUSTED_PROXY_PRESET` (`shieldon.trusted_proxies.preset`) على اسم الطرف، وسيقرأ Shieldon عنوان العميل من ترويسة الطرف، فقط عندما يأتي الاتصال من النطاقات المنشورة للطرف (أو الوكلاء المدرجين في `shieldon.trusted_proxies.proxies`)، مع تتبع `X-Forwarded-For` من اليمين. إعداد مسبق واحد في كل مرة: إذ ترسل الأطراف ترويسات مختلفة.

| الإعداد المسبق | الترويسة | النطاقات الموثوقة | المصادر |
|---|---|---|---|
| `cloudflare` | `CF-Connecting-IP` | نطاقات IP الخاصة بـ Cloudflare | [ترويسات HTTP](https://developers.cloudflare.com/fundamentals/reference/http-headers/)، [واجهة قائمة IP](https://developers.cloudflare.com/api/resources/ips/methods/list/) |
| `aws` | `X-Forwarded-For` | خوادم CloudFront المواجهة للأصل (`CLOUDFRONT_ORIGIN_FACING`) | [سلوك الأصل المخصص](https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html)، [صيغة ip-ranges.json](https://docs.aws.amazon.com/vpc/latest/userguide/aws-ip-syntax.html) |
| `google` (أو `gcp`) | `X-Forwarded-For`، مطروحاً منه عنوان موازن التحميل نفسه | `130.211.0.0/22`, `35.191.0.0/16`, `2600:2d00:1:1::/64` | [موازن تحميل التطبيقات الخارجي](https://docs.cloud.google.com/load-balancing/docs/https) |
| `azure` | `X-Azure-SocketIP` | وسم الخدمة `AzureFrontDoor.Backend` | [ترويسات Front Door](https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol)، [أمان الأصل](https://learn.microsoft.com/en-us/azure/frontdoor/origin-security)، [تنزيل وسوم الخدمة](https://www.microsoft.com/download/details.aspx?id=56519) |

- يلحق موازن تحميل Google القيمة `client, load-balancer` بترويسة `X-Forwarded-For`، لذا يتخطى الإعداد المسبق إدخالاً واحداً بعد كل قفزة من نطاقات Google، وعندئذٍ فقط؛ فلا يزيح أي وكيل عكسي خاص بك أمام PHP عنوان العميل.
- `X-Azure-SocketIP` هو العنوان الذي تقارنه قواعد `SocketAddr` في Front Door؛ ولا تُقرأ ترويسة `X-Azure-ClientIP` القابلة للكتابة من العميل أبداً.
- لا يمتلك موازن تحميل التطبيقات في AWS (ALB) نطاقات منشورة: أضف شبكاته الفرعية إلى `proxies`. وخلف CloudFront وALB معاً، يثق الإعداد المسبق بكليهما.
- تُشحن النطاقات مع Shieldon، مرفقةً بتاريخ نشرها. يجلب الأمر `php artisan shieldon:edge-ranges [preset]` قوائم Cloudflare وAWS (أو يقرأ ملف وسوم خدمة Azure عبر `--file`، لأن Microsoft تنشره خلف صفحة تنزيل) ويخزنها في قاعدة البيانات (صف في جدول `shieldon_files`)، التي تتقدم عندها على البيانات المرفقة. يقرأ كل خادم تلك النسخة الواحدة، لذا شغّله على خادم واحد أسبوعياً. يقرأ الطلب النسخة من مخزن التخزين المؤقت للإعدادات (ومن الجدول عند فقدانها، ثم مرة كل `cache_ttl`)، ويكتب التحديث النتيجة في التخزين المؤقت فوراً؛ ويحتفظ العامل طويل الأمد بها في الذاكرة لمدة دقيقة. لا يُجلب شيء أثناء الطلب. وتوثّق Google نطاقاتها نثرياً فقط، لذا تتغير مع إصدارات Shieldon.
- يحذّر `shieldon:doctor` عندما يتجاوز عمر النطاقات المستخدمة 90 يوماً أو عندما يتعذر قراءة النسخة المخزنة أو استخدامها. وتعرض اللوحة النسخة نفسها وتعدلها ([نطاقات شبكة الطرف](#نطاقات-شبكة-الطرف))؛ وأي تحديث لاحق يستبدل تلك التعديلات.

يغطي هذا `Visitor` الخاص بـ Shieldon فقط. وتُترك `TrustProxies` و`Request::ip()` في Laravel دون مساس، لذا اضبطهما أيضاً لبقية التطبيق (بالنسبة لـ Cloudflare، ثق بنطاقاته واقرأ `CF-Connecting-IP`، أو استخدم حزمة تقوم بذلك). ومع وجود موازن تحميل بين الطرف وPHP، راجع [التشغيل على عدة خوادم](several-servers.md).

## انظر أيضاً

- [fail2ban](fail2ban.md): الحجب على خادم واحد يُوصَل إليه مباشرة، دون طرف.
- [EDGE.md](../../3.x/design/EDGE.md): تصميم المزامنة، للمساهمين.
- [أوامر Artisan](artisan.md): `shieldon:edge-sync`، و`shieldon:edge-ranges`، و`shieldon:doctor --edge`.
