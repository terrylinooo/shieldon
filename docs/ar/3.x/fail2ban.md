# الحجب على الخادم باستخدام fail2ban

[جميع الوثائق](README.md)

لا يغيّر Shieldon جدار الحماية الخاص بالخادم نفسه (`iptables`، `nftables`). توضح هذه الصفحة كيف يمكن لخادم واحد يصل إليه الزوار مباشرةً أن يسقط العناوين المحظورة قبل وصولها إلى PHP: يكتب Shieldon كل حظر دائم في سجل، ويقرؤه [fail2ban](https://github.com/fail2ban/fail2ban).

## متى يُستخدم

يتطلب تعديل جدار حماية الخادم صلاحيات root، التي يجب ألا يمتلكها PHP أبداً؛ وخلف شبكة توصيل محتوى (CDN) أو موازن تحميل أو وكيل عكسي، لا يرى الخادم سوى عنوان الوكيل، لذا فإن أي حظر هناك سيحجب الوكيل، ومعه كل زائر. خلف طرف، استخدم [جدران الحماية الطرفية](edge-firewalls.md) بدلاً من ذلك.

يعمل fail2ban بصلاحيات root بمفرده ويقرأ ملف سجل. اكتب سطراً واحداً لكل حظر دائم في سجل خاص به. وتُستثنى عمليات الحظر المؤقتة عن قصد: لأن حل اختبار CAPTCHA يرفعها، وهو ما لا يمكن لاتصال مُسقَط فعله أبداً.

## كتابة عمليات الحظر في سجل

في `config/logging.php`:

```php
'channels' => [
    // ...
    'fail2ban' => [
        'driver' => 'single',
        'path' => storage_path('logs/fail2ban.log'),
        'level' => 'notice',
    ],
],
```

في دالة `boot()` لمزود خدمة:

```php
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Shieldon\Core\Edge\DesiredBlocklist;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

Event::listen(function (IpBanned $event): void {
    if (DesiredBlocklist::pushes($event->rule)) {
        Log::channel('fail2ban')->notice('Shieldon ban '.$event->rule->ip);
    }
});

Event::listen(function (BanEscalated $event): void {
    Log::channel('fail2ban')->notice('Shieldon ban '.$event->visitor->ip);
});
```

`DesiredBlocklist::pushes()` هو الاختبار الذي تستخدمه [المزامنة الطرفية](edge-firewalls.md): فهو يمرر عمليات الحظر اليدوية وعمليات الحظر التي طلبتها مرحلة بدون مدة انتهاء، ويستثني عمليات الحظر المؤقتة وعمليات حظر المراحل التي تنتهي صلاحيتها تلقائياً، مثل مدة اليوم الواحد لـ [مصيدة الجذب](honeypot.md) و[مجسات الفحص](scanner-probes.md). وإلا فستستمر تلك العمليات طوال `bantime` الخاص بـ fail2ban (أسبوع واحد أدناه) بدلاً من يوم واحد. ويصل الحظر المتصاعد عبر الحدث `BanEscalated`.

يكتب كل حظر سطراً مثل `[2026-12-12 08:30:00] production.NOTICE: Shieldon ban 203.0.113.7`.

## إعداد fail2ban

على الخادم، `/etc/fail2ban/filter.d/shieldon.conf`:

```ini
[Definition]
failregex = ^\s*\S+\.NOTICE: Shieldon ban <HOST>\s*$
datepattern = ^\[%%Y-%%m-%%d %%H:%%M:%%S\]
```

و`/etc/fail2ban/jail.d/shieldon.local`:

```ini
[shieldon]
enabled     = true
filter      = shieldon
logpath     = /var/www/app/storage/logs/fail2ban.log
backend     = auto
logtimezone = UTC
maxretry    = 1
bantime     = 1w
port        = http,https
banaction   = nftables-multiport
ignoreip    = 127.0.0.1/8 ::1
```

- يجب أن يطابق `logtimezone` قيمة `timezone` لتطبيقك (`UTC` ما لم تغيّرها)، وهي المنطقة الزمنية التي يكتب بها Laravel الأوقات.
- يقرأ `backend = auto` الملف؛ وعلى التوزيعات التي يكون فيها الإعداد الافتراضي `systemd`، لن يرى السجن (jail) ملف السجل بدونه.
- `maxretry = 1`: سطر واحد يعني حظراً واحداً. يخص `bantime` أداة fail2ban وحدها: فلا تُمرَّر مدة الانتهاء المضبوطة في Shieldon إليه، ورفع الحظر في Shieldon لا يرفعه في fail2ban. ارفعه هناك أيضاً: `sudo fail2ban-client set shieldon unbanip 203.0.113.7`.
- ضع عناوينك وعناوين المراقبة الخاصة بك في `ignoreip`.
- افحص المرشّح بالأمر `fail2ban-regex /var/www/app/storage/logs/fail2ban.log shieldon` والإعداد بالأمر `sudo fail2ban-client --test`.

## انظر أيضاً

- [جدران الحماية الطرفية](edge-firewalls.md): عمليات الحظر نفسها مدفوعةً إلى CDN أو جدار حماية سحابي WAF.
- [أوامر Artisan والواجهة](artisan.md): الأحداث التي يطلقها Shieldon.
