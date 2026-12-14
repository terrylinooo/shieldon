# 在 Laravel 之外使用

[全部文档](README.md)

`Shieldon\Core` 仅依赖 PHP 本身和 PSR 接口，因此 Shieldon 同样可以运行在 WordPress 或任何 PHP 应用中。你可以自行构建检查阶段、存储和 `Firewall`，然后根据裁决结果采取相应动作。本页先展示一个纯 PHP 前端控制器示例，随后依次加入蜜罐、扫描探测、封禁告警、边缘防火墙同步以及边缘网络背后的真实客户端 IP 获取，最后附有 WordPress 集成注意事项。

- [前端控制器](#前端控制器)
- [蜜罐](#蜜罐)
- [扫描探测](#扫描探测)
- [告警](#告警)
- [边缘防火墙](#边缘防火墙)
- [WordPress](#wordpress)

## 前端控制器

一个使用 SQLite 存储的纯 PHP 前端控制器：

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

### 说明

- PDO 存储支持 MySQL、MariaDB、PostgreSQL 和 SQLite；连接必须设置为出错时抛出异常（自 PHP 8 起已是默认行为）。`Database` 的第二个参数是表前缀（默认为 `shieldon_`）。
- 如果有 PSR-16 缓存，可改用 `SimpleCacheCounterStore` 存放计数器。`VisitorFactory::fromServerRequest()` 可从 PSR-7 请求构建访客对象，而 `Psr18FormPoster` 可让 reCAPTCHA 和 Turnstile 通过任意 PSR-18 客户端完成校验。
- 向 `Firewall` 和各项操作传入 PSR-14 事件分发器，即可记录被拦截的访客或发送告警（请参阅[告警](#告警)）。如果你的平台没有现成的事件分发器，可以使用极简的 `Shieldon\Core\Dispatch\EventDispatcher`。`Shieldon\Core\Storage` 中的存储还包含用于保存日志的 `PdoLogRepository`。
- 建议通过定时任务调度 `PruneExpired`（清理过期规则与旧日志）和 `PdoCounterStore::prune()`（清理过期计数器），而不要在普通请求中运行，且在单台服务器上运行即可。
- 在多台服务器上部署时，请共享数据库和计数器存储；请参阅[在多台服务器上运行](several-servers.md)。
- 使用 `$verdict->isAllowed()` 来判断裁决；原因请参阅[扩展](extending.md)。
- 如果使用了 JavaScript Cookie 过滤器，请在页面 `<head>` 中输出 `$cookieFilter->script($nonce)`；请参阅[JavaScript Cookie](javascript-cookie.md)。

## 蜜罐

使用 `TrapGenerator` 生成一次陷阱文件并用 `TrapFile` 保存，将 `HoneypotRule` 放在检查流程中 IP 规则和已保存规则之后，并向 `Firewall` 传入 `RequestedBans` 以保存该阶段请求的封禁（命名参数，位于最后）。你的路由器必须将每个陷阱路径的请求（任意方法）送交防火墙检查，且你的构建流程必须将这些路径注入前端脚本（通过 `TrapFile::load()?->traps` 获取 `Trap` 对象列表，其 `path` 属性即为 URL；当文件缺失或不可用时返回 `null`）：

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

你自己的任何阶段也可以用同样的方式请求封禁：返回 `Verdict::deny($reason, ban: BanRequest::for(3600))`（或 `BanRequest::forGood()`），并在阶段描述中声明 `bans: true`，这样当它排在可能放行访客的阶段之上时顺序检查会发出警告。`BanRequest::for(3600)->waitingFor(3, 600)` 会在你传入的计数器存储中计数，直到 600 秒内收到第三次请求才执行封禁；如果不传计数器存储，则在第一次请求时立即封禁。

## 扫描探测

`DefaultCatalogue::groups()` 返回内置探测规则目录中除默认关闭分组（`php_files`）之外的所有分组；你可以传入要排除的分组名称，或加入你自己的分组。`ProbeRule` 只检查到达它的请求，因此请对每个请求运行防火墙，或至少对路由器返回 404 的请求运行它。传入 `AppRoutes`（只有一个方法：返回响应访客路径的路由名称，或 null）可让你自己的路由优先于探测模式；`StaticAppRoutes` 接受按模式编写的路径列表。请将应用自身的路径放在路由列表中，其余情况（例如由 Web 服务器直接提供的页面、保留的旧链接）则使用规则目录的 `exceptions` 参数；命中任一者都会放行该请求：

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

## 告警

Core 可以通过任意 PSR-18 HTTP 客户端向 Slack 或 Discord 的 Webhook 以及 Telegram 聊天发送封禁告警，例如 `composer require guzzlehttp/guzzle`（Guzzle 也自带 PSR-17 工厂）或 `symfony/http-client` 配合 `nyholm/psr7`。将其接入防火墙的事件中即可：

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

- 将 Webhook URL 和 Bot Token 保存在 Web 根目录之外的配置文件中：它们属于机密信息。这些机密绝不会出现在发送器抛出的异常、日志记录，或者对它们调用 `var_dump()`、`print_r()` 的输出中，且发送器禁止 `serialize()`。发送器将其保存在 `Shieldon\Core\Alerts\Secret` 中以实现这一保护；你自己的发送器也可以同样使用它来保存机密。
- 当 URL、Token 或 Chat ID 格式有误时（例如 `http://` URL、包含用户名或密码的 URL、拼写错误的 Token），发送器构造函数会抛出 `InvalidAlertSetting`（一种 `InvalidArgumentException`，其 `key` 属性指明出错的配置项，如 `telegram_bot_token`）。`AlertChannels::fromSettings()` 会捕获该异常：跳过该渠道并将错误写入 PHP 错误日志（或传给它的第三个参数 `report` 闭包），其余渠道和当前请求正常继续。配置为空或缺失会静默跳过该渠道；而只配置了 Telegram 两项设置中的一项则会上报错误。其余无关配置键会被忽略，因此你可以直接传入整个配置数组；`telegram_api_base` 可将 Telegram 指向你自己的 Bot API 服务器或代理。如需添加自定义渠道，`AlertChannels::build()` 接受按渠道名索引的闭包并以同样方式捕获异常。渠道名称不能为空、纯数字或以 `@` 开头；`build()` 同样会跳过这类渠道。
- `AlertComposer`（未知时区）、`AlertThrottle`（`window` 或 `lookback` 小于 1、`lookback` 大于 1000、`window` 乘以 `lookback + 1` 超过 366 天、`scope` 格式有误）以及 `SendBanAlerts`（未知事件类型）同样会主动抛出 `InvalidAlertSetting`，从而绝不会静默替换错误值。由于你在每次请求时都会构造它们，此处的非法值会导致每个请求都失败：请像上面那样传入常量，而当值来自用户配置时请先做校验，或在 `try` 块中构造并在失败时回退到默认值。
- `kinds` 默认仅包含永久封禁（`BanEscalated`），与 2.x 一致。它同时接受 `AlertKind` 枚举成员或其字符串值（即 `config/shieldon.php` 中使用的名称：`'ban_escalated'`、`'temporary_ban'`、`'manual_ban'`、`'honeypot_ban'`、`'probe_ban'`、`'stage_ban'`），方便配置文件直接以字符串列出。
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` 会在请求等待期间为每次封禁都发送一条告警，因此一旦遭遇封禁潮就会拖慢网站并刷爆通知频道。请仅将其用于不可能被洪泛触发的类型，例如单独的 `ManualBan`。
- 启用节流后，一次封禁在每个渠道上最多发送两条消息（先发送先前窗口的摘要，再发送本条告警），因此触发封禁的请求在最坏情况下只需等待约 2 × 渠道数 × 客户端超时时间。请将超时时间设短，或在响应输出后再发送告警（见下文）。如果未配置任何渠道，告警模块什么也不会做，也不会访问任何存储。
- 节流器在 `CounterStore` 中计数，因此共享该存储的所有 PHP Worker 会共享配额。时间窗口固定并按整点时钟对齐（如 10:00、10:10、……），而不是从第一次封禁算起，因此跨越边界的两次告警可能间隔不到一秒。计数按窗口长度分别保存，因此当你修改 `window` 时，旧窗口长度下仍在等待的摘要会被丢弃。同一个存储上的两个监听器也会共享计数，导致只有一个会发出告警：请为每个 `AlertThrottle` 指定各自的 `scope`，例如 `scope: 'security'`。窗口摘要会在后续窗口的第一条告警发出时随附发送；如果希望即使之后没有新封禁也能发出摘要，请在每个窗口至少从定时任务中调用一次 `$alerts->flush()`。定时任务构建 `SendBanAlerts` 的方式必须与请求路径完全一致，使用相同的存储、相同的 `window`、`scope` 和 `kinds`（例如来自同一个共享引导文件）：因为计数以 `scope` 和 `window` 为键，参数不同的定时任务将什么也找不到，摘要也会悄无声息地被丢弃。摘要默认最多等待 6 个窗口（1 小时）；可设置 `AlertThrottle` 的 `lookback` 以延长保留时间。使用 `PdoCounterStore` 时只有一个 Worker 会发送窗口的首条告警和每条摘要；而使用先读后写的 `SimpleCacheCounterStore` 时，偶尔会有两个 Worker 同时发出，统计总数也可能略微偏少。当存储发生故障时，不会发送任何告警（不计数直接发送可能会刷爆渠道），故障会被记入日志。
- 发送失败不会重试。节流器在发送前就先计入告警次数，因此当窗口首条告警发送失败时，后续摘要仍会显示“N more”；发送失败的摘要也不会再次重发。失败会写入日志，防火墙日志中也记录了每一次封禁。
- 单个渠道失败不会影响其他渠道，也不会向请求抛出异常：错误会记入 PHP 错误日志或你传入的 `report` 闭包（`fn (Throwable $e, string $channel) => ...`；节流器的存储和写入器分别以 `@throttle` 和 `@writer` 身份上报，这也是渠道名不能以 `@` 开头的原因）。错误日志会写明渠道名称及服务端返回的信息（例如 `"Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found"`）。错误日志只会引用 Core 自身的错误信息；对于其他异常（例如自定义发送器里 HTTP 客户端抛出的、可能带有 URL 的异常），日志仅记录异常类名。使用 PSR-3 日志器时，请传入使用 `Shieldon\Core\Alerts\AlertLog::describe($e)` 而不是 `$e->getMessage()` 的闭包来记录同样安全的文本：
  `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`。
- 若要测试渠道连通性，可发送测试消息：`$channels->send((new AlertComposer)->test(new DateTimeImmutable))` 会返回每个渠道的失败信息，成功送达则对应为 null。
- `AlertComposer` 的 `url` 参数会在“Site”行加上你的站点地址（如 `"Shop (https://shop.example)"`），但不会加进标题中。
- 若要自定义告警文案，可向 `AlertComposer` 传入 `messages`（键名与 `AlertComposer::MESSAGES` 相同，如 `subject.ban_escalated`、`intro.temporary_ban`、`reason` 等）或仅在真正撰写告警时才调用的闭包；也可以自行实现 `Shieldon\Core\Contracts\AlertWriter`。
- 所有渠道的消息均以纯文本发送：Slack 作为纯文本块发送，Discord 会转义其中的 Markdown，Telegram 不启用格式化，因此站点名称中的 `*` 或 `_` 会按原样显示。
- 若要接入其他服务，请实现 `Shieldon\Core\Contracts\AlertSender` 并添加到 `AlertChannels`。若要通过其他 HTTP 客户端发起请求，请实现 `Shieldon\Core\Contracts\WebhookPoster`。
- `TelegramBotSender` 的第四个参数 `apiBase` 允许指定你自己的 Bot API 服务器或代理地址。代理的认证凭据请配置在 HTTP 客户端中，不要写进 URL，否则发送器会直接拒绝。
- 无论文本里写了什么，Discord 都不会触发任何人提醒（ping）。Telegram 没有这样的开关：站点名称或自定义文案中的 `@username` 会通知该群聊中的对应成员。

### 在响应发出后发送告警

为了完全不让访客等待告警渠道的请求，可以使用 `DeferredAlerts` 先暂存封禁事件，等响应输出后再发送告警。在 PHP-FPM 下，`fastcgi_finish_request()` 会先结束响应；Worker 会一直忙到告警发送完毕为止，因此客户端超时设置仍然重要：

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

即使代码中执行了 `exit`，shutdown 函数也依然会运行，因此防火墙的拦截页面会先发送出去。

## 边缘防火墙

永久封禁可以推送到 Cloudflare IP 列表、AWS WAF IP 集合、Google Cloud Armor 地址组或 Azure WAF 自定义规则（Front Door 或 Application Gateway），从而让这些客户端在到达你的服务器之前就在边缘被拦截。`EdgeSync` 采用对账同步方式：每次运行都会读取边缘列表，将其与当前有效永久封禁比对并只应用差异部分，因此已解封或已过期的封禁会从列表中移除，失败的运行或人工误改也会在下一次同步时自动修正。请为 Shieldon 分配一个专属列表，并由一条 WAF 规则统一拦截；[边缘防火墙](edge-firewalls.md)详细说明了各服务商的配置方法、配置键（除下方 `cloudflare_*` 外的 `aws_*`、`google_*`、`azure_*`）、最小权限授予与配额限制，[EDGE.md](../../3.x/design/EDGE.md) 则阐述了其设计原理。无需安装任何云厂商 SDK。请通过 cron（例如每五分钟）运行它，并使用与前端控制器相同的 `$config` 和 `$rules`：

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

- 只会推送永久封禁：包括手动封禁、升级后的永久封禁以及检查阶段请求的无期限封禁（`DesiredBlocklist::pushes()`）；临时封禁保留在防火墙本地由验证码解除，阶段请求的带期限封禁（例如蜜罐的一天封禁）同样如此。私有、环回、文档用及其他特殊用途地址绝不会被推送，`neverBlock` 或 `allowed` 中的任何地址也不会被推送；传入 `isTrustedBot: $trustedBotRule->isVerified(...)` 还可以确保受信任爬虫不被加入列表。
- `run()` 绝不会抛出异常：每个服务商的结果都会说明具体变更内容；失败时则会说明原因，并自动脱敏其中的凭据。整个同步过程都不在请求路径上运行，因此边缘服务商发生故障绝不会拖慢你的网站。
- 对同一个列表，同时只应运行一个同步任务。

### 边缘背后的真实客户端 IP

在边缘网络背后时，请改用 `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])`（或 `Aws`、`Google`、`Azure`）来构造访客对象，以替代上文的受信任代理配置。只有当连接确实来自该边缘网络公布的 IP 范围或你列出的代理时，它才会读取边缘请求头；各预设使用的请求头和 IP 范围请参阅[边缘防火墙](edge-firewalls.md)。这些 IP 范围已随 Shieldon 内置提供。如需使用更新的 IP 范围，可传入 `EdgeRanges::load($edge, $directory)` 作为 `ranges` 参数以从刷新的文件中读取；`EdgeRanges::write()` 会（以原子方式）写入这些文件，在有 Laravel 环境时也可以用 `php artisan shieldon:edge-ranges --path=<dir>` 生成。文件是按服务器本地存放的：请在每台服务器上分别刷新，或将目录放在共享存储上（[在多台服务器上运行](several-servers.md)）。

## WordPress

将相同的代码放在必须使用插件（`wp-content/mu-plugins/shieldon.php`）中运行，使其优先于其他插件和主题加载。使用 `DB_HOST`、`DB_NAME`、`DB_USER` 和 `DB_PASSWORD` 构造 `PDO` 连接，传入 `$wpdb->prefix.'shieldon_'` 作为表前缀，在插件激活时建表；如果不能让后台登录受验证码挑战，请排除 `wp-admin` 和 `wp-cron.php`。使用带状态码的 `wp_die()` 代替 `exit`，即可按站点自身风格展示拦截页面。对于告警，请向 `AlertComposer` 传入站点名称、时区和翻译。WordPress 保存的站点名称经过了 HTML 转义（例如 `"Terry&#039;s Blog"`），而告警是纯文本，因此请先对其进行解码。防火墙在 `init` 钩子之前运行，而 WordPress 6.7 及更高版本会警告提前加载翻译，甚至此时尚未就绪，因此请将翻译作为仅在撰写告警时才调用的闭包传入，在 `init` 运行前保持英文：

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

防火墙在检查请求期间触发的封禁发生在 `init` 之前，因此这些告警会使用英文；而在管理后台进行的手动封禁以及通过 WP-Cron 发送的摘要则都会使用翻译后的文案。

### 通过 WP-Cron 发送告警摘要

在自定义间隔不超过节流窗口的 WP-Cron 事件中调用 `$alerts->flush()`，其中 `$alerts` 需使用与页面访问路径完全相同的代码来构建（相同的存储、`window`、`scope` 和 `kinds`）。WP-Cron 依赖页面访问来触发，因此访问冷清的站点可能会延迟发出摘要；等待时间超过节流器 `lookback`（默认一小时）的摘要会被丢弃，所以如果你的站点可能这么长时间没有访问，请调高 `lookback`，或改为通过系统 cron 直接执行 `wp-cron.php`。

## 另请参阅

- [工作原理](how-it-works.md)：检查阶段与裁决机制。
- [扩展](extending.md)：编写自定义检查阶段。
- [在多台服务器上运行](several-servers.md)。
