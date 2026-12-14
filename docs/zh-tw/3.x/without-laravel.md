# 不使用 Laravel

[所有文件](README.md)

`Shieldon\Core` 只依賴 PHP 與 PSR 介面，因此 Shieldon 也能在 WordPress 或任何 PHP 應用程式中運作。您只需要自行建立檢查階段、存放區與 `Firewall`，然後根據判決結果採取動作即可。本頁先示範一個純 PHP 的前端控制器（front controller），接著陸續加入誘捕陷阱、掃描探測、封鎖警示通知、邊緣防火牆同步以及在邊緣網路後方取得真實用戶端 IP，最後提供在 WordPress 中使用的注意事項。

- [前端控制器](#前端控制器)
- [誘捕陷阱](#誘捕陷阱)
- [掃描探測](#掃描探測)
- [警示通知](#警示通知)
- [邊緣防火牆](#邊緣防火牆)
- [WordPress](#wordpress)

## 前端控制器

使用 SQLite 作為存放區的純 PHP 前端控制器：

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

### 注意事項

- PDO 存放區支援 MySQL、MariaDB、PostgreSQL 與 SQLite；PDO 連線必須在發生錯誤時拋出例外（自 PHP 8 起為預設行為）。`Database` 的第二個參數為資料表前綴（預設為 `shieldon_`）。
- 若使用 PSR-16 快取，計數器可改用 `SimpleCacheCounterStore`。`VisitorFactory::fromServerRequest()` 可從 PSR-7 請求建立訪客物件，而 `Psr18FormPoster` 可讓 reCAPTCHA 與 Turnstile 透過任何 PSR-18 用戶端進行驗證。
- 將 PSR-14 事件派發器傳入 `Firewall` 與各項操作（Actions），即可記錄被攔截的訪客或發送警示通知（請參閱[警示通知](#警示通知)）。若您的平台沒有現成的派發器，可使用內建的極簡實作 `Shieldon\Core\Dispatch\EventDispatcher`。`Shieldon\Core\Storage` 中也包含用於儲存紀錄的 `PdoLogRepository`。
- 請定時排程執行 `PruneExpired`（清除過期規則與舊紀錄）與 `PdoCounterStore::prune()`（清除過期計數器），在其中一台伺服器執行即可，不要在處理一般請求時順便執行。
- 在多台伺服器環境中，請共用同一個資料庫與計數器存放區；請參閱[在多台伺服器上執行](several-servers.md)。
- 判斷判決是否放行請呼叫 `$verdict->isAllowed()`；原因請參閱[擴充功能](extending.md)。
- 若啟用 JavaScript Cookie 過濾器，請在頁面的 `<head>` 中輸出 `$cookieFilter->script($nonce)`；請參閱 [JavaScript Cookie](javascript-cookie.md)。

## 誘捕陷阱

使用 `TrapGenerator` 產生一次陷阱檔案並透過 `TrapFile` 儲存，將 `HoneypotRule` 放在管線中 IP 規則與已儲存規則之後，並將 `RequestedBans` 傳給 `Firewall` 以儲存該階段請求的封鎖（此為具名參數，位於最後一個參數位置）。您的路由器必須將每個陷阱路徑導向防火牆（不限 HTTP 方法），且前端建置流程需將這些路徑嵌入您的指令碼中（透過 `TrapFile::load()?->traps` 取得一組 `Trap` 物件，其 `path` 屬性即為網址；若檔案遺失或無法使用則回傳 `null`）：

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

您自己的任何階段也能以同樣方式請求封鎖：回傳 `Verdict::deny($reason, ban: BanRequest::for(3600))`（或 `BanRequest::forGood()`），並在描述中設定 `bans: true`，如此一來順序檢查會在該階段位於會放行訪客的階段上方時發出警告。`BanRequest::for(3600)->waitingFor(3, 600)` 會在 600 秒內等待來自該位址的第三次這類請求；`RequestedBans` 會將次數計算在您傳入的計數器存放區中，若未傳入計數器存放區則會在第一次觸發時即封鎖。

## 掃描探測

`DefaultCatalogue::groups()` 回傳內建的探測規則目錄（排除預設關閉的群組，例如 `php_files`）；您也可以傳入要排除的群組名稱，或自行加入自訂群組。`ProbeRule` 只會檢查實際進入該階段的請求，因此請在每個請求上執行防火牆，或至少對路由器回應 404 的請求執行防火牆。傳入 `AppRoutes` 實作（只有一個方法：依訪客路徑回傳對應路由，無則回傳 null）可讓應用程式的既有路由優先於探測模式；`StaticAppRoutes` 則直接接收一組以樣式撰寫的路徑清單。請將應用程式自己的路徑放進路由設定中，其他路徑（例如由網頁伺服器直接提供的靜態頁面、刻意保留的舊連結）則放入目錄的 `exceptions`：無論屬於哪一種都會放行：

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


## 警示通知

Core 可透過任何 PSR-18 HTTP 用戶端將封鎖警示發送到 Slack 或 Discord Webhook 以及 Telegram 聊天室，例如安裝 `composer require guzzlehttp/guzzle`（Guzzle 也同時提供 PSR-17 工廠類別）或搭配 `nyholm/psr7` 使用 `symfony/http-client`。接著將其掛載至防火牆的事件派發器即可：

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

- 請將 Webhook 網址與 Bot Token 妥善保存在網站根目錄之外的組態檔中：它們屬於機密資訊。發送器絕不會將其輸出在拋出的例外或紀錄中，也不會出現在 `var_dump()` 或 `print_r()` 結果裡，且發送器物件禁止進行 `serialize()`。發送器內部使用 `Shieldon\Core\Alerts\Secret` 包裝這些機密資料；您自訂的發送器也可採用相同做法。
- 當網址、Token 或 Chat ID 格式錯誤時（例如使用 `http://` 網址、含有帳號密碼的網址、Token 拼錯），發送器的建構函式會拋出 `InvalidAlertSetting`（一種 `InvalidArgumentException`，其 `key` 屬性會標示出錯的設定鍵，例如 `telegram_bot_token`）。`AlertChannels::fromSettings()` 會攔截這個例外：只略過該異常管道，將錯誤寫入 PHP 錯誤紀錄（或交給第三個參數的 `report` 閉包），其餘管道與當前請求仍正常執行。空值或缺少設定的管道會安靜略過；若 Telegram 只設定了兩個必要欄位之一則會回報錯誤。其他不相關的設定鍵會被忽略，因此您可以直接傳入整份組態陣列，並可透過 `telegram_api_base` 將 Telegram 指向您自己的 Bot API 伺服器或代理。若要加入自訂管道，可使用 `AlertChannels::build()` 依管道名稱傳入建立閉包，錯誤處理方式亦相同。管道名稱不可為空、不可為純數字，也不可由 `@` 開頭；不符合規範的管道名稱同樣會被 `build()` 略過並回報。
- `AlertComposer`（未知的時區）、`AlertThrottle`（`window` 或 `lookback` 小於 1、`lookback` 超過 1000、`window` 乘以 `lookback + 1` 超過 366 天、格式錯誤的 `scope`）以及 `SendBanAlerts`（未知的警示類型）都會刻意拋出 `InvalidAlertSetting`，確保打字錯誤絕不會被安靜地替換掉。因為您會在每個請求建構這些物件，該處的無效設定值會導致每個請求失敗：請像上方範例一樣直接傳入常數；若設定值來自使用者的組態介面，請先進行驗證，或在 `try` 區塊中建構並於失敗時退回預設值。
- `kinds` 預設僅針對永久封鎖發送通知（`BanEscalated`），與 2.x 版一致。此參數可接受 `AlertKind` 列舉案例或其字串值，也就是 `config/shieldon.php` 所使用的名稱（`'ban_escalated'`、`'temporary_ban'`、`'manual_ban'`、`'honeypot_ban'`、`'probe_ban'`、`'stage_ban'`），方便設定檔以字串列出。
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` 會在請求當下直接送出每次封鎖的警示，若遇上大量封鎖潮將會拖慢網站並洗版通知管道。請僅將它用於不可能由大量流量觸發的類型，例如單獨的 `ManualBan`。
- 在啟用節流的情況下，每次封鎖對每個管道最多只會送出兩則訊息（先前時段的摘要，加上本次自己的警示），因此觸發封鎖的請求最多只會等待約 2 × 管道數 × 用戶端逾時時間。請將逾時時間設短一點，或是改在回應送出後才發送警示（見下文）。若未設定任何管道，警示功能不會執行任何動作，也不會存取存放區。
- 節流機制會將次數記錄在 `CounterStore` 中，因此共用該存放區的所有 PHP Worker 皆共用此限制。時間視窗固定對齊時鐘刻度（例如 10:00、10:10 等），而非從第一次封鎖開始起算，因此跨過整點邊界的兩次警示仍有可能在不到一秒內接連送出。計數是依視窗長度分開保存的，因此更改 `window` 長度後，舊長度下尚未送出的摘要將會被捨棄。共用同一個存放區的兩個監聽器也會共用計數，導致只有其中一個能發送警示：請為每個 `AlertThrottle` 指定各自獨立的 `scope`，例如 `scope: 'security'`。某個時段的摘要會在下一個有時段觸發的警示時一併送出；若想在沒有後續封鎖時也能送出摘要，請在排程作業中至少每個視窗週期呼叫一次 `$alerts->flush()`。排程作業建構 `SendBanAlerts` 時，必須使用與請求處理完全相同的存放區、`window`、`scope` 與 `kinds`（例如從同一支共用的啟動檔案載入）：計數是以 scope 與 window 作為鍵值儲存的，若排程作業的參數不一致，將找不到任何紀錄而使摘要無聲無息地被捨棄。摘要預設會保留等待六個視窗週期（一小時）；可設定 `AlertThrottle` 的 `lookback` 來延長保留時間。使用 `PdoCounterStore` 時，只有一個 Worker 會送出該視窗的第一則警示與各個摘要；若使用先讀後寫的 `SimpleCacheCounterStore`，偶爾可能會有兩個 Worker 同時各送出一則，或計數稍微偏低。當存放區發生故障時，系統不會發送任何警示（以免在無法計數的情況下造成洗版），並會將失敗寫入紀錄。
- 系統不會重試失敗的發送。節流機制會在發送前就先將警示計入次數，因此當某個視窗的第一則警示發送失敗時，後續摘要仍會顯示「另有 N 次」；同樣地，發送失敗的摘要也不會重新寄送。失敗原因會寫入紀錄，且防火牆本身的紀錄仍保有每一次封鎖明細。
- 單一管道失敗不會影響其他管道，也絕不會對請求拋出未捕獲例外：失敗資訊會寫入 PHP 錯誤紀錄，或傳入您提供的 `report` 閉包（`fn (Throwable $e, string $channel) => ...`；節流存放區與寫入器的回報管道名稱分別為 `@throttle` 與 `@writer`，這也是自訂管道名稱不可由 `@` 開頭的原因）。失敗訊息會標明管道名稱與服務端的回應（例如「Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found」）。錯誤紀錄只會引用 Core 自身的錯誤訊息；對於其他來源（例如您自訂發送器中的 HTTP 用戶端例外，其中可能包含網址），則只會記錄例外類別名稱。若搭配 PSR-3 Logger 使用，請在閉包中使用 `Shieldon\Core\Alerts\AlertLog::describe($e)` 取得安全過濾後的文字，而非直接使用 `$e->getMessage()`：
  `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`。
- 若要檢查各管道是否正常，可發送測試訊息：
  `$channels->send((new AlertComposer)->test(new DateTimeImmutable))`
  此方法會回傳每個管道的失敗原因，若傳送成功則為 null。
- `AlertComposer` 的 `url` 參數會將您的網站網址附加在「Site」那一行（例如 `Shop (https://shop.example)`），但不會出現在主旨中。
- 若想自訂警示文字內容，可將對應 `AlertComposer::MESSAGES` 鍵名（例如 `subject.ban_escalated`、`intro.temporary_ban`、`reason` 等）的 `messages` 陣列傳入 `AlertComposer`，或傳入一個僅在實際撰寫警示時才會被呼叫的閉包；亦可自行實作 `Shieldon\Core\Contracts\AlertWriter`。
- 所有管道一律以純文字發送訊息：Slack 會以純文字區塊接收、Discord 會跳脫其 Markdown 語法、Telegram 則不套用任何格式，因此網站名稱中的 `*` 或 `_` 等符號都會如實顯示。
- 若要串接其他服務，請實作 `Shieldon\Core\Contracts\AlertSender` 並加入 `AlertChannels`。若要透過其他 HTTP 用戶端發送，請實作 `Shieldon\Core\Contracts\WebhookPoster`。
- `TelegramBotSender` 的第四個參數 `apiBase` 可指定您自己的 Bot API 伺服器或代理伺服器。若代理需要驗證，請將代理憑證設定在 HTTP 用戶端內，不可放在網址中，否則發送器會拒絕該網址。
- Discord 不會標註任何人，無論訊息文字包含什麼內容。Telegram 則沒有這種開關：若您的網站名稱或自訂訊息中出現 `@username`，仍會通知該聊天室中的該名成員。

### 在回應送出後發送警示

若完全不希望讓訪客等待通知管道的連線時間，可使用 `DeferredAlerts` 暫存封鎖事件，待回應送出後再發送警示。在 PHP-FPM 環境下，`fastcgi_finish_request()` 會先結束並送出回應；Worker 仍會保持忙碌直到警示發送完成，因此用戶端的逾時設定依然重要：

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

此 shutdown 函式在呼叫 `exit` 後同樣會執行，因此防火牆的封鎖頁面會先送出給訪客。

## 邊緣防火牆

永久封鎖可推送至 Cloudflare IP 清單、AWS WAF IP sets、Google Cloud Armor 位址群組，或 Azure WAF 自訂規則（Front Door 或 Application Gateway），讓這些用戶端在邊緣節點就被攔截，連您的伺服器都碰不到。`EdgeSync` 採用差異調和（reconcile）機制：每次執行都會讀取遠端清單、與目前生效中的永久封鎖比對並套用差異，因此解除封鎖或已過期的封鎖會從清單移除，先前失敗的同步或手動誤改也會在下一次同步時自動校正回來。請為 Shieldon 專屬建立一個獨立清單，並搭配單一條 WAF 規則封鎖該清單；關於各供應商的設定步驟、設定鍵（`cloudflare_*` 之外對應的 `aws_*`、`google_*`、`azure_*` 鍵名）、最小權限原則與各項限制，請參閱[邊緣防火牆](edge-firewalls.md)，設計架構則參閱 [EDGE.md](../../3.x/design/EDGE.md)。此功能不依賴任何雲端廠商的 SDK。請從 cron 定期執行（例如每五分鐘一次），並載入與前端控制器相同的 `$config` 與 `$rules`：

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

- 只有永久封鎖會被推送至邊緣：包含手動封鎖、升級而成的永久封鎖，以及階段請求但未設定到期時間的封鎖（`DesiredBlocklist::pushes()`）；暫時封鎖會留在網站防火牆中讓訪客透過驗證碼解除，階段請求且帶有到期時間的封鎖（例如誘捕陷阱的一天封鎖）亦同。私有、迴路、文件範例與其他特殊用途位址絕不會被推送，`neverBlock` 或 `allowed` 中的位址也是如此；傳入 `isTrustedBot: $trustedBotRule->isVerified(...)` 也能確保已驗證的可信賴爬蟲不會被納入清單。
- `run()` 絕不會拋出例外：每個供應商的回傳結果會說明變更了什麼，若失敗則說明原因，且憑證資訊會自動遮蔽。此流程完全不在請求路徑上執行，因此邊緣服務發生中斷時絕不會拖慢您的網站。
- 同一份清單同時間請只執行一次同步。

### 在邊緣網路後方取得真實用戶端 IP

當網站位於邊緣網路後方時，請改用 `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])`（或 `Aws`、`Google`、`Azure`）來建立訪客物件，取代前文的信任代理清單。它只會在連線確實來自該邊緣網路已發布的 IP 範圍或您額外列出的代理時，才會讀取邊緣標頭；各預設組的標頭與 IP 範圍請參閱[邊緣防火牆](edge-firewalls.md)。這些 IP 範圍已隨 Shieldon 附帶，若要使用更新的範圍，可傳入 `EdgeRanges::load($edge, $directory)` 作為其 `ranges` 參數，從更新過的檔案讀取；`EdgeRanges::write()` 會（以原子寫入方式）產生這類檔案，在有 Laravel 的環境下也可以透過 `php artisan shieldon:edge-ranges --path=<dir>` 產生。這些檔案是依每台伺服器各自讀取的：請在每台伺服器上分別更新，或是將該目錄放在共用儲存空間（[在多台伺服器上執行](several-servers.md)）。

## WordPress

請透過強制啟用外掛（must-use plugin，即 `wp-content/mu-plugins/shieldon.php`）執行相同程式碼，確保它在其他外掛與佈景主題載入之前就先執行。利用 `DB_HOST`、`DB_NAME`、`DB_USER` 與 `DB_PASSWORD` 建立 `PDO` 連線，傳入 `$wpdb->prefix.'shieldon_'` 作為資料表前綴，在外掛啟用時建立資料表，並且若不希望後台登入受到驗證碼挑戰，請排除 `wp-admin` 與 `wp-cron.php`。請使用帶有狀態碼的 `wp_die()` 取代 `exit`，以網站原本的樣式顯示封鎖頁面。發送警示通知時，請將網站名稱、時區與翻譯內容傳給 `AlertComposer`。WordPress 儲存的網站名稱是經過 HTML 跳脫的（例如「Terry&#039;s Blog」），而警示訊息為純文字，因此請先進行解碼。此外，防火牆會在 `init` 勾點之前執行，而在 WordPress 6.7 及更新版本中於該時機載入翻譯會發出警告甚至尚未就緒，因此請改以閉包形式傳入翻譯，待實際撰寫警示時才呼叫，並在 `init` 執行前先維持英文：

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

防火牆在檢查請求過程中觸發的封鎖發生於 `init` 之前，因此其警示會使用英文；從管理畫面執行的手動封鎖，以及從 WP-Cron 送出的摘要則會套用翻譯文字。

### 透過 WP-Cron 發送警示摘要

從自訂時間間隔不超過節流視窗長度的 WP-Cron 事件中呼叫 `$alerts->flush()`，其中的 `$alerts` 必須以與頁面瀏覽時完全相同的程式碼建構（相同的存放區、`window`、`scope` 與 `kinds`）。WP-Cron 依賴頁面瀏覽來觸發，因此在訪客稀少的網站上摘要可能會延遲送出；若等待超過節流設定的 `lookback`（預設為一小時），摘要就會被捨棄，此時請調高該數值，或者改從系統的 cron 定期觸發 `wp-cron.php`，避免網站長時間無人造訪時遺漏摘要。

## 延伸閱讀

- [運作原理](how-it-works.md)：檢查階段與判決機制。
- [擴充功能](extending.md)：撰寫您自己的檢查階段。
- [在多台伺服器上執行](several-servers.md)。
