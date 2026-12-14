# Laravel 없이 사용하기

[전체 문서](README.md)

`Shieldon\Core`는 PHP와 PSR 인터페이스만 있으면 동작하므로 WordPress를 비롯한 모든 PHP 애플리케이션에서 실행할 수 있습니다. 검사 단계, 저장소, `Firewall`을 직접 구성한 뒤 판정 결과에 따라 응답을 처리하면 됩니다. 이 문서에서는 일반 PHP 프런트 컨트롤러 구성을 시작으로 허니팟, 스캐너 탐색, 차단 알림, 엣지 방화벽 동기화, 엣지 뒤의 실제 클라이언트 IP 확인, 그리고 WordPress 적용 시 유의사항까지 차례로 안내합니다.

- [프런트 컨트롤러](#프런트-컨트롤러)
- [허니팟](#허니팟)
- [스캐너 탐색](#스캐너-탐색)
- [알림](#알림)
- [엣지 방화벽](#엣지-방화벽)
- [WordPress](#wordpress)

## 프런트 컨트롤러

SQLite 저장소를 사용하는 일반 PHP 프런트 컨트롤러 예시입니다.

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

### 참고 사항

- PDO 저장소는 MySQL, MariaDB, PostgreSQL, SQLite를 지원하며, 연결은 오류 시 예외를 던지도록 설정되어 있어야 합니다(PHP 8부터 기본값). `Database`의 두 번째 인수로 테이블 접두사를 지정할 수 있습니다(기본값 `shieldon_`).
- PSR-16 캐시가 있다면 카운터 저장소로 대신 `SimpleCacheCounterStore`를 사용할 수 있습니다. `VisitorFactory::fromServerRequest()`는 PSR-7 요청에서 방문자 객체를 생성하고, `Psr18FormPoster`는 임의의 PSR-18 클라이언트를 통해 reCAPTCHA와 Turnstile을 검증할 수 있게 해 줍니다.
- 차단된 방문자를 로깅하거나 알림을 보내려면 `Firewall`과 각 액션에 PSR-14 이벤트 디스패처를 전달하세요([알림](#알림) 참고). 플랫폼에 디스패처가 없다면 최소 구현체인 `Shieldon\Core\Dispatch\EventDispatcher`를 사용할 수 있습니다. `Shieldon\Core\Storage`에는 로그 저장용 `PdoLogRepository`도 포함되어 있습니다.
- 만료된 규칙과 오래된 로그를 정리하는 `PruneExpired` 및 만료된 카운터를 정리하는 `PdoCounterStore::prune()`은 요청 처리 중에 실행하지 말고 한 대의 서버에서 예약 작업으로 실행하세요.
- 여러 서버에서 운영할 때는 데이터베이스와 카운터 저장소를 모든 서버가 공유해야 합니다([여러 서버에서 실행하기](several-servers.md) 참고).
- 판정 결과를 확인할 때는 `$verdict->isAllowed()`를 사용하세요(이유는 [확장하기](extending.md) 참고).
- JavaScript 쿠키 필터를 사용하는 경우 페이지 `<head>`에 `$cookieFilter->script($nonce)`를 출력하세요([JavaScript 쿠키](javascript-cookie.md) 참고).

## 허니팟

`TrapGenerator`로 함정 파일을 한 번 생성해 `TrapFile`로 저장하고, 파이프라인에서 IP 규칙과 저장된 규칙 아래에 `HoneypotRule`을 배치한 뒤, 이 단계가 요청하는 차단을 저장할 수 있도록 `Firewall`에 `RequestedBans`를 전달하세요(명명된 인수로 지정하며 마지막 매개변수입니다). 라우터는 각 함정 경로로 들어온 요청(모든 HTTP 메서드)을 방화벽으로 보내야 하며, 프런트엔드 빌드에서는 스크립트에 해당 경로들을 포함해야 합니다(`TrapFile::load()?->traps`는 URL인 `path` 속성을 가진 `Trap` 객체 목록을 반환하며, 파일이 없거나 손상된 경우 `null`을 반환합니다).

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

직접 작성한 어떤 단계에서도 같은 방식으로 차단을 요청할 수 있습니다. `Verdict::deny($reason, ban: BanRequest::for(3600))`(또는 `BanRequest::forGood()`)를 반환하고, 방문자를 통과시키는 단계보다 위에서 실행될 때 순서 검사가 경고할 수 있도록 `bans: true`로 설명하세요. `BanRequest::for(3600)->waitingFor(3, 600)`은 600초 안에 해당 주소에서 같은 요청이 3번째 들어올 때까지 기다립니다. `RequestedBans`는 전달받은 카운터 저장소에서 횟수를 집계하며, 카운터 저장소를 주지 않으면 첫 번째 요청에 즉시 차단합니다.

## 스캐너 탐색

`DefaultCatalogue::groups()`는 기본적으로 꺼져 있는 그룹(`php_files`)을 제외한 내장 카탈로그를 반환합니다. 제외할 그룹 이름을 대신 지정하거나 직접 그룹을 추가할 수 있습니다. `ProbeRule`은 자신에게 도달한 요청만 검사하므로 모든 요청에서 방화벽을 실행하거나, 최소한 라우터가 404로 응답하는 요청에서는 실행해야 합니다. 앱의 라우트가 패턴보다 우선하도록 하려면 `AppRoutes`(방문자 경로에 응답하는 라우트 또는 `null`을 반환하는 메서드 하나를 가짐)를 전달하세요. `StaticAppRoutes`는 패턴으로 작성된 경로 목록을 받습니다. 여기에는 앱 자체의 경로를 등록하고, 그 외의 예외(웹 서버가 직접 제공하는 페이지, 유지해야 하는 예전 링크 등)는 카탈로그의 `exceptions`에 넣으세요. 두 방식 모두 요청을 통과시킵니다.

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

## 알림

Core는 `composer require guzzlehttp/guzzle`(Guzzle에는 PSR-17 팩토리도 포함됨)이나 `symfony/http-client` + `nyholm/psr7` 같은 임의의 PSR-18 HTTP 클라이언트를 통해 Slack/Discord 웹훅과 Telegram 채팅으로 차단 알림을 보냅니다. 이를 방화벽의 이벤트에 연결하세요.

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

- 웹훅 URL과 봇 토큰은 비밀 정보이므로 웹 루트 밖의 설정 파일에 보관하세요. 이 값들은 전송기가 던지는 예외나 로그, `var_dump()`나 `print_r()` 출력에 절대 노출되지 않으며 `serialize()`도 거부됩니다. 전송기들은 이를 `Shieldon\Core\Alerts\Secret`으로 감싸 보관하며, 직접 만든 전송기에서도 같은 클래스를 사용할 수 있습니다.
- URL, 토큰, 채팅 ID 형식이 잘못되면(`http://` URL, 사용자 이름이나 비밀번호가 포함된 URL, 오타가 있는 토큰 등) 전송기 생성자가 `InvalidAlertSetting`(`InvalidArgumentException`의 하위 클래스이며 `key` 속성으로 `telegram_bot_token` 같은 설정 키를 알려 줌)을 던집니다. `AlertChannels::fromSettings()`는 이 예외를 잡아 해당 채널만 제외하고 오류를 PHP 오류 로그(또는 세 번째 인수로 전달한 `report` 클로저)에 기록한 뒤 나머지 채널과 요청 처리는 계속 진행합니다. 비어 있거나 빠진 설정은 조용히 해당 채널을 제외하며, Telegram 설정 중 하나만 있는 경우에는 오류로 보고합니다. 알 수 없는 다른 키는 무시하므로 전체 설정 배열을 그대로 전달할 수 있으며, `telegram_api_base`를 통해 자체 Bot API 서버나 프록시로 연결할 수도 있습니다. 직접 채널을 구성할 때는 이름별로 클로저를 받는 `AlertChannels::build()`를 사용하면 같은 방식으로 예외를 처리합니다. 채널 이름은 비어 있거나 숫자이거나 `@`로 시작할 수 없으며, `build()`는 그런 이름의 채널도 같은 방식으로 제외합니다.
- `AlertComposer`(알 수 없는 시간대), `AlertThrottle`(1 미만인 `window` 또는 `lookback`, 1000을 초과하는 `lookback`, 366일을 넘는 `window * (lookback + 1)`, 잘못된 형식의 `scope`), `SendBanAlerts`(알 수 없는 `kind`)는 오타가 조용히 기본값으로 대체되는 것을 막기 위해 의도적으로 `InvalidAlertSetting`을 던집니다. 요청마다 이 객체들을 생성하므로 잘못된 값이 들어가면 모든 요청이 실패하게 됩니다. 따라서 위 예시처럼 상수를 전달하고, 사용자 설정에서 값을 읽어 온다면 먼저 검증하거나 `try` 블록 안에서 생성해 실패 시 기본값으로 대체하세요.
- `kinds`의 기본값은 2.x와 마찬가지로 영구 차단(`BanEscalated`)만 포함합니다. `AlertKind` 열거형 케이스나 `config/shieldon.php`에서 쓰는 문자열 값(`'ban_escalated'`, `'temporary_ban'`, `'manual_ban'`, `'honeypot_ban'`, `'probe_ban'`, `'stage_ban'`)을 모두 받으므로 설정 파일에 문자열로 나열할 수 있습니다.
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])`는 요청이 기다리는 동안 모든 차단의 알림을 즉시 전송하므로, 대량 차단이 발생하면 사이트가 느려지고 알림 채널이 도배될 수 있습니다. `ManualBan`처럼 대량 발생이 불가능한 종류에만 사용하세요.
- 알림 제한을 켜면 차단 하나당 채널별로 최대 두 개의 메시지(이전 구간의 요약 메시지와 현재 차단 알림)만 전송하므로, 차단을 유발한 요청은 최악의 경우에도 약 `2 × 채널 수 × 클라이언트 타임아웃`만큼만 대기합니다. 타임아웃을 짧게 유지하거나 아래 설명처럼 응답을 보낸 뒤에 알림을 전송하세요. 설정된 채널이 하나도 없으면 알림 기능은 아무 작업도 하지 않고 저장소도 건드리지 않습니다.
- 알림 제한은 `CounterStore`에서 횟수를 세므로 같은 저장소를 공유하는 모든 PHP 워커가 제한을 공유합니다. 집계 구간은 첫 차단이 일어난 시각이 아니라 시계 기준 고정 구간(10:00, 10:10, ...)을 따르므로 구간 경계 양쪽에서 일어난 두 알림은 1초 미만 간격으로 올 수도 있습니다. 횟수는 구간 길이별로 저장되므로 `window`를 바꾸면 이전 길이 아래 대기 중이던 요약은 버려집니다. 하나의 저장소를 공유하는 두 리스너도 집계를 공유하므로 둘 중 하나만 알림을 보내게 됩니다. 이를 분리하려면 각 `AlertThrottle`에 `scope: 'security'`처럼 고유한 `scope`를 주세요. 어떤 구간의 요약은 이후 구간의 첫 알림과 함께 전송됩니다. 후속 차단이 없더라도 요약을 보내려면 최소한 한 구간에 한 번씩 예약 작업에서 `$alerts->flush()`를 호출하세요. 이때 작업 스크립트의 `SendBanAlerts`는 공유 부트스트랩 파일 등을 통해 요청 처리와 동일한 저장소, `window`, `scope`, `kinds`로 구성해야 합니다. 집계 키에 `scope`와 `window`가 포함되므로 다르게 구성하면 아무것도 찾지 못하고 요약이 조용히 버려집니다. 요약은 기본적으로 6개 구간(1시간) 동안 대기하며, 더 오래 유지하려면 `AlertThrottle`의 `lookback`을 늘리세요. `PdoCounterStore`에서는 단 하나의 워커만 구간의 첫 알림과 각 요약을 보내지만, 읽고 난 뒤 쓰는 방식인 `SimpleCacheCounterStore`에서는 간혹 두 워커가 모두 알림을 보내거나 집계가 약간 적게 나올 수 있습니다. 저장소에 장애가 발생하면 집계 없이 알림을 보낼 경우 채널이 도배될 수 있으므로 알림을 보내지 않고 실패를 로그에 남깁니다.
- 실패한 알림은 재시도하지 않습니다. 알림 제한은 알림을 보내기 전에 횟수를 세므로 구간의 첫 알림이 실패하더라도 요약에는 여전히 "N more"가 표시되며, 요약 전송이 실패해도 다시 보내지 않습니다. 실패 내역은 로그에 기록되며 방화벽 로그에는 모든 차단이 남아 있습니다.
- 한 채널이 실패해도 다른 채널에는 영향을 주지 않으며 요청으로 예외가 전파되지 않습니다. 실패는 PHP 오류 로그나 전달한 `report` 클로저(`fn (Throwable $e, string $channel) => ...`, 제한 저장소와 작성기는 각각 `@throttle`, `@writer`로 보고되므로 채널 이름이 `@`로 시작할 수 없음)로 전달됩니다. 실패 메시지에는 채널 이름과 서비스 응답이 포함됩니다("Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found"). 오류 로그에는 Core 자체의 메시지만 인용하며, URL 등이 포함될 수 있는 자체 전송기의 HTTP 클라이언트 예외 같은 다른 예외는 클래스 이름만 기록합니다. PSR-3 로거를 사용한다면 `$e->getMessage()` 대신 안전한 텍스트를 반환하는 `Shieldon\Core\Alerts\AlertLog::describe($e)`를 기록하는 클로저를 전달하세요: `fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`.
- 채널을 점검하려면 테스트 메시지를 보내세요. `$channels->send((new AlertComposer)->test(new DateTimeImmutable))`는 채널별 실패 내용 또는 전송 성공 시 `null`을 반환합니다.
- `AlertComposer`의 `url` 인수는 메시지 제목이 아니라 "Site" 줄("Shop (https://shop.example)")에 사이트 주소를 추가합니다.
- 알림 문구를 직접 바꾸려면 `AlertComposer`의 `messages` 매개변수에 `AlertComposer::MESSAGES`와 같은 키 구조(`subject.ban_escalated`, `intro.temporary_ban`, `reason` 등)의 배열이나, 실제로 알림을 작성할 때만 호출되는 클로저를 전달하세요. 또는 `Shieldon\Core\Contracts\AlertWriter`를 직접 구현할 수도 있습니다.
- 메시지는 모든 채널에서 일반 텍스트로 전송됩니다(Slack은 plain text 블록, Discord는 Markdown 이스케이프 적용, Telegram은 서식 없음). 따라서 사이트 이름에 `*`나 `_`가 들어 있어도 있는 그대로 표시됩니다.
- 다른 서비스를 연동하려면 `Shieldon\Core\Contracts\AlertSender`를 구현해 `AlertChannels`에 추가하세요. 다른 HTTP 클라이언트로 전송하려면 `Shieldon\Core\Contracts\WebhookPoster`를 구현하면 됩니다.
- `TelegramBotSender`의 네 번째 인수 `apiBase`로 자체 Bot API 서버나 프록시를 지정할 수 있습니다. 프록시 자격 증명은 URL에 넣지 말고(전송기가 이를 거부함) HTTP 클라이언트에 설정하세요.
- Discord는 텍스트 내용과 무관하게 아무도 멘션하지 않습니다. Telegram에는 그런 스위치가 없으므로 사이트 이름이나 사용자 지정 문구에 `@username`이 들어가면 해당 채팅방 멤버에게 알림이 갈 수 있습니다.

### 응답 전송 후 알림 보내기

방문자가 알림 채널 응답을 전혀 기다리지 않게 하려면 `DeferredAlerts`로 차단 이벤트를 모아 두었다가 응답을 보낸 뒤에 알림을 전송하세요. PHP-FPM 환경에서는 `fastcgi_finish_request()`가 먼저 응답을 마칩니다. 다만 알림이 모두 전송될 때까지 워커는 계속 점유되므로 클라이언트 타임아웃은 여전히 짧게 유지하는 것이 좋습니다.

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

종료 함수(shutdown function)는 `exit` 이후에도 실행되므로 방화벽의 차단 페이지가 먼저 방문자에게 전송됩니다.

## 엣지 방화벽

영구 차단을 Cloudflare IP 목록, AWS WAF IP 세트, Google Cloud Armor 주소 그룹 또는 Azure WAF 사용자 지정 규칙(Front Door 또는 Application Gateway)으로 전송해, 차단된 클라이언트가 서버에 도달하기 전에 엣지에서 바로 떨어뜨릴 수 있습니다. `EdgeSync`는 상태를 맞추는 방식으로 동작합니다. 매 실행마다 목록을 읽어 활성 영구 차단 목록과 비교한 뒤 차이만 반영하므로, 해제되거나 만료된 차단은 목록에서 빠지고 실패한 실행이나 수동 편집도 다음 실행에서 바로잡힙니다. 하나의 WAF 규칙으로 차단하는 Shieldon 전용 목록을 만들어 두세요. 각 제공업체의 설정 방법, 설정 키(아래 `cloudflare_*` 외에 `aws_*`, `google_*`, `azure_*`), 부여할 최소 권한과 한도는 [엣지 방화벽](edge-firewalls.md)에서, 설계는 [EDGE.md](../../3.x/design/EDGE.md)에서 설명합니다. 별도의 클라우드 SDK는 필요하지 않습니다. 프런트 컨트롤러와 동일한 `$config` 및 `$rules`를 사용해 cron으로 예를 들어 5분마다 실행하세요.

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

- 수동 차단, 영구 차단으로 전환된 차단, 만료 기간 없이 단계가 요청한 차단(`DesiredBlocklist::pushes()`) 등 영구 차단만 엣지로 전송됩니다. CAPTCHA로 해제되는 임시 차단과 허니팟의 1일 차단처럼 만료 기간이 있는 단계의 차단은 방화벽에만 남습니다. 사설, 루프백, 문서용 및 기타 특수 목적 주소는 절대 전송되지 않으며 `neverBlock`이나 `allowed`에 포함된 주소도 전송되지 않습니다. 신뢰할 수 있는 크롤러도 목록에서 제외하려면 `isTrustedBot: $trustedBotRule->isVerified(...)`를 전달하세요.
- `run()`은 절대 예외를 던지지 않습니다. 각 제공업체의 결과 객체가 무엇이 변경되었는지, 실패한 경우 자격 증명을 가린 상태로 왜 실패했는지 알려 줍니다. 이 작업은 요청 처리 경로에서 전혀 실행되지 않으므로 엣지 서비스에 장애가 나도 사이트가 느려지지 않습니다.
- 하나의 목록에 대해서는 한 번에 하나의 동기화만 실행하세요.

### 엣지 뒤의 실제 클라이언트 IP

엣지 뒤에서 운영할 때는 위의 신뢰할 수 있는 프록시 설정 대신 `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])`(또는 `Aws`, `Google`, `Azure`)로 방문자 객체를 생성하세요. 이 메서드는 연결이 해당 엣지의 게시된 IP 대역 또는 지정한 `proxies`에서 온 경우에만 엣지의 클라이언트 IP 헤더를 읽습니다. 각 프리셋의 헤더와 대역은 [엣지 방화벽](edge-firewalls.md)을 참고하세요. 대역 목록은 Shieldon에 기본 포함되어 있으며, 더 최신 대역을 쓰려면 `ranges` 인수로 `EdgeRanges::load($edge, $directory)`를 전달해 갱신된 파일을 읽게 하세요. `EdgeRanges::write()`는 파일을 원자적으로 기록하며, Laravel이 설치되어 있다면 `php artisan shieldon:edge-ranges --path=<dir>`로도 기록할 수 있습니다. 대역 파일은 서버별로 보관되므로 각 서버에서 갱신하거나 공유 스토리지에 두세요([여러 서버에서 실행하기](several-servers.md) 참고).

## WordPress

다른 플러그인이나 테마보다 먼저 실행되도록 must-use 플러그인(`wp-content/mu-plugins/shieldon.php`)에서 위 코드를 실행하세요. `DB_HOST`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`로 `PDO` 연결을 만들고 테이블 접두사로 `$wpdb->prefix.'shieldon_'`을 전달하며, 플러그인 활성화 시 테이블을 생성하세요. 자체 로그인이 챌린지를 받지 않게 하려면 `wp-admin`과 `wp-cron.php`는 제외하는 것이 좋습니다. 차단 시 사이트 스타일에 맞는 페이지를 보여 주려면 `exit` 대신 상태 코드와 함께 `wp_die()`를 사용하세요. 알림을 보낼 때는 `AlertComposer`에 사이트 이름, 시간대, 번역을 전달합니다. WordPress는 사이트 이름을 HTML 이스케이프된 문자열("Terry&#039;s Blog")로 저장하고 알림은 일반 텍스트이므로 먼저 디코딩해야 합니다. 또한 방화벽은 `init` 이전에 실행되는데, WordPress 6.7 이상에서는 `init` 전에 번역을 불러오면 경고가 발생하고 아직 번역이 준비되지 않았을 수도 있으므로, 알림이 작성될 때만 호출되는 클로저로 번역을 전달해 `init` 실행 전까지는 영어를 유지하도록 하세요.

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

요청을 검사하는 도중에 방화벽이 생성한 차단은 `init` 이전에 일어나므로 알림이 영어로 전송되며, 관리자 화면에서 수동으로 차단하거나 WP-Cron에서 전송하는 요약 알림은 번역된 문구로 전송됩니다.

### WP-Cron으로 알림 요약 보내기

알림 제한 구간보다 길지 않은 사용자 정의 주기의 WP-Cron 이벤트에서 `$alerts->flush()`를 호출하세요. 이때 `$alerts`는 페이지 요청과 동일한 코드(같은 저장소, `window`, `scope`, `kinds`)로 구성해야 합니다. WP-Cron은 페이지 조회 시 실행되므로 방문이 적은 사이트에서는 요약이 늦게 갈 수 있으며, 요약이 제한의 `lookback`(기본 1시간)보다 오래 대기하면 버려집니다. 사이트에 그만큼 오랫동안 방문이 없을 수 있다면 `lookback`을 늘리거나 시스템의 cron으로 `wp-cron.php`를 실행하세요.

## 참고

- [동작 방식](how-it-works.md): 단계와 판정.
- [확장하기](extending.md): 직접 만드는 검사 단계.
- [여러 서버에서 실행하기](several-servers.md)
