<?php

declare(strict_types=1);

// The panel's API docs in this language: each English text of the
// OpenAPI document and the MCP catalog => its translation. A key must
// match the English exactly; see Shieldon\Laravel\Http\Panel\DocsTranslator.
return [
    'Shieldon REST API' => 'واجهة برمجة التطبيقات Shieldon REST API',
    'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.' => 'قواعد جدار الحماية وسجلاته وجدران حماية الحافة وسجل التدقيق، للنصوص البرمجية والوكلاء.',
    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, and loses a scope as soon as its account does.

Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.

A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.

Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC. The examples use addresses set aside for documentation (RFC 5737, RFC 3849); a real ban made with a key refuses them as reserved.' => 'يحمل كل طلب مفتاح API أُنشئ من شاشة مفاتيح API في اللوحة: `Authorization: Bearer shd_...`. يحمل المفتاح نطاقات ("resource:action") يملكها حسابه نفسه، ويُتحقَّق منه مجددًا مع كل طلب: يتوقف عن العمل عند إبطاله أو انتهاء صلاحيته أو استخدامه من عنوان خارج قائمة السماح الخاصة به أو عند حذف حسابه، ويفقد أي نطاق بمجرد أن يفقده حسابه.

تشترك الأخطاء في بنية واحدة: `{"error": {"code", "message"}}`، مع الحقل `fields` عند 422، و`permission` عند 403، و`retry_after` عند 429. لكل مفتاح حدّ لعدد الطلبات في الدقيقة (`X-RateLimit-Limit` و`X-RateLimit-Remaining`)؛ وعند تجاوزه تكون الاستجابة 429 مع ترويسة `Retry-After`.

يُرفَض الحظر المُنشأ بمفتاح (422، ويوضح `refusal` السبب) إذا استهدف عنوانًا خاصًا أو محجوزًا، أو عناوين الخادم نفسه (`never_block` للحافة)، أو عنوانًا في قائمة السماح، أو زاحف محرك بحث موثَّقًا، أو عند تجاوز حدّ عمليات الحظر في الساعة للمفتاح (429، `refusal`: `limit`). أما المفتاح الذي تتطلب عمليات الكتابة به موافقة شخص، فيقتصر هنا على القراءة فقط؛ وتمر عمليات الكتابة به عبر خادم MCP الذي يعلّقها بانتظار الموافقة.

يُسجَّل كل تغيير يُجرى بمفتاح في سجل التدقيق باسم المفتاح. الأوقات بصيغة ISO 8601 بتوقيت UTC. وتستخدم الأمثلة عناوين مخصَّصة للتوثيق (RFC 5737 وRFC 3849)؛ وسيرفضها الحظر الفعلي بمفتاح باعتبارها عناوين محجوزة.',
    'The key in use.' => 'المفتاح قيد الاستخدام.',
    'What the firewall stopped lately.' => 'ما أوقفه جدار الحماية مؤخرًا.',
    'Stored allows and bans.' => 'قواعد السماح والحظر المحفوظة.',
    'Blocked and challenged requests.' => 'الطلبات المحظورة والخاضعة للتحقق.',
    'The edge firewalls: status, sync and blocklists.' => 'جدران حماية الحافة: الحالة والمزامنة وقوائم الحظر.',
    'The settings in force (read only; credentials never shown).' => 'الإعدادات السارية (للقراءة فقط؛ لا تُعرَض بيانات الاعتماد أبدًا).',
    'Who changed what.' => 'من غيّر ماذا.',
    'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").' => 'كيفية إعداد التثبيت وما إذا كان سليمًا (للقراءة فقط؛ تُعرَض الأسرار فقط كـ "set" أو "not set").',
    'The key in use: its name, scopes and limits.' => 'المفتاح قيد الاستخدام: اسمه ونطاقاته وحدوده.',
    'OK.' => 'تم بنجاح.',
    'This document.' => 'هذا المستند.',
    'The dashboard\'s figures and how the firewall is set up.' => 'أرقام لوحة المعلومات وكيفية إعداد جدار الحماية.',
    'The stored rules, newest first; ?ip= for one address.' => 'القواعد المحفوظة، الأحدث أولًا؛ واستخدم ?ip= لعنوان واحد.',
    'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.' => 'السماح بعنوان أو حظره، بشكل دائم أو لعدد من الثواني. يعيد 409 إذا كانت له قاعدة بالفعل.',
    'An IPv4 or IPv6 address.' => 'عنوان IPv4 أو IPv6.',
    'For how long; null or left out for good.' => 'مدة السريان؛ null أو يُترَك فارغًا للحظر الدائم.',
    'The rule of one address.' => 'قاعدة عنوان واحد.',
    'Store a rule for the address, replacing any it has.' => 'حفظ قاعدة للعنوان مع استبدال أي قاعدة حالية له.',
    'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.' => 'رفع حظر أو إلغاء سماح. يؤدي رفع الحظر إلى تصفير عدّادات المرشّحات للعنوان ما لم تكن قيمة reset_counters تساوي 0.',
    'Removed.' => 'تمت الإزالة.',
    'The log of blocked and challenged requests, newest first.' => 'سجل الطلبات المحظورة والخاضعة للتحقق، الأحدث أولًا.',
    'How the edge firewalls are set up and what the last sync of each did. Never a credential.' => 'كيفية إعداد جدران حماية الحافة وما فعلته آخر مزامنة لكل منها. دون أي بيانات اعتماد أبدًا.',
    'Queue a sync of the edge firewalls now. 422 when none is switched on.' => 'جدولة مزامنة لجدران حماية الحافة الآن. يعيد 422 إذا لم يكن أي منها مفعَّلًا.',
    'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.' => 'قراءة قائمة المزوّد بالإعدادات المحفوظة دون تغيير أي شيء. عند الفشل يُعاد "ok": false مع رسالة آمنة.',
    'What the provider holds after its last sync, or the bans pending or kept off it.' => 'ما يحتفظ به المزوّد بعد آخر مزامنة، أو عمليات الحظر المعلّقة أو المستبعَدة منه.',
    'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.' => 'حظر عنوان بشكل دائم؛ تدفعه المزامنة التالية إلى كل مزوّد. يعيد 409 إذا كانت له قاعدة بالفعل.',
    'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.' => 'إزالة عناوين من جدران حماية الحافة: برفع حظرها، أو الإبقاء على الحظر وإدراج العناوين في never_block.',
    'The settings in force, each with its value, default and whether it is stored.' => 'الإعدادات السارية، مع قيمة كل منها وقيمته الافتراضية وما إذا كان محفوظًا.',
    'The audit log, newest first.' => 'سجل التدقيق، الأحدث أولًا.',
    'Part of the name an entry was recorded under, in any case.' => 'جزء من الاسم الذي سُجّل الإدخال تحته، بغضّ النظر عن حالة الأحرف.',
    'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).' => 'كيفية إعداد التثبيت (الإصدارات، البيئة، خيارات config/shieldon.php مع متغيّر البيئة الذي يضبط كلًا منها، والإعدادات والمسارات المخزَّنة مؤقتًا) وفحوصات shieldon:doctor دون اتصالات شبكية. وتظهر بيانات الاعتماد وAPP_KEY والرموز وروابط webhook فقط كـ true (مضبوط) أو false (غير مضبوط).',
    'An API key: "shd_" followed by its id and secret.' => 'مفتاح API: يبدأ بـ "shd_" متبوعًا بمعرّفه وسرّه.',
    'ISO 8601, inclusive.' => 'بصيغة ISO 8601، شاملًا الحدّ.',
    'ISO 8601, exclusive.' => 'بصيغة ISO 8601، غير شامل للحدّ.',
    'No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.' => 'لا يوجد مفتاح، أو أن المفتاح غير معروف أو مُبطَل أو منتهي الصلاحية أو مستخدَم من عنوان غير مسموح به أو أن حسابه محذوف.',
    'The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.' => 'يفتقر المفتاح إلى الصلاحية (error.permission)، أو يفتقر إليها حسابه. والمفتاح الذي تتطلب عمليات الكتابة به موافقة شخص يقتصر هنا على القراءة فقط: إذ ترد أي عملية كتابة يملك صلاحيتها بـ error.approval_required تساوي true؛ نفّذها عبر خادم MCP أو باستخدام مفتاح لا يتطلب موافقة.',
    'Not found.' => 'غير موجود.',
    'The address has a rule already. On /edge/blocklist the message ends "; change it on the Rules page." instead.' => 'للعنوان قاعدة بالفعل. وفي المسار /edge/blocklist تنتهي الرسالة بـ "; change it on the Rules page." بدلًا من ذلك.',
    'The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.' => 'تم رفض المُدخل؛ يحتوي error.fields على الرسائل حسب كل حقل، ويوضح error.refusal سبب تعذّر إنشاء الحظر بالمفتاح.',
    'Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.' => 'تم تجاوز حدّ الطلبات للمفتاح أو حدّ عمليات الحظر في الساعة (error.refusal "limit")، أو وردت محاولات كثيرة بمفاتيح مرفوضة من هذا العنوان؛ راجع Retry-After.',
    'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.' => 'يملك المفتاح الصلاحية، لكن عمليات الكتابة به تتطلب موافقة شخص: لذلك يقتصر على القراءة فقط في واجهة REST API.',
    'Why a hard limit refused a ban.' => 'سبب رفض الحظر بموجب حدّ صارم.',
    'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".' => 'ما يمثّله الصف (mcp، rest_api، debug...)، أو اسم متغيّر البيئة في "variables".',
    'For kind "secret", only whether it is set.' => 'للنوع "secret"، يوضح فقط ما إذا كان مضبوطًا أم لا.',
    'The config key, such as shieldon.mcp.enabled.' => 'مفتاح الإعداد، مثل shieldon.mcp.enabled.',
    'The environment variable config/shieldon.php reads it from.' => 'متغيّر البيئة الذي يقرأ منه config/shieldon.php هذه القيمة.',
    'The panel page it can be changed on: a stage\'s options are changed on its card of the Rule components page.' => 'صفحة اللوحة التي يمكن تغييره منها: تُغيَّر خيارات كل مرحلة من بطاقتها في صفحة مكونات القواعد.',
    'The inspection stage whose option it is (ip, frequency...), shown on that stage\'s card of the Rule components page; null for the others.' => 'مرحلة الفحص التي يتبع لها هذا الخيار (ip، frequency...)، وتظهر في بطاقة تلك المرحلة بصفحة مكونات القواعد؛ أو null لغيرها.',
    'A value stored from the panel is in force over the configuration.' => 'تسري القيمة المحفوظة من اللوحة على حساب قيمة ملف الإعداد.',
    'The command that changes it.' => 'الأمر الذي يغيّرها.',
    'Empty: it continues the check before it.' => 'فارغ: يواصل الفحص السابق له.',
    'The configuration file the variables were read from.' => 'ملف الإعداد الذي قُرئت منه المتغيرات.',
    'The public id, after "shd_".' => 'المعرّف العام، بعد "shd_".',
    'What the key was given.' => 'النطاقات الممنوحة للمفتاح.',
    'What it may do now: its scopes its account still holds.' => 'ما يُسمح له به الآن: نطاقاته التي لا يزال حسابه يملكها.',
    'Requests a minute.' => 'الطلبات في الدقيقة.',
    'Its writes need a person\'s approval: it only reads on this API.' => 'تتطلب عمليات الكتابة به موافقة شخص: يقتصر على القراءة فقط في هذه الواجهة.',
    'The most bans it may make in an hour.' => 'أقصى عدد من عمليات الحظر التي يمكنه إجراؤها في الساعة.',
    'Shieldon is the web application firewall of this site. Use these tools to see what it
blocks and why, and, when the key allows, to ban or unban an address or push the bans to
the edge firewalls.

- Read first: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
- Every write tool (ban_ip, unban_ip, sync_edge) takes "dry_run": true to show what it
  would do without doing it. Use it before a real call, and give a "note" saying why.
- Some keys need a person\'s approval for every write: the answer is then "pending", and
  nothing happens until someone approves it in the panel. Do not ask again.
- Some addresses can never be banned with a key: private and reserved ranges, the
  server\'s own addresses, allowed addresses and verified search engine crawlers. Each key
  also has a limit of bans an hour. A refusal says which; do not try to work around it.' => 'Shieldon هو جدار حماية تطبيقات الويب لهذا الموقع. استخدم هذه الأدوات لمعرفة ما
يحظره ولماذا، وعندما يسمح المفتاح، لحظر عنوان أو رفع الحظر عنه أو دفع عمليات الحظر إلى
جدران حماية الحافة.

- اقرأ أولًا: get_dashboard، search_logs، list_rules، check_ip، explain_ip، get_edge_status.
- تقبل كل أداة كتابة (ban_ip، unban_ip، sync_edge) الخيار "dry_run": true لعرض ما
  ستفعله دون تنفيذه. استخدمه قبل الاستدعاء الفعلي، وأرفق "note" توضّح السبب.
- تحتاج بعض المفاتيح إلى موافقة شخص لكل عملية كتابة: تكون الاستجابة حينها "pending"،
  ولا يُنفَّذ شيء حتى يوافق عليه أحد الأشخاص في اللوحة. لا تكرر الطلب.
- لا يمكن أبدًا حظر بعض العناوين بمفتاح: النطاقات الخاصة والمحجوزة، وعناوين الخادم
  نفسه، والعناوين المدرجة في قائمة السماح، وزواحف محركات البحث الموثَّقة. كما أن لكل
  مفتاح حدًّا لعمليات الحظر في الساعة. يوضّح الرفض السبب؛ لا تحاول الالتفاف عليه.',
    'Get the dashboard' => 'جلب لوحة المعلومات',
    'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.' => 'عدد الطلبات التي حظرها جدار الحماية خلال اليوم الأخير والأيام الأخيرة، والقواعد المحفوظة لديه، وكيفية إعداده (حالة التفعيل، والمراحل، وCAPTCHA، ومدة الحظر). يتطلب dashboard:view.',
    'Search the firewall log' => 'البحث في سجل جدار الحماية',
    'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.' => 'ما فعله جدار الحماية مع الزوار، الأحدث أولًا: العنوان، والإجراء (deny، challenge، queue)، والسبب، والطلب، والوقت، مع مرشّحات وصفحات. يتطلب logs:view.',
    'Only this IP address.' => 'عنوان IP هذا فقط.',
    'Only this action.' => 'هذا الإجراء فقط.',
    'Only this reason.' => 'هذا السبب فقط.',
    'From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.' => 'بدءًا من هذا الوقت بصيغة ISO 8601، مثل 2026-12-01T00:00:00Z.',
    'Before this ISO 8601 time.' => 'قبل هذا الوقت بصيغة ISO 8601.',
    'The page, from 1.' => 'رقم الصفحة، بدءًا من 1.',
    'Entries a page, 25 by default.' => 'عدد الإدخالات في الصفحة، 25 افتراضيًا.',
    'List the rules' => 'عرض القواعد',
    'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.' => 'القواعد المحفوظة، الأحدث أولًا: قواعد السماح والحظر وعمليات الحظر المؤقت من جدار الحماية، مع سبب كل منها وتاريخ انتهائها وحالتها لدى جدران حماية الحافة. يتطلب rules:view.',
    'Only the rule of this IP address.' => 'قاعدة عنوان IP هذا فقط.',
    'Only rules of this type.' => 'قواعد هذا النوع فقط.',
    'Rules a page, 25 by default.' => 'عدد القواعد في الصفحة، 25 افتراضيًا.',
    'Check an IP address' => 'فحص عنوان IP',
    'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.' => 'حالة عنوان IP: مسموح به، أو محظور، أو محظور مؤقتًا بواسطة جدار الحماية، أو بلا قاعدة؛ وما إذا كان يحق للمفتاح حظره أصلًا (النطاقات الخاصة والمحجوزة وعناوين الخادم نفسه والعناوين المسموح بها والزواحف الموثَّقة لا تُحظر أبدًا). يتطلب rules:view.',
    'The IPv4 or IPv6 address.' => 'عنوان IPv4 أو IPv6.',
    'Explain why an IP address is blocked' => 'توضيح سبب حظر عنوان IP',
    'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.' => 'سبب حظر عنوان IP: قاعدته (حظر يدوي من شخص، أو حظر مؤقت من جدار الحماية مع المرشّح الذي فرضه)، منذ متى وإلى متى، وأحدث إدخالات السجل الخاصة به، ملخَّصةً في جملة واحدة. يتطلب rules:view وlogs:view.',
    'Get the edge firewalls\' status' => 'جلب حالة جدران حماية الحافة',
    'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.' => 'جدران حماية الحافة (Cloudflare وAWS WAF وGoogle Cloud Armor وAzure WAF) التي تُدفَع إليها عمليات الحظر الدائم: أيها مفعَّل، وما إذا كانت في وضع التشغيل التجريبي (dry run) فقط، ومشكلات إعدادها، وما أضافته وأزالته واستبعدته آخر مزامنة لكل منها. دون أي بيانات اعتماد أبدًا. يتطلب edge:view.',
    'Ban an IP address' => 'حظر عنوان IP',
    'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.' => 'حظر عنوان IP: يُرفَض كل طلب منه لمدة "seconds" أو بشكل دائم، ويُدفَع الحظر إلى جدران حماية الحافة. يسري فقط على عنوان ليست له قاعدة بعد. لا يشمل أبدًا النطاقات الخاصة أو المحجوزة أو عناوين الخادم نفسه أو العناوين المسموح بها أو الزواحف الموثَّقة، ويخضع لحدّ عمليات الحظر في الساعة لكل مفتاح. جرّبه مع dry_run أولًا. ومع المفتاح الذي تتطلب عمليات الكتابة به موافقة، ينتظر موافقة شخص. يتطلب rules:create.',
    'How long the ban lasts; leave it out for good.' => 'مدة استمرار الحظر؛ اتركه فارغًا للحظر الدائم.',
    'Why: shown to the person who approves it.' => 'السبب: يُعرَض للشخص الذي يوافق على الطلب.',
    'Only say what would happen.' => 'يعرض فقط ما سيحدث دون تنفيذه.',
    'Lift the ban of an IP address' => 'رفع الحظر عن عنوان IP',
    'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.' => 'رفع الحظر عن عنوان IP، سواء كان يدويًا أو من جدار الحماية، وتصفير عدّادات المرشّحات له ما لم تكن قيمة reset_counters تساوي false. جرّبه مع dry_run أولًا. ومع المفتاح الذي تتطلب عمليات الكتابة به موافقة، ينتظر موافقة شخص. يتطلب rules:delete.',
    'Start the filters\' counts for it over (the default), so it is not challenged again at once.' => 'تصفير عدّادات المرشّحات لهذا العنوان (الخيار الافتراضي)، حتى لا يواجه التحقق مجددًا على الفور.',
    'Sync the edge firewalls' => 'مزامنة جدران حماية الحافة',
    'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.' => 'جدولة مزامنة عمليات الحظر الدائم إلى جدران حماية الحافة الآن، كما يفعل زر المزامنة في اللوحة، ما لم تكن هناك مزامنة مجدولة بالفعل. جرّبه مع dry_run أولًا. ومع المفتاح الذي تتطلب عمليات الكتابة به موافقة، ينتظر موافقة شخص. يتطلب edge:sync.',
    'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.' => 'مكان تخزين كل نوع من البيانات (العدّادات، والقواعد، والسجلات، والإعدادات): مخزنه أو اتصاله، ومشغّله وجدوله، أو الصنف الذي ربطه التطبيق مكانه، وما إذا كانت جميع الخوادم ترى البيانات نفسها.',
    'The firewall is switched on (shieldon.enabled).' => 'جدار الحماية مفعَّل (shieldon.enabled).',
    'The inspection stages switched on, in the order they run: a stage by its class name, a component built in the panel as component:<id>.' => 'مراحل الفحص المفعَّلة بترتيب تنفيذها: المرحلة باسم صنفها، والمكوّن المُنشأ في اللوحة بصيغة component:<id>.',
    'How long a challenged visitor stays banned; null when the challenge lasts only as long as the window that tripped.' => 'مدة بقاء الزائر الخاضع للتحقق محظورًا؛ تكون null عندما يستمر التحقق بقدر مدة النافذة التي أُثيرت فقط.',
    'Repeated attempts while banned turn a temporary ban into a permanent one.' => 'تُحوّل المحاولات المتكررة أثناء الحظر الحظرَ المؤقت إلى حظر دائم.',
    'Blocked and challenged requests are logged (shieldon.logs.enabled).' => 'تُسجَّل الطلبات المحظورة والخاضعة للتحقق (shieldon.logs.enabled).',
    'The providers switched on (edge.drivers).' => 'المزوّدون المفعَّلون (edge.drivers).',
    'A sync only logs what it would change.' => 'تسجّل المزامنة فقط ما ستغيّره دون تطبيق.',
    'The most bans pushed, the most recent first.' => 'أقصى عدد من عمليات الحظر المدفوعة، الأحدث أولًا.',
    'Why a provider cannot be used, by its name.' => 'سبب تعذّر استخدام مزوّد ما، مفهرسًا باسمه.',
    'The last sync of each provider; null when they cannot be read.' => 'آخر مزامنة لكل مزوّد؛ تكون null عند تعذّر قراءتها.',
    'The trusted proxy preset (shieldon.trusted_proxies.preset).' => 'إعداد الوكيل الموثوق المسبق (shieldon.trusted_proxies.preset).',
    'Entries held, bans pending and kept off, and held entries the next sync takes off.' => 'الإدخالات المحتفَظ بها، وعمليات الحظر المعلّقة والمستبعَدة، والإدخالات المحتفَظ بها التي ستزيلها المزامنة التالية.',
    'Bans past max_entries, which are not pushed.' => 'عمليات الحظر التي تتجاوز max_entries، ولا تُدفَع إلى الحافة.',
    'A sync is queued and has not started.' => 'هناك مزامنة مجدولة ولم تبدأ بعد.',
    'Bans left out, by why.' => 'عمليات الحظر المستبعَدة، مصنَّفة حسب السبب.',
    'Entries the provider holds after the sync; null when its list could not be read.' => 'الإدخالات التي يحتفظ بها المزوّد بعد المزامنة؛ تكون null عند تعذّر قراءة قائمته.',
    'Why the sync failed; null when it succeeded.' => 'سبب فشل المزامنة؛ تكون null عند نجاحها.',
    'The provider\'s last sync; null before the first.' => 'آخر مزامنة للمزوّد؛ تكون null قبل أول مزامنة.',
    'With keep_ban false: the addresses whose bans were lifted.' => 'عندما تكون keep_ban تساوي false: العناوين التي رُفع عنها الحظر.',
    'With keep_ban false: the addresses that had no ban.' => 'عندما تكون keep_ban تساوي false: العناوين التي لم تكن محظورة.',
    'With keep_ban true: the addresses added to never_block.' => 'عندما تكون keep_ban تساوي true: العناوين المُضافة إلى never_block.',
    'With keep_ban true: never_block as it is now.' => 'عندما تكون keep_ban تساوي true: قائمة never_block كما هي الآن.',
    'Active rules by type.' => 'القواعد السارية حسب النوع.',
    'Logged requests of the last 24 hours by action.' => 'الطلبات المسجَّلة خلال آخر 24 ساعة حسب الإجراء.',
    'Logged requests of the last "days" days by action.' => 'الطلبات المسجَّلة خلال آخر "days" يومًا حسب الإجراء.',
    'Until it expires; null when it never does.' => 'تاريخ انتهاء الصلاحية؛ تكون null إذا لم تكن تنتهي أبدًا.',
    'Requests the address kept sending while banned.' => 'الطلبات التي واصل العنوان إرسالها أثناء الحظر.',
    'Where the rule stands at the edge firewalls; null for a rule never pushed. Only in the list.' => 'حالة القاعدة لدى جدران حماية الحافة؛ تكون null للقاعدة التي لم تُدفَع أبدًا. وتظهر في القائمة فقط.',
    'Held by every provider, by some, kept off all of them, or not pushed yet.' => 'محتفَظ بها لدى كل مزوّد، أو لدى بعضهم، أو مستبعَدة منهم جميعًا، أو لم تُدفَع بعد.',
    'Why it is kept off a provider.' => 'سبب استبعادها من أحد المزوّدين.',
    'Where it stands with each provider, by its name.' => 'حالتها لدى كل مزوّد، مفهرسةً باسمه.',
    'The entry as the provider holds it.' => 'الإدخال كما يحتفظ به المزوّد.',
    'Held and kept by the next sync, held and taken off by it, added by it, or kept off.' => 'محتفَظ به وتُبقيه المزامنة التالية، أو محتفَظ به وتزيله، أو تضيفه، أو مستبعَد.',
    'Why it is kept off or taken off.' => 'سبب استبعاده أو إزالته.',
    'The ban it stands for; null when there is none.' => 'الحظر الذي يمثّله؛ تكون null عند عدم وجود حظر.',
    'The values it takes, when it takes only some.' => 'القيم التي يقبلها، عندما يقتصر على قيم محددة فقط.',
    'Values it is likely to take; others are accepted.' => 'القيم المرجَّح قبولها؛ وتُقبَل قيم أخرى أيضًا.',
    'The value in force.' => 'القيمة السارية.',
    'The value config/shieldon.php gives it, which forgetting the stored value brings back.' => 'القيمة التي يحددها config/shieldon.php، والتي تعود عند حذف القيمة المحفوظة.',
    'The provider\'s list was read.' => 'تمت قراءة قائمة المزوّد.',
    'It could not be read.' => 'تعذّرت قراءتها.',
    'With keep_ban false: the bans lifted.' => 'عندما تكون keep_ban تساوي false: عمليات الحظر التي رُفعت.',
    'With keep_ban true: the addresses kept off the edge.' => 'عندما تكون keep_ban تساوي true: العناوين المستبعَدة من الحافة.',
    'For a credential, whose value and default are always null: whether one is in force.' => 'لبيانات الاعتماد، التي تكون قيمتها وقيمتها الافتراضية null دائمًا: ما إذا كانت هناك قيمة سارية.',
    'For a credential: whether config/shieldon.php gives one.' => 'لبيانات الاعتماد: ما إذا كان config/shieldon.php يوفّر قيمة لها.',
];
