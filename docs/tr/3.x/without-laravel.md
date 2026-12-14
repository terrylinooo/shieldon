# Laravel olmadan

[Tüm belgeler](README.md)

`Shieldon\Core` yalnızca PHP ve PSR arayüzlerine ihtiyaç duyar; bu nedenle Shieldon, WordPress'te veya herhangi bir PHP uygulamasında da çalışır. Aşamaları, depoları ve `Firewall` örneğini kendiniz kurarsınız, ardından karara göre hareket edersiniz. Bu sayfada sade bir PHP ön denetleyicisi gösterilir, ardından bal küpü, tarama denemeleri, engelleme uyarıları, uç güvenlik duvarı eşitlemesi ve bir uç ağın arkasındaki gerçek istemci IP'si eklenir ve WordPress için notlarla sona erer.

- [Bir ön denetleyici](#bir-ön-denetleyici)
- [Bal küpü](#bal-küpü)
- [Tarama denemeleri](#tarama-denemeleri)
- [Uyarılar](#uyarılar)
- [Uç güvenlik duvarı](#uç-güvenlik-duvarı)
- [WordPress](#wordpress)

## Bir ön denetleyici

Depoları SQLite içinde tutan sade bir PHP ön denetleyicisi:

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

### Notlar

- PDO depoları MySQL, MariaDB, PostgreSQL ve SQLite ile çalışır; bağlantı hatalarda istisna fırlatmalıdır (PHP 8'den beri varsayılan davranış). Tablo ön eki `Database` sınıfının ikinci argümanıdır (varsayılan olarak `shieldon_`).
- Bir PSR-16 önbelleğiyle bunun yerine sayaçlar için `SimpleCacheCounterStore` kullanın. `VisitorFactory::fromServerRequest()` bir PSR-7 isteğinden ziyaretçiyi oluşturur ve `Psr18FormPoster` reCAPTCHA ile Turnstile'ın herhangi bir PSR-18 istemcisi üzerinden doğrulama yapmasını sağlar.
- Engellenen ziyaretçileri günlüğe kaydetmek veya uyarı göndermek için `Firewall` ve eylem sınıflarına bir PSR-14 olay dağıtıcısı geçirin (bkz. [Uyarılar](#uyarılar)). Platformunuzda hiç yoksa `Shieldon\Core\Dispatch\EventDispatcher` minimal bir uygulamadır. `Shieldon\Core\Storage` içindeki depolar kayıtlar için `PdoLogRepository` sınıfını da içerir.
- `PruneExpired` (süresi dolmuş kurallar ve eski kayıtlar) ve `PdoCounterStore::prune()` (süresi dolmuş sayaçlar) işlemlerini istekler sırasında çalıştırmak yerine tek bir sunucuda zamanlanmış görev olarak çalıştırın.
- Birden fazla sunucuda veritabanını ve sayaç deposunu paylaşın; bkz. [Birden fazla sunucuda çalıştırma](several-servers.md).
- Bir kararı `$verdict->isAllowed()` ile sınayın; nedeni için bkz. [Genişletme](extending.md).
- JavaScript çerezi filtresiyle sayfalarınızın `<head>` bölümüne `$cookieFilter->script($nonce)` yazdırın; bkz. [JavaScript çerezi](javascript-cookie.md).

## Bal küpü

`TrapGenerator` ile tuzak dosyasını bir kez oluşturup `TrapFile` ile kaydedin, `HoneypotRule` aşamasını denetim hattında IP kuralı ve kayıtlı kuralların altına yerleştirin ve aşamanın istediği engelleri saklaması için `Firewall` sınıfına bir `RequestedBans` verin (adlandırılmış argüman olarak: son parametredir). Yönlendiriciniz her tuzağın yolunu güvenlik duvarına göndermelidir (herhangi bir HTTP yöntemiyle) ve derleme süreciniz bu yolları betiklerinize yerleştirmelidir (`TrapFile::load()?->traps`, `path` özelliği URL olan `Trap` nesnelerinin listesi; dosya eksik veya kullanılamazsa `null`):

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

Kendi aşamalarınızdan herhangi biri de aynı şekilde engelleme isteyebilir: `Verdict::deny($reason, ban: BanRequest::for(3600))` (veya `BanRequest::forGood()`) döndürün ve ziyaretçileri geçiren bir aşamanın üstünde çalıştığında sıra kontrolünün uyarı vermesi için `bans: true` ile tanımlayın. `BanRequest::for(3600)->waitingFor(3, 600)` adresten 600 saniye içinde gelen üçüncü bu tür isteği bekler; `RequestedBans` bunları verdiğiniz sayaç deposunda sayar, sayaç deposu verilmezse ilk istekte engeller.

## Tarama denemeleri

`DefaultCatalogue::groups()`, varsayılan olarak kapalı olan gruplar (`php_files`) hariç sunulan yerleşik katalogdur; bunun yerine hariç tutulacak grup adlarını geçirebilir veya kendi gruplarınızı ekleyebilirsiniz. `ProbeRule` yalnızca kendisine ulaşan istekleri kontrol eder; bu nedenle güvenlik duvarını her istekte veya en azından yönlendiricinizin 404 yanıtı verdiği isteklerde çalıştırın. Kendi rotalarınızın kalıplara baskın çıkması için bir `AppRoutes` geçirin (tek metod: ziyaretçinin yoluna yanıt veren rota veya `null`); `StaticAppRoutes` kalıp olarak yazılmış bir yol listesi alır. Uygulamanın kendi yollarını orada tutun ve diğerleri için kataloğun `exceptions` parametresini kullanın (web sunucusunun sunduğu bir sayfa, canlı tutulan eski bir bağlantı); her iki durumda da istek geçer:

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


## Uyarılar

Core, engelleme uyarılarını herhangi bir PSR-18 HTTP istemcisi üzerinden bir Slack veya Discord webhook'una ve bir Telegram sohbetine gönderir; örneğin `composer require guzzlehttp/guzzle` (Guzzle PSR-17 fabrikalarını da içerir) veya `nyholm/psr7` ile `symfony/http-client`. Bunu güvenlik duvarının olaylarına bağlayın:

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

- Webhook URL'lerini ve bot token'ını web kökünün dışında, yapılandırmanızda tutun: bunlar gizli bilgilerdir. Göndericilerin fırlattığı istisnalarda veya kaydettiği günlüklerde, `var_dump()` ya da `print_r()` çıktılarında asla görünmezler ve `serialize()` göndericileri reddeder. Göndericiler bunları bu korumayı sağlayan `Shieldon\Core\Alerts\Secret` içinde tutar; kendi yazacağınız bir gönderici de gizli bilgisini bunun içinde tutabilir.
- Bir göndericinin yapıcısı, URL, token veya sohbet kimliği hatalı biçimlendirildiğinde (`http://` URL'si, kullanıcı adı veya parola içeren bir URL, yazım hatası olan bir token) `InvalidAlertSetting` (`key` özelliği `telegram_bot_token` gibi ayarın adını veren bir `InvalidArgumentException`) fırlatır. `AlertChannels::fromSettings()` bunu yakalar: kanal dışarıda bırakılır, hata PHP'nin hata günlüğüne (veya üçüncü argümanı olan `report` kapanışına) gider ve diğer kanallar ile istek devam eder. Boş veya eksik bir ayar kendi kanalını sessizce dışarıda bırakır; iki ayarından yalnızca biri verilmiş bir Telegram kanalı ise raporlanır. Diğer anahtarlar yoksayılır, böylece tüm yapılandırma dizinizi geçirebilirsiniz ve `telegram_api_base` Telegram'ı kendi Bot API sunucunuza veya bir proxy'ye yönlendirir. Kendi kanallarınız için `AlertChannels::build()`, kanal adına göre kanal başına bir kapanış alır ve hataları aynı şekilde yakalar. Bir kanalın adı boş, bir sayı veya `@` ile başlıyor olamaz; `build()` böyle bir kanalı da aynı şekilde dışarıda bırakır.
- `AlertComposer` (bilinmeyen bir saat dilimi), `AlertThrottle` (`window` veya `lookback` değerinin birden küçük olması, `lookback` değerinin 1000'den büyük olması, `window` çarpı `lookback + 1` değerinin 366 günden uzun olması, hatalı biçimlendirilmiş `scope`) ve `SendBanAlerts` (bilinmeyen bir tür) de kasıtlı olarak `InvalidAlertSetting` fırlatır; böylece bir yazım hatası asla sessizce değiştirilmez. Bunları her istekte oluşturursunuz, bu nedenle oradaki bozuk bir değer her isteği başarısız kılar: yukarıdaki gibi sabitler geçirin ve değerler kullanıcılarınızın ayarlarından geliyorsa önce doğrulayın ya da bir `try` bloğu içinde oluşturup varsayılanlara geri dönün.
- `kinds` varsayılan olarak yalnızca kalıcı engelleri (`BanEscalated`), 2.x sürümünde olduğu gibi alır. `AlertKind` durumlarını veya onların değerlerini — `config/shieldon.php` dosyasının kullandığı adları (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`, `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`) — kabul eder; bu sayede bir yapılandırma dosyası bunları dize olarak listeleyebilir.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` her engellemenin uyarısını istek beklerken gönderir; bu nedenle bir engelleme seli siteyi yavaşlatır ve kanalları boğar. Bunu yalnızca selin neden olamayacağı, tek başına `ManualBan` gibi türler için kullanın.
- Hız sınırlamasıyla bir engelleme kanal başına en fazla iki mesaj gönderir (önceki pencerelerin özeti, ardından kendi uyarısı); bu nedenle buna yol açan istek en kötü durumda yaklaşık 2 × kanal sayısı × istemci zaman aşımı kadar bekler. Zaman aşımını kısa tutun veya uyarıları yanıttan sonra gönderin (aşağıda). Hiçbir kanal yapılandırılmamışsa uyarılar hiçbir şey yapmaz ve hiçbir depoya dokunmaz.
- Hız sınırlayıcı `CounterStore` içinde sayar; bu nedenle onu paylaşan her PHP çalışanı sınırı paylaşır. Pencereler sabittir ve ilk engellemeyi değil saati (10:00, 10:10, ...) takip eder; bu yüzden bir sınırın iki yanındaki iki uyarı bir saniyeden kısa aralıkla gelebilir. Sayımlar pencere uzunluğuna göre tutulur; bu nedenle `window` değerini değiştirdiğinizde eski uzunluk altında hala bekleyen özetler düşürülür. Aynı depo üzerindeki iki dinleyici de sayımlarını paylaşır; bu yüzden yalnızca biri uyarı gönderir: her `AlertThrottle` örneğine `scope: 'security'` gibi kendi `scope` değerini verin. Bir pencerenin özeti sonraki bir pencerenin ilk uyarısıyla birlikte çıkar; ardından bir engelleme gelmese bile gönderilmesini sağlamak için zamanlanmış bir görevden pencere başına en az bir kez `$alerts->flush()` çağırın. Görevin `SendBanAlerts` nesnesini isteklerin yaptığı gibi aynı depo, aynı `window`, `scope` ve `kinds` ile — örneğin ortak bir önyükleme dosyasından — oluşturun: sayımlar kapsam ve pencereye göre anahtarlanır, bu yüzden farklı şekilde oluşturulan bir görev hiçbir şey bulamaz ve özetler sessizce düşürülür. Bir özet bunun için altı pencere (bir saat) bekler; daha uzun süre tutmak için `AlertThrottle` üzerinde `lookback` ayarlayın. `PdoCounterStore` ile bir pencerenin ilk uyarısını ve her özeti yalnızca bir çalışan gönderir; önce okuyup sonra yazan `SimpleCacheCounterStore` ile ara sıra iki çalışan birden birer tane gönderebilir ve bir sayım eksik çıkabilir. Depo başarısız olduğunda hiçbir uyarı gönderilmez (sayım olmadan göndermek kanalları boğabilir); hata günlüğe kaydedilir.
- Hiçbir şey yeniden denenmez. Hız sınırlayıcı bir uyarıyı gönderilmeden önce sayar; bu nedenle bir pencerenin ilk uyarısı başarısız olduğunda özeti yine de "N more" der ve başarısız olan bir özet tekrar gönderilmez. Hata günlüğe kaydedilir ve güvenlik duvarının kayıtları her engellemeyi listeler.
- Başarısız olan bir kanal diğerlerini durdurmaz ve isteğe hiçbir istisna fırlatılmaz: hatalar PHP'nin hata günlüğüne veya geçirdiğiniz `report` kapanışına (`fn (Throwable $e, string $channel) => ...`; hız sınırlayıcının deposu ve yazıcı `@throttle` ile `@writer` olarak raporlar, bir kanalın adının `@` ile başlayamamasının nedeni budur) gider. Bir hata, kanalın adını ve servisin yanıtını bildirir ("Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found"). Hata günlüğü yalnızca Core'un kendi mesajlarını alıntılar; bunun dışındaki her şey için — örneğin kendi göndericinizden gelen ve bir URL alıntılayabilecek bir HTTP istemcisi istisnası için — yalnızca sınıf adını yazar. Bir PSR-3 günlükçüsüyle, `$e->getMessage()` yerine aynı güvenli metni — `Shieldon\Core\Alerts\AlertLog::describe($e)` — günlüğe yazan bir kapanış geçirin: `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- Kanalları kontrol etmek için bir test mesajı gönderin: `$channels->send((new AlertComposer)->test(new DateTimeImmutable))` her kanalın hatasını veya teslim edildiğinde `null` döndürür.
- `AlertComposer` sınıfının `url` argümanı sitenizin adresini "Site" satırına ekler ("Shop (https://shop.example)"), ancak konu satırına eklemez.
- Uyarıları kendi ifadelerinizle yazmak için `AlertComposer` sınıfına `AlertComposer::MESSAGES` biçiminde anahtarlanmış (`subject.ban_escalated`, `intro.temporary_ban`, `reason`, ...) `messages` dizisini veya bunları döndüren ve yalnızca bir uyarı yazılırken çağrılan bir kapanışı geçirin; ya da `Shieldon\Core\Contracts\AlertWriter` uygulayın.
- Mesajlar her yerde düz metindir: Slack bunları düz metin blokları olarak, Discord Markdown'ı kaçışlanmış olarak, Telegram ise biçimlendirme olmadan alır; bu nedenle sitenizin adındaki bir `*` veya `_` olduğu gibi görünür.
- Başka bir servis için `Shieldon\Core\Contracts\AlertSender` uygulayın ve `AlertChannels` içine ekleyin. Başka bir HTTP istemcisi üzerinden göndermek için `Shieldon\Core\Contracts\WebhookPoster` uygulayın.
- `TelegramBotSender` dördüncü argümanı olan `apiBase` olarak kendi Bot API sunucunuzu veya bir proxy'yi alır. Proxy kimlik bilgilerini göndericinin reddettiği URL'nin içine değil, HTTP istemcisine koyun.
- Metin ne derse desin Discord kimseye bildirim (ping) göndermez. Telegram'da böyle bir anahtar yoktur: sitenizin adındaki veya kendi mesajlarınızdaki bir `@username`, sohbetteki o üyeye bildirim gönderir.

### Yanıttan sonra uyarı gönderme

Ziyaretçinin kanallar için hiç beklememesini sağlamak amacıyla engelleme olaylarını `DeferredAlerts` ile tutun ve yanıt gönderildikten sonra uyarılarını yollayın. PHP-FPM altında `fastcgi_finish_request()` önce yanıtı sonlandırır; çalışan, uyarılar gönderilene kadar meşgul kalır, bu yüzden istemci zaman aşımı yine de önemlidir:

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

Kapanış fonksiyonu `exit` çağrısından sonra da çalışır; bu nedenle güvenlik duvarının engelleme sayfası önce gönderilir.

## Uç güvenlik duvarı

Kalıcı engeller bir Cloudflare IP listesine, AWS WAF IP set'lerine, Google Cloud Armor adres gruplarına veya Azure WAF özel kurallarına (Front Door veya Application Gateway) gönderilebilir; böylece bu istemciler sunucunuza ulaşmadan uçta düşürülür. `EdgeSync` uzlaştırma yapar: her çalıştırmada listeyi okur, etkin kalıcı engellerle karşılaştırır ve farkı uygular; böylece kaldırılan ve süresi dolan engeller listeden çıkar ve başarısız bir çalıştırma ya da elle yapılan bir değişiklik bir sonraki çalıştırmada düzeltilir. Shieldon'a tek bir WAF kuralı tarafından engellenen kendisine ait bir liste verin; [Uç güvenlik duvarları](edge-firewalls.md) her sağlayıcının kurulumunu, ayar anahtarlarını (aşağıdaki `cloudflare_*` anahtarlarının yanında `aws_*`, `google_*`, `azure_*`), verilecek en az yetkileri ve sınırları, [EDGE.md](../../3.x/design/EDGE.md) ise tasarımı açıklar. Hiçbir bulut SDK'sına gerek yoktur. Ön denetleyicinizle aynı `$config` ve `$rules` değerleriyle cron üzerinden, örneğin her beş dakikada bir çalıştırın:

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

- Yalnızca kalıcı engeller gönderilir: elle koyulan engeller, yükseltilen engeller ve bir aşamanın bitiş süresi olmadan istediği engeller (`DesiredBlocklist::pushes()`); CAPTCHA ile kaldırılabilen geçici engeller ile bal küpünün bir günlük engeli gibi bitiş süresi olan aşama engelleri güvenlik duvarında kalır. Özel, loopback, belgeleme ve diğer özel amaçlı adresler ile `neverBlock` veya `allowed` içindeki hiçbir adres asla gönderilmez; güvenilir tarayıcıları da listeden uzak tutmak için `isTrustedBot: $trustedBotRule->isVerified(...)` geçirin.
- `run()` asla istisna fırlatmaz: her sağlayıcının sonucu nelerin değiştiğini ve başarısızlık durumunda kimlik bilgileri gizlenmiş olarak nedenini söyler. Burada hiçbir şey istek yolu üzerinde çalışmaz; bu nedenle uçtaki bir kesinti sitenizi asla yavaşlatmaz.
- Liste başına aynı anda yalnızca bir eşitleme çalıştırın.

### Bir uç ağın arkasındaki gerçek istemci IP'si

Bir uç ağın arkasında, ziyaretçiyi yukarıdaki güvenilir proxy'ler yerine `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (veya `Aws`, `Google`, `Azure`) ile oluşturun. Uç ağın başlığını yalnızca bağlantı uç ağın yayımlanmış aralıklarından veya listelediğiniz proxy'lerden geldiğinde okur; her ön ayarın başlığı ve aralıkları için bkz. [Uç güvenlik duvarları](edge-firewalls.md). Aralıklar Shieldon ile birlikte gelir. Daha güncellerini kullanmak için `ranges` olarak yenilenmiş dosyalardan okunan `EdgeRanges::load($edge, $directory)` geçirin; `EdgeRanges::write()` (atomik olarak) bir dosya yazar ve Laravel'in el altında olduğu yerlerde `php artisan shieldon:edge-ranges --path=<dir>` de aynı işi yapar. Dosyalar sunucu başınadır: her sunucuda yenileyin veya dizini paylaşılan depolamada tutun ([Birden fazla sunucuda çalıştırma](several-servers.md)).

## WordPress

Diğer eklentilerden ve temalardan önce çalışması için aynı kodu bir must-use eklentisinden (`wp-content/mu-plugins/shieldon.php`) çalıştırın. `PDO` bağlantısını `DB_HOST`, `DB_NAME`, `DB_USER` ve `DB_PASSWORD` değerlerinden kurun, tablo ön eki olarak `$wpdb->prefix.'shieldon_'` geçirin, tabloları eklenti etkinleştirildiğinde oluşturun ve kendi oturum açmalarınız asla doğrulamaya yönlendirilmemeliyse `wp-admin` ile `wp-cron.php` yollarını dışarıda bırakın. Sayfaları sitenin stilinde göstermek için `exit` yerine bir durum koduyla `wp_die()` kullanın. Uyarılar için `AlertComposer` sınıfına sitenin adını, saat dilimini ve çevirilerini geçirin. WordPress site adını HTML kaçışlı ("Terry&#039;s Blog") saklar ve uyarılar düz metindir; bu nedenle kodunu çözün. Güvenlik duvarı `init` kancasından önce çalışır; WordPress 6.7 ve sonrasında bu aşamada çevirileri yüklemek uyarı verir ve çeviriler henüz hazır olmayabilir; bu yüzden çevirileri bir uyarı yazılırken çağrılan bir kapanış olarak geçirin ve `init` çalışana kadar İngilizceyi koruyun:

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

Güvenlik duvarının isteği denetlerken yaptığı engellemeler `init` öncesinde gerçekleşir, bu nedenle uyarıları İngilizce olur; yönetim ekranlarınızdan yaptığınız elle engellemeler ve WP-Cron üzerinden gönderilen özetler çevrilir.

### WP-Cron üzerinden uyarı özetleri

`$alerts` nesnesi sayfa görünümlerindekiyle aynı kodla (aynı depo, `window`, `scope` ve `kinds`) oluşturularak hız sınırlama penceresinden uzun olmayan özel bir aralıkta bir WP-Cron olayından `$alerts->flush()` çağırın. WP-Cron sayfa görünümlerinde çalışır; bu nedenle sessiz bir sitede bir özet geç gelebilir; hız sınırlayıcının `lookback` süresinden (varsayılan olarak bir saat) daha uzun bekleyen bir özet düşürülür, bu yüzden siteniz ziyaret almadan o kadar uzun süre kalabiliyorsa bu süreyi artırın veya `wp-cron.php` dosyasını sistemin cron'undan çalıştırın.

## Ayrıca bkz.

- [Nasıl çalışır](how-it-works.md): aşamalar ve kararlar.
- [Genişletme](extending.md): kendi aşamalarınız.
- [Birden fazla sunucuda çalıştırma](several-servers.md).
