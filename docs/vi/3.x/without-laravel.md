# Không dùng Laravel

[Tất cả tài liệu](README.md)

`Shieldon\Core` chỉ cần PHP và các interface PSR, nên Shieldon cũng chạy được
trong WordPress hoặc bất kỳ ứng dụng PHP nào. Bạn tự khởi tạo các giai đoạn, các kho lưu trữ và
`Firewall`, sau đó hành động dựa trên phán quyết. Trang này minh họa một front
controller PHP thuần, sau đó bổ sung honeypot, đầu dò quét, cảnh báo lệnh cấm,
đồng bộ tường lửa biên và lấy IP khách thật phía sau lớp biên, và
kết thúc với các lưu ý cho WordPress.

- [Bộ điều khiển đầu vào](#bộ-điều-khiển-đầu-vào)
- [Honeypot](#honeypot)
- [Đầu dò quét](#đầu-dò-quét)
- [Cảnh báo](#cảnh-báo)
- [Tường lửa biên](#tường-lửa-biên)
- [WordPress](#wordpress)

## Bộ điều khiển đầu vào

Một bộ điều khiển đầu vào (front controller) PHP thuần với các kho lưu trữ trong SQLite:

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

### Lưu ý

- Các kho lưu trữ PDO hoạt động với MySQL, MariaDB, PostgreSQL và SQLite; kết nối
  phải ném ngoại lệ khi gặp lỗi (mặc định từ PHP 8). Tiền tố bảng
  là tham số thứ hai của `Database` (mặc định là `shieldon_`).
- Với cache PSR-16, hãy dùng `SimpleCacheCounterStore` cho các bộ đếm
  thay thế. `VisitorFactory::fromServerRequest()` tạo đối tượng visitor từ một
  PSR-7 request, và `Psr18FormPoster` giúp reCAPTCHA và Turnstile xác minh
  thông qua bất kỳ PSR-18 client nào.
- Truyền một PSR-14 event dispatcher cho `Firewall` và các action để ghi nhật ký
  khách bị chặn hoặc gửi cảnh báo (xem [Cảnh báo](#cảnh-báo)). `Shieldon\Core\Dispatch\EventDispatcher`
  là một dispatcher tối giản nếu nền tảng của bạn chưa có sẵn. Các kho lưu trữ trong
  `Shieldon\Core\Storage` bao gồm `PdoLogRepository` cho nhật ký.
- Lập lịch chạy `PruneExpired` (quy tắc hết hạn và nhật ký cũ) và
  `PdoCounterStore::prune()` (bộ đếm hết hạn) thay vì chạy chúng
  ngay trên request, trên một máy chủ.
- Trên nhiều máy chủ, hãy dùng chung cơ sở dữ liệu và kho bộ đếm; xem
  [Chạy trên nhiều máy chủ](several-servers.md).
- Kiểm tra phán quyết bằng `$verdict->isAllowed()`; xem
  [Mở rộng](extending.md) để biết lý do.
- Với bộ lọc cookie JavaScript, hãy in `$cookieFilter->script($nonce)`
  vào thẻ `<head>` của trang; xem [Cookie JavaScript](javascript-cookie.md).

## Honeypot

Tạo tệp bẫy một lần với `TrapGenerator` và lưu lại
bằng `TrapFile`, đặt `HoneypotRule` vào pipeline bên dưới quy tắc IP và
các quy tắc đã lưu, rồi truyền cho `Firewall` một `RequestedBans` để lưu các
lệnh cấm mà giai đoạn yêu cầu (tham số có tên: đây là tham số cuối cùng). Bộ định tuyến
của bạn phải gửi đường dẫn của từng bẫy tới tường lửa (mọi phương thức HTTP), và bước
build của bạn phải đưa các đường dẫn vào các script của bạn (`TrapFile::load()?->traps`, một
danh sách đối tượng `Trap` có thuộc tính `path` là URL; `null` khi tệp bị
thiếu hoặc không dùng được):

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

Bất kỳ giai đoạn nào của bạn đều có thể yêu cầu cấm theo cùng cách: trả về
`Verdict::deny($reason, ban: BanRequest::for(3600))` (hoặc
`BanRequest::forGood()`), và mô tả nó với `bans: true` để bộ kiểm tra thứ tự
cảnh báo khi nó chạy phía trên một giai đoạn cho phép khách truy cập đi qua.
`BanRequest::for(3600)->waitingFor(3, 600)` chờ đến yêu cầu thứ ba như vậy
từ địa chỉ đó trong vòng 600 giây; `RequestedBans` đếm chúng trong
kho bộ đếm bạn truyền vào, và cấm ngay ở lần đầu tiên nếu không có kho bộ đếm.

## Đầu dò quét

`DefaultCatalogue::groups()` là danh mục được tích hợp sẵn
không bao gồm các nhóm mặc định tắt (`php_files`); hãy truyền tên các nhóm
muốn loại bỏ nếu cần, hoặc thêm nhóm của riêng bạn. `ProbeRule` chỉ kiểm tra
những yêu cầu đi tới nó, vì vậy hãy chạy tường lửa trên mọi yêu cầu, hoặc ít nhất
trên những yêu cầu mà bộ định tuyến trả về 404. Truyền một `AppRoutes` (một
phương thức: route đáp ứng đường dẫn của khách truy cập, hoặc null) để các route của bạn
được ưu tiên hơn các mẫu; `StaticAppRoutes` nhận một danh sách đường dẫn,
viết dưới dạng mẫu. Hãy giữ các đường dẫn riêng của ứng dụng ở đó và dùng
`exceptions` của danh mục cho các đường dẫn khác (một trang do máy chủ web phục vụ,
một liên kết cũ vẫn được giữ lại); yêu cầu sẽ được cho qua theo cả hai cách:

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


## Cảnh báo

Core gửi cảnh báo lệnh cấm tới webhook Slack hoặc Discord và tới cuộc trò chuyện
Telegram thông qua bất kỳ HTTP client PSR-18 nào, ví dụ
`composer require guzzlehttp/guzzle` (Guzzle cũng cung cấp sẵn các factory PSR-17)
hoặc `symfony/http-client` cùng `nyholm/psr7`. Hãy nối nó vào các
sự kiện của tường lửa:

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

- Giữ các URL webhook và bot token trong cấu hình của bạn, bên ngoài
  thư mục gốc web: chúng là thông tin bí mật. Chúng không bao giờ xuất hiện trong những gì các sender
  ném ra hoặc ghi nhật ký, cũng không xuất hiện trong `var_dump()` hay `print_r()` của chúng, và
  `serialize()` sẽ từ chối các sender. Các sender lưu chúng trong một
  `Shieldon\Core\Alerts\Secret`, lớp đảm nhiệm việc này; một sender của riêng bạn
  cũng có thể lưu bí mật trong lớp đó.
- Hàm khởi tạo của một sender sẽ ném `InvalidAlertSetting` (một
  `InvalidArgumentException`, có thuộc tính `key` nêu tên thiết lập, chẳng hạn như
  `telegram_bot_token`) khi URL, token hoặc chat id bị sai định dạng
  (URL `http://`, URL có tên người dùng hoặc mật khẩu, token bị gõ
  nhầm). `AlertChannels::fromSettings()` bắt lỗi đó: kênh bị bỏ
  qua, lỗi được ghi vào error log của PHP (hoặc truyền vào tham số thứ ba của nó, một
  closure `report`), và các kênh khác cùng request vẫn tiếp tục bình thường. Một
  thiết lập trống hoặc thiếu sẽ âm thầm bỏ qua kênh đó; một kênh Telegram
  chỉ có một trong hai thiết lập sẽ được báo lỗi. Các khóa khác được
  bỏ qua, nên bạn có thể truyền cả mảng cấu hình của mình, và
  `telegram_api_base` trỏ Telegram tới máy chủ Bot API riêng hoặc một
  proxy của bạn. Với các kênh của riêng bạn, `AlertChannels::build()` nhận một
  closure cho mỗi kênh theo tên, và bắt lỗi theo cách tương tự. Tên một kênh
  không được rỗng, là một con số hoặc bắt đầu bằng `@`; `build()` sẽ bỏ
  qua kênh như vậy theo cùng cách.
- `AlertComposer` (múi giờ không xác định), `AlertThrottle` (`window`
  hoặc `lookback` nhỏ hơn một, `lookback` lớn hơn 1000, `window` nhân
  `lookback + 1` dài hơn 366 ngày, `scope` sai định dạng) và
  `SendBanAlerts` (loại không xác định) cũng ném `InvalidAlertSetting`
  một cách có chủ đích, để lỗi gõ nhầm không bao giờ bị thay thế âm thầm. Bạn khởi tạo chúng trên
  mỗi request, nên giá trị sai ở đó sẽ làm lỗi mọi request: hãy truyền
  hằng số như trên, và khi giá trị đến từ cài đặt của người dùng,
  hãy kiểm tra hợp lệ trước, hoặc bọc trong `try` và dự phòng về
  giá trị mặc định.
- `kinds` mặc định chỉ gồm lệnh cấm vĩnh viễn (`BanEscalated`), giống như ở 2.x. Nó
  nhận các case `AlertKind` hoặc giá trị của chúng, chính là các tên mà `config/shieldon.php`
  sử dụng (`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`,
  `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`), để tệp cấu hình
  có thể liệt kê chúng dưới dạng chuỗi.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])`
  gửi cảnh báo cho mọi lệnh cấm trong khi request đang chờ, nên một đợt bùng phát lệnh cấm
  sẽ làm chậm trang web và làm ngập các kênh. Chỉ dùng nó cho những loại
  mà đợt bùng phát không thể gây ra, chẳng hạn như chỉ riêng `ManualBan`.
- Khi bật giới hạn tần suất (throttle), một lệnh cấm gửi tối đa hai tin nhắn mỗi kênh (bản
  tóm tắt các khung thời gian trước đó, rồi đến cảnh báo của chính nó), nên request
  gây ra nó chờ tệ nhất khoảng 2 × số kênh × timeout của client.
  Hãy giữ timeout ngắn, hoặc gửi cảnh báo sau khi đã trả phản hồi (xem bên dưới).
  Khi không cấu hình kênh nào, hệ thống cảnh báo không làm gì và không chạm tới kho lưu trữ nào.
- Bộ giới hạn đếm trong `CounterStore`, nên mọi worker PHP dùng chung
  kho đó đều chia sẻ chung giới hạn. Các khung thời gian cố định và chạy theo đồng hồ (10:00,
  10:10, ...), không tính từ lệnh cấm đầu tiên, nên hai cảnh báo ở hai phía của
  một ranh giới có thể cách nhau chưa tới một giây. Số đếm được lưu theo từng
  độ dài khung thời gian, nên khi bạn đổi `window`, các bản tóm tắt đang
  chờ dưới độ dài cũ sẽ bị bỏ đi. Hai listener trên cùng một kho
  cũng dùng chung số đếm, nên chỉ một trong hai gửi được cảnh báo: hãy cấp cho mỗi
  `AlertThrottle` một `scope` riêng, chẳng hạn `scope: 'security'`. Bản
  tóm tắt của một khung thời gian được gửi ra cùng cảnh báo đầu tiên của khung sau; để
  gửi nó ngay cả khi không có lệnh cấm nào tiếp theo, hãy gọi `$alerts->flush()` từ một
  tác vụ định kỳ ít nhất một lần mỗi khung thời gian. Hãy khởi tạo `SendBanAlerts` của tác vụ đó
  giống hệt như trên các request, với cùng kho lưu trữ, cùng `window`, `scope` và
  `kinds`, ví dụ từ một tệp bootstrap dùng chung: các số đếm được
  đánh khóa theo scope và window, nên một tác vụ khởi tạo khác đi sẽ không tìm thấy gì và
  các bản tóm tắt bị bỏ đi không một lời báo trước. Một bản
  tóm tắt chờ tối đa sáu khung thời gian (một giờ) cho việc đó; đặt `lookback` trên
  `AlertThrottle` để giữ lâu hơn. Với `PdoCounterStore`, chỉ một worker
  gửi cảnh báo đầu tiên của một khung và từng bản tóm tắt; với
  `SimpleCacheCounterStore`, vốn đọc rồi mới ghi, thỉnh thoảng hai worker có thể
  cùng gửi một bản, và số đếm có thể bị hụt. Khi kho lưu trữ
  gặp lỗi, không có cảnh báo nào được gửi (gửi mà không có số đếm có thể làm ngập các
  kênh); lỗi đó được ghi nhật ký.
- Không có cơ chế thử lại. Bộ giới hạn đếm cảnh báo trước khi gửi, nên
  khi cảnh báo đầu tiên của một khung bị lỗi, bản tóm tắt vẫn nói "N more", và
  bản tóm tắt bị lỗi cũng không được gửi lại. Lỗi được ghi nhật ký, và nhật ký của
  tường lửa vẫn liệt kê mọi lệnh cấm.
- Một kênh gặp lỗi không làm gián đoạn các kênh khác, và không có ngoại lệ nào bị ném
  vào request: lỗi được ghi vào error log của PHP, hoặc truyền vào closure `report`
  bạn cung cấp (`fn (Throwable $e, string $channel) => ...`; kho lưu trữ
  của bộ giới hạn và writer báo cáo dưới tên `@throttle` và `@writer`,
  đó là lý do tên kênh không thể bắt đầu bằng `@`). Thông báo lỗi nêu tên
  kênh và phản hồi từ dịch vụ ("Shieldon could not send an
  alert through ops: Telegram answered with HTTP 400: Bad Request: chat
  not found"). Error log chỉ trích dẫn thông báo riêng của Core;
  với mọi thứ khác, chẳng hạn ngoại lệ của HTTP client từ
  sender riêng của bạn (có thể chứa URL), nó chỉ nêu tên lớp.
  Với một logger PSR-3, hãy truyền một closure ghi lại văn bản an toàn tương tự,
  `Shieldon\Core\Alerts\AlertLog::describe($e)`, thay vì `$e->getMessage()`:
  `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- Để kiểm tra các kênh, hãy gửi một tin nhắn thử nghiệm:
  `$channels->send((new AlertComposer)->test(new DateTimeImmutable))`
  trả về lỗi của từng kênh, hoặc null khi gửi thành công.
- Tham số `url` của `AlertComposer` thêm địa chỉ trang web vào
  dòng "Site" ("Shop (https://shop.example)"), nhưng không thêm vào tiêu đề (subject).
- Để tùy biến lời văn cảnh báo theo ý bạn, truyền `messages` cho `AlertComposer`, đánh khóa
  giống như `AlertComposer::MESSAGES` (`subject.ban_escalated`,
  `intro.temporary_ban`, `reason`, ...), hoặc một closure trả về chúng,
  chỉ được gọi khi một cảnh báo được soạn; hoặc triển khai
  `Shieldon\Core\Contracts\AlertWriter`.
- Tin nhắn ở dạng văn bản thuần ở mọi nơi: Slack nhận chúng dưới dạng khối văn bản
  thuần, Discord được thoát (escape) ký tự Markdown, Telegram không có định dạng,
  nên dấu `*` hay `_` trong tên trang web của bạn vẫn hiển thị nguyên vẹn.
- Cho dịch vụ khác, hãy triển khai `Shieldon\Core\Contracts\AlertSender`
  và thêm vào `AlertChannels`. Để gửi qua một HTTP client khác,
  hãy triển khai `Shieldon\Core\Contracts\WebhookPoster`.
- `TelegramBotSender` nhận máy chủ Bot API riêng của bạn hoặc một proxy làm
  tham số thứ tư, `apiBase`. Hãy đặt thông tin xác thực của proxy vào HTTP
  client, không đặt trong URL vì sender sẽ từ chối URL có chứa thông tin xác thực.
- Discord không ping ai cả, bất kể nội dung văn bản viết gì. Telegram không có
  công tắc như vậy: một `@username` trong tên trang web hoặc trong tin nhắn tự viết của bạn
  sẽ thông báo tới thành viên đó trong nhóm trò chuyện.

### Gửi cảnh báo sau khi trả phản hồi

Để khách truy cập không phải chờ các kênh cảnh báo chút nào, hãy giữ lại các sự kiện
lệnh cấm bằng `DeferredAlerts` và gửi cảnh báo sau khi phản hồi đã được gửi
ra. Dưới PHP-FPM, `fastcgi_finish_request()` kết thúc phản hồi trước;
worker vẫn bận cho đến khi các cảnh báo gửi xong, nên timeout của client
vẫn rất quan trọng:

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

Hàm shutdown cũng chạy sau `exit`, nên trang chặn của tường lửa
vẫn được gửi ra trước.

## Tường lửa biên

Các lệnh cấm vĩnh viễn có thể được đẩy lên danh sách IP của Cloudflare,
AWS WAF IP sets, Google Cloud Armor address groups hoặc các quy tắc tùy chỉnh của Azure WAF
(Front Door hoặc Application Gateway), để những client đó bị loại bỏ ngay
tại biên trước khi chạm tới máy chủ của bạn. `EdgeSync` thực hiện đối soát: mỗi
lượt chạy đọc danh sách hiện tại, so sánh với các lệnh cấm vĩnh viễn đang hiệu lực và
áp dụng phần chênh lệch, nên các lệnh cấm được gỡ hoặc hết hạn sẽ rời khỏi danh sách, và một
lượt chạy lỗi hay chỉnh sửa thủ công sẽ được lượt kế tiếp sửa lại cho đúng. Hãy cấp cho Shieldon một
danh sách riêng của nó, được chặn bởi một quy tắc WAF;
[Tường lửa biên](edge-firewalls.md) giải thích cách thiết lập của từng nhà cung cấp,
các khóa cài đặt của nó (`aws_*`, `google_*`, `azure_*` bên cạnh các khóa
`cloudflare_*` dưới đây), quyền tối thiểu cần cấp và các
giới hạn, còn [EDGE.md](../../3.x/design/EDGE.md) trình bày thiết kế. Không cần cloud SDK nào.
Hãy chạy nó từ cron, ví dụ mỗi năm phút, với
cùng `$config` và `$rules` như front controller của bạn:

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

- Chỉ các lệnh cấm vĩnh viễn mới được đẩy lên: lệnh cấm thủ công, lệnh cấm nâng cấp và các lệnh cấm mà một
  giai đoạn yêu cầu không có thời hạn hết hạn (`DesiredBlocklist::pushes()`);
  lệnh cấm tạm thời vẫn ở lại với tường lửa (nơi CAPTCHA có thể gỡ chúng), và
  các lệnh cấm có thời hạn từ một giai đoạn (như thời hạn một ngày của honeypot) cũng vậy.
  Các địa chỉ riêng tư, loopback, tài liệu và mục đích đặc biệt khác
  không bao giờ bị đẩy lên, cũng như bất kỳ địa chỉ nào trong `neverBlock` hoặc `allowed`; hãy truyền
  `isTrustedBot: $trustedBotRule->isVerified(...)` để giữ các trình thu thập dữ liệu đáng tin cậy
  khỏi danh sách này.
- `run()` không bao giờ ném ngoại lệ: kết quả của từng nhà cung cấp cho biết những gì đã thay đổi và,
  khi thất bại, lý do tại sao với thông tin xác thực đã được che đi. Không có gì ở đây chạy trên
  đường xử lý request, nên sự cố tại biên không bao giờ làm chậm trang web của bạn.
- Chỉ chạy một lượt đồng bộ tại một thời điểm cho mỗi danh sách.

### IP khách thật phía sau lớp biên

Khi đứng sau một lớp biên, hãy khởi tạo visitor bằng
`VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])` (hoặc
`Aws`, `Google`, `Azure`) thay cho danh sách trusted proxies ở trên. Nó chỉ đọc
header của lớp biên khi kết nối đến từ các dải IP đã công bố của lớp biên đó
hoặc các proxy bạn liệt kê; xem
[Tường lửa biên](edge-firewalls.md)
để biết header và dải IP của từng cấu hình sẵn. Các dải IP được đóng gói sẵn cùng Shieldon. Để
dùng các dải mới hơn, hãy truyền `EdgeRanges::load($edge, $directory)` làm tham số
`ranges`, đọc từ các tệp đã được làm mới; `EdgeRanges::write()` ghi một tệp
(theo cách nguyên tử), và lệnh
`php artisan shieldon:edge-ranges --path=<dir>` cũng làm điều tương tự ở nơi có sẵn Laravel.
Các tệp này nằm riêng trên từng máy chủ: hãy làm mới chúng trên mỗi máy, hoặc giữ thư mục
trên bộ nhớ dùng chung
([Chạy trên nhiều máy chủ](several-servers.md)).

## WordPress

Chạy chính đoạn mã đó từ một plugin bắt buộc (must-use plugin:
`wp-content/mu-plugins/shieldon.php`), để nó chạy trước các plugin và
theme khác. Tạo kết nối `PDO` từ `DB_HOST`, `DB_NAME`, `DB_USER` và
`DB_PASSWORD`, truyền `$wpdb->prefix.'shieldon_'` làm tiền tố bảng, tạo
các bảng khi kích hoạt plugin, và loại trừ `wp-admin` cùng `wp-cron.php`
nếu trang đăng nhập quản trị của bạn không bao giờ được phép bị thử thách. Dùng `wp_die()` kèm mã
trạng thái thay cho `exit` để hiển thị trang chặn theo giao diện của trang web. Đối với cảnh báo,
hãy truyền tên trang web, múi giờ và các bản dịch cho `AlertComposer`.
WordPress lưu tên trang web ở dạng đã thoát HTML ("Terry&#039;s Blog"), còn
cảnh báo là văn bản thuần, nên hãy giải mã nó trước. Tường lửa chạy trước hook `init`,
thời điểm mà WordPress 6.7 trở lên cảnh báo về việc nạp bản dịch và có thể
chưa có sẵn bản dịch, vì vậy hãy truyền bản dịch dưới dạng một closure, chỉ được gọi khi
cảnh báo được soạn, và giữ tiếng Anh cho đến khi `init` đã chạy:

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

Các lệnh cấm mà tường lửa thực hiện trong lúc kiểm tra request xảy ra trước `init`,
nên cảnh báo của chúng dùng tiếng Anh; các lệnh cấm thủ công từ màn hình quản trị của bạn và
các bản tóm tắt gửi từ WP-Cron sẽ được dịch.

### Bản tóm tắt cảnh báo từ WP-Cron

Gọi `$alerts->flush()` từ một sự kiện WP-Cron theo chu kỳ tùy chỉnh không
dài hơn khung thời gian giới hạn tần suất (throttle window), với `$alerts` được khởi tạo bằng cùng đoạn mã như
khi xem trang (cùng kho lưu trữ, `window`, `scope` và `kinds`). WP-Cron chạy dựa trên lượt xem trang, nên trên một
trang ít người truy cập, bản tóm tắt có thể đến trễ; bản tóm tắt chờ lâu hơn
`lookback` của bộ giới hạn (mặc định một giờ) sẽ bị bỏ đi, vì vậy hãy tăng giá trị này lên, hoặc chạy
`wp-cron.php` từ cron của hệ thống nếu trang web của bạn có thể trải qua khoảng thời gian dài như vậy
mà không có lượt truy cập nào.

## Xem thêm

- [Cách hoạt động](how-it-works.md): các giai đoạn và phán quyết.
- [Mở rộng](extending.md): tự viết các giai đoạn của riêng bạn.
- [Chạy trên nhiều máy chủ](several-servers.md).
