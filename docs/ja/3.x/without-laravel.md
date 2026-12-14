# Laravel を使わない場合

[すべてのドキュメント](README.md)

`Shieldon\Core` は PHP と PSR インターフェースのみを必要とするため、WordPress や任意の PHP アプリケーションでも動作します。ステージ、ストア、`Firewall` を自分で組み立て、返された判定結果に応じて処理を行います。このページでは、素の PHP のフロントコントローラーから始め、ハニーポット、スキャナープローブ、ブロックアラート、エッジファイアウォール同期、エッジ配下での実クライアント IP 取得を追加し、最後に WordPress 向けの注意点を説明します。

- [フロントコントローラー](#フロントコントローラー)
- [ハニーポット](#ハニーポット)
- [スキャナープローブ](#スキャナープローブ)
- [アラート](#アラート)
- [エッジファイアウォール](#エッジファイアウォール)
- [WordPress](#wordpress)

## フロントコントローラー

SQLite にストアを置く素の PHP フロントコントローラーの例です。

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

### 補足

- PDO ストアは MySQL、MariaDB、PostgreSQL、SQLite に対応しています。PDO 接続はエラー時に例外を投げる設定である必要があります（PHP 8 以降のデフォルト）。テーブル接頭辞は `Database` の第 2 引数で指定します（デフォルトは `shieldon_`）。
- PSR-16 キャッシュを使う場合は、カウンター用に `SimpleCacheCounterStore` を代わりに利用できます。`VisitorFactory::fromServerRequest()` は PSR-7 リクエストから訪問者を構築し、`Psr18FormPoster` は任意の PSR-18 クライアント経由で reCAPTCHA や Turnstile を検証できるようにします。
- ブロックした訪問者のログ記録やアラート送信を行うには、`Firewall` と各アクションに PSR-14 イベントディスパッチャーを渡してください（[アラート](#アラート)を参照）。プラットフォームにディスパッチャーがない場合は、`Shieldon\Core\Dispatch\EventDispatcher` を最小実装として使えます。`Shieldon\Core\Storage` のストアにはログ用の `PdoLogRepository` もあります。
- `PruneExpired`（期限切れルールと古いログ）および `PdoCounterStore::prune()`（期限切れカウンター）は、リクエスト処理中に実行せず、1 台のサーバーから定期実行するようスケジュールしてください。
- 複数サーバーで運用する場合は、データベースとカウンターストアを共有してください。[複数サーバーでの運用](several-servers.md)を参照してください。
- 判定のチェックには `$verdict->isAllowed()` を使ってください。理由は[拡張](extending.md)を参照してください。
- JavaScript Cookie フィルターを使う場合は、ページの `<head>` 内に `$cookieFilter->script($nonce)` を出力してください。[JavaScript Cookie](javascript-cookie.md) を参照してください。

## ハニーポット

`TrapGenerator` でトラップファイルを一度作成して `TrapFile` で保存し、IP ルールと保存済みルールの後ろに `HoneypotRule` をパイプラインへ追加し、ステージが要求したブロックを保存できるよう `Firewall` に `RequestedBans` を渡します（最後の引数なので名前付き引数を使います）。ルーターが各トラップのパスを（HTTP メソッドを問わず）ファイアウォールへ渡すようにし、ビルド処理でスクリプトに各パスを埋め込んでください（`TrapFile::load()?->traps` は `path` が URL を表す `Trap` オブジェクトの配列です。ファイルがないか利用できない場合は `null` になります）。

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

独自のステージからも同じ方法でブロックを要求できます。`Verdict::deny($reason, ban: BanRequest::for(3600))`（または `BanRequest::forGood()`）を返し、訪問者を通過させるステージより上に配置されたときに順序チェックが警告できるよう `bans: true` を設定して説明を定義してください。`BanRequest::for(3600)->waitingFor(3, 600)` は 600 秒以内にそのアドレスから 3 回目の該当リクエストがあったときにブロックします。`RequestedBans` は渡されたカウンターストアで回数を数え、カウンターストアが渡されていない場合は 1 回目でブロックします。

## スキャナープローブ

`DefaultCatalogue::groups()` は、デフォルトでオフのグループ（`php_files`）を除いた同梱カタログを返します。代わりに除外したいグループ名を渡すことも、独自のグループを追加することもできます。`ProbeRule` は到達したリクエストのみを検査するため、すべてのリクエストでファイアウォールを実行するか、少なくともルーターが 404 を返すリクエストでは実行してください。アプリのルートをパターンより優先させたい場合は `AppRoutes`（訪問者のパスに応答するルート、または `null` を返す 1 つのメソッドを持ちます）を渡します。`StaticAppRoutes` はパターンとして記述されたパスのリストを受け取ります。アプリ自身のパスはそこに置き、それ以外のパス（Web サーバーが直接配信するページや維持している古いリンクなど）にはカタログの `exceptions` を使ってください。どちらを使ってもリクエストは通過します。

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


## アラート

Core は任意の PSR-18 HTTP クライアント（たとえば PSR-17 ファクトリーも同梱されている `composer require guzzlehttp/guzzle` や、`symfony/http-client` + `nyholm/psr7`）を通じて、Slack または Discord の Webhook や Telegram チャットへブロックアラートを送信できます。ファイアウォールのイベントに組み込んで使用します。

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

- Webhook URL と Bot トークンはシークレットであるため、Web ルートの外にある設定ファイルに保管してください。送信クラスがスローする例外やログ、`var_dump()` や `print_r()` の出力にこれらが現れることはなく、`serialize()` も送信クラスで拒否されます。送信クラスはこれらを `Shieldon\Core\Alerts\Secret` に保持しており、独自に作る送信クラスでも同様にシークレットを保持できます。
- URL、トークン、チャット ID が不正な形式（`http://` の URL、ユーザー名やパスワードを含む URL、入力ミスのあるトークンなど）の場合、送信クラスのコンストラクターは `InvalidAlertSetting`（`telegram_bot_token` などの設定名を `key` に持つ `InvalidArgumentException`）をスローします。`AlertChannels::fromSettings()` はこれを捕捉し、該当チャンネルを除外して PHP のエラーログ（または第 3 引数の `report` クロージャー）に記録し、他のチャンネルとリクエスト処理はそのまま続行させます。空または未設定の項目は静かに除外され、Telegram で 2 つの設定のうち片方しかない場合はエラーとして報告されます。その他のキーは無視されるため設定配列を丸ごと渡すことができ、`telegram_api_base` を使えば独自の Bot API サーバーやプロキシへ Telegram 送信先を向けられます。独自チャンネル用には `AlertChannels::build()` がチャンネル名ごとにクロージャーを受け取り、同様に例外を捕捉します。チャンネル名は空文字、数値、または `@` 始まりにできません。該当するチャンネルも同様に `build()` によって除外されます。
- `AlertComposer`（未知のタイムゾーン）、`AlertThrottle`（1 未満の `window` や `lookback`、1000 を超える `lookback`、`window` × `lookback + 1` が 366 日を超える場合、不正な `scope`）、`SendBanAlerts`（未知の種別）も、タイプミスが静かにデフォルト値へ置き換わらないよう意図的に `InvalidAlertSetting` をスローします。これらはリクエストごとに構築するため、そこに不正な値があるとすべてのリクエストが失敗します。上記のように定数を渡すか、ユーザー設定から値を取る場合は事前に検証する、または `try` 内で構築してデフォルト値へフォールバックしてください。
- `kinds` のデフォルトは 2.x と同様に永久ブロックのみ（`BanEscalated`）です。`AlertKind` のケースまたはその値（`config/shieldon.php` で使われる `'ban_escalated'`、`'temporary_ban'`、`'manual_ban'`、`'honeypot_ban'`、`'probe_ban'`、`'stage_ban'`）を受け取るため、設定ファイルに文字列として列挙できます。
- `SendBanAlerts::unthrottled($channels, kinds: [AlertKind::ManualBan])` はブロックが発生するたびにリクエストが待っている間にアラートを送信するため、ブロックが殺到するとサイトの遅延やチャンネルへの過剰通知を引き起こします。`ManualBan` 単独など、フラッドが発生し得ない種別にのみ使用してください。
- スロットリングありの場合、1 回のブロックで送信されるメッセージはチャンネルあたり最大 2 通（前のウィンドウのサマリーと、今回のアラート）になるため、原因となったリクエストの待ち時間は最悪でもおよそ `2 × チャンネル数 × クライアントのタイムアウト` です。タイムアウトは短く保つか、レスポンス送信後にアラートを送ってください（後述）。チャンネルが 1 つも設定されていない場合、アラートは何もせずストアにもアクセスしません。
- スロットリングは `CounterStore` 上でカウントするため、同じストアを共有するすべての PHP ワーカーで制限が共有されます。ウィンドウは最初のブロック時刻ではなく時計に揃えた固定区間（10:00、10:10、…）で区切られるため、境界の前後に発生した 2 つのアラートは 1 秒未満の間隔で届くことがあります。カウントはウィンドウの長さごとに保持されるため、`window` を変更すると旧来の長さで待機していたサマリーは破棄されます。1 つのストア上の 2 つのリスナーもカウントを共有するため、片方しかアラートを出さなくなります。それぞれ別の `AlertThrottle` 用に `scope: 'security'` のような固有の `scope` を与えてください。あるウィンドウのサマリーは後のウィンドウの最初のアラートと一緒に送信されます。後続のブロックがない場合でもサマリーを送るには、各ウィンドウに少なくとも 1 回、スケジュールされたジョブから `$alerts->flush()` を呼び出してください。ジョブ側の `SendBanAlerts` は共通のブートストラップファイルなどを使い、リクエスト側と同じストア、同じ `window`、`scope`、`kinds` で構築してください。カウントは `scope` と `window` をキーにしているため、異なる構成で組まれたジョブは何も検出できず、サマリーは通知なしに破棄されます。サマリーはそのために 6 ウィンドウ分（1 時間）待機します。より長く保持したい場合は `AlertThrottle` の `lookback` を設定してください。`PdoCounterStore` では 1 つのワーカーだけがウィンドウ最初のアラートと各サマリーを送信しますが、読み取ってから書き込む `SimpleCacheCounterStore` では、まれに 2 つのワーカーが両方送信したりカウントが少なく出たりすることがあります。ストアが失敗した場合は（カウントなしで送るとチャンネルが溢れるおそれがあるため）アラートを送信せず、失敗をログに記録します。
- リトライは行われません。スロットリングは送信前にカウントするため、ウィンドウ最初のアラートの送信に失敗した場合でもサマリーでは「あと N 件」とカウントされ、送信に失敗したサマリーも再送されません。失敗はログに記録され、すべてのブロックはファイアウォールのログに一覧記録されます。
- あるチャンネルが失敗しても他のチャンネルは止まらず、リクエスト処理に例外が投げ込まれることもありません。失敗は PHP のエラーログ、または渡した `report` クロージャー（`fn (Throwable $e, string $channel) => ...`）へ渡されます（スロットリング用ストアとライターはそれぞれ `@throttle` および `@writer` として報告されるため、チャンネル名を `@` で始めることはできません）。失敗時にはチャンネル名とサービスからの応答が記録されます（例：`"Shieldon could not send an alert through ops: Telegram answered with HTTP 400: Bad Request: chat not found"`）。エラーログに引用されるのは Core 自身のメッセージのみです。独自の送信クラスが出した HTTP クライアントの例外（URL が含まれる可能性がある）など、それ以外の例外ではクラス名のみが記録されます。PSR-3 ロガーを使う場合は、`$e->getMessage()` ではなく同じ安全なテキストである `Shieldon\Core\Alerts\AlertLog::describe($e)` を記録するクロージャーを渡してください：`fn (Throwable $e, string $channel) => $logger->warning('Shieldon alert failed through {channel}: {error}', ['channel' => $channel, 'error' => AlertLog::describe($e)])`。
- チャンネルの動作確認にはテストメッセージを送信します。`$channels->send((new AlertComposer)->test(new DateTimeImmutable))` は各チャンネルの失敗内容、配信できた場合は `null` を返します。
- `AlertComposer` の `url` 引数を指定すると、「Site」行にはサイトのアドレスが追加されます（`"Shop (https://shop.example)"`）が、件名には追加されません。
- アラートの文言を独自に変更したい場合は、`AlertComposer::MESSAGES` と同じキー（`subject.ban_escalated`、`intro.temporary_ban`、`reason` など）の `messages` 配列、またはアラート作成時にのみ呼ばれるその配列を返すクロージャーを `AlertComposer` に渡すか、`Shieldon\Core\Contracts\AlertWriter` を実装してください。
- メッセージはすべての送信先でプレーンテキストです。Slack にはプレーンテキストブロックとして、Discord には Markdown をエスケープして、Telegram には書式なしで送られるため、サイト名に含まれる `*` や `_` はそのまま表示されます。
- 他のサービス向けには `Shieldon\Core\Contracts\AlertSender` を実装し `AlertChannels` に追加してください。別の HTTP クライアント経由で POST したい場合は `Shieldon\Core\Contracts\WebhookPoster` を実装してください。
- `TelegramBotSender` の第 4 引数 `apiBase` には、独自の Bot API サーバーやプロキシを指定できます。プロキシの認証情報は URL ではなく HTTP クライアント側に設定してください（認証情報付きの URL は拒否されます）。
- Discord はテキストの内容に関わらず誰にもメンション通知を行いません。Telegram にはそのような切り替えがないため、サイト名や独自メッセージに `@username` が含まれていると、チャットの該当メンバーに通知が届きます。

### レスポンス送信後にアラートを送る

訪問者をチャンネルの通信で一切待たせないためには、`DeferredAlerts` でブロックイベントを保持しておき、レスポンス送信完了後にアラートを送ります。PHP-FPM 環境では `fastcgi_finish_request()` が先にレスポンスを完了させます。アラートを送り終えるまでワーカー自体は占有されるため、クライアントのタイムアウト設定は引き続き重要です。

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

シャットダウン関数は `exit` 後にも実行されるため、ファイアウォールのブロックページが先に出力されます。

## エッジファイアウォール

永久ブロックは Cloudflare IP リスト、AWS WAF IP sets、Google Cloud Armor アドレスグループ、または Azure WAF カスタムルール（Front Door または Application Gateway）へ反映できるため、該当クライアントがサーバーに届く前にエッジで遮断できます。`EdgeSync` は差分調整を行います。実行のたびにリストを読み取り、現在有効な永久ブロックと比較して差分だけを適用するため、解除または期限切れになったブロックはリストから外れ、失敗した実行や手動編集によるずれも次回実行時に修復されます。Shieldon 専用のリストを用意し、1 つの WAF ルールでブロックしてください。各プロバイダーの設定手順、設定キー（下記の `cloudflare_*` に並ぶ `aws_*`、`google_*`、`azure_*`）、付与すべき最小権限、制限事項については[エッジファイアウォール](edge-firewalls.md)を、設計については [EDGE.md](../../3.x/design/EDGE.md) を参照してください。クラウド事業者の SDK は不要です。フロントコントローラーと同じ `$config` と `$rules` を使い、たとえば 5 分ごとに cron から実行してください。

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

- 反映されるのは永久ブロックのみです。手動ブロック、エスカレートされたブロック、およびステージが有効期限なしで要求したブロック（`DesiredBlocklist::pushes()`）が対象になります。一時ブロック（CAPTCHA で解除可能）や、ハニーポットの 1 日ブロックのような期限付きのステージ要求ブロックはファイアウォール側にとどまります。プライベート、ループバック、ドキュメント用などの特殊用途アドレス、および `neverBlock` や `allowed` に含まれるアドレスは決して反映されません。また、`isTrustedBot: $trustedBotRule->isVerified(...)` を渡せば信頼されたクローラーもリストから除外できます。
- `run()` は例外をスローしません。各プロバイダーの結果に変更内容が返され、失敗時は認証情報を伏せ字にした理由が返されます。この処理はリクエスト処理経路上では一切実行されないため、エッジ側の障害でサイトが遅くなることはありません。
- リストごとに同期は同時に 1 つだけ実行してください。

### エッジ配下での実クライアント IP 取得

エッジ配下では、前述の `trustedProxies` の代わりに `VisitorFactory::forEdge(TrustedEdge::Cloudflare, proxies: [...])`（または `Aws`、`Google`、`Azure`）で訪問者を構築してください。接続元がエッジの公開 IP 範囲または列挙したプロキシからの場合のみ、エッジのヘッダーを読み取ります。各プリセットのヘッダーと IP 範囲については[エッジファイアウォール](edge-firewalls.md)を参照してください。IP 範囲は Shieldon に同梱されていますが、より新しいものを使う場合は、更新済みファイルから読み込む `EdgeRanges::load($edge, $directory)` を `ranges` に渡してください。ファイルは `EdgeRanges::write()` で（アトミックに）書き出せるほか、Laravel が手元にあれば `php artisan shieldon:edge-ranges --path=<dir>` でも書き出せます。ファイルはサーバー単位のため、各サーバーで更新するか共有ストレージに配置してください（[複数サーバーでの運用](several-servers.md)）。

## WordPress

他のプラグインやテーマより先に実行されるよう、Must-Use プラグイン（`wp-content/mu-plugins/shieldon.php`）から同じコードを実行してください。`DB_HOST`、`DB_NAME`、`DB_USER`、`DB_PASSWORD` から `PDO` 接続を作り、テーブル接頭辞として `$wpdb->prefix.'shieldon_'` を渡し、プラグイン有効化時にテーブルを作成し、管理画面のログインを絶対にチャレンジ対象にしてはいけない場合は `wp-admin` と `wp-cron.php` を対象から外してください。サイトのスタイルに合わせた画面を表示するため、`exit` の代わりにステータスコード付きで `wp_die()` を使用します。アラートにはサイト名、タイムゾーン、翻訳を `AlertComposer` に渡してください。WordPress はサイト名を HTML エスケープして保存している（`"Terry&#039;s Blog"`）一方、アラートはプレーンテキストなのでデコードが必要です。ファイアウォールは `init` より前に実行されますが、WordPress 6.7 以降はその段階での翻訳読み込みに対して警告を出し、まだ読み込めないこともあるため、翻訳はアラート作成時に呼ばれるクロージャーとして渡し、`init` が実行されるまでは英語のままにしてください。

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

リクエスト検査中にファイアウォールが行うブロックのアラートは `init` より前に発生するため英語になりますが、管理画面からの手動ブロックや WP-Cron から送信されるサマリーは翻訳されます。

### WP-Cron からのアラートサマリー送信

スロットリングウィンドウ以下の間隔のカスタムスケジュールで WP-Cron イベントから `$alerts->flush()` を呼び出してください。`$alerts` はページ表示時と同じコード（同じストア、`window`、`scope`、`kinds`）で構築します。WP-Cron はページ表示を契機に動作するため、アクセスの少ないサイトではサマリーが遅れることがあります。スロットリングの `lookback`（デフォルトで 1 時間）より長く待たされたサマリーは破棄されるため、アクセスがない期間がそれ以上続く場合は `lookback` を増やすか、システムの cron から `wp-cron.php` を実行してください。

## 関連項目

- [仕組み](how-it-works.md)：ステージと判定結果。
- [拡張](extending.md)：独自のステージ作成。
- [複数サーバーでの運用](several-servers.md)
