<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\DiscordWebhookSender;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Core\Alerts\TelegramBotSender;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Laravel\Facades\Shieldon;
use Shieldon\Laravel\Jobs\SendAlertSummaries;
use Shieldon\Laravel\Notifications\AlertNotifier;
use Shieldon\Laravel\Notifications\AlertRoutes;
use Shieldon\Laravel\Notifications\DiscordWebhookChannel;
use Shieldon\Laravel\Notifications\FirewallAlert;
use Shieldon\Laravel\Notifications\HttpWebhookPoster;
use Shieldon\Laravel\Notifications\SlackWebhookChannel;
use Shieldon\Laravel\Notifications\TelegramBotChannel;
use Shieldon\Laravel\Support\InvalidConfig;

const ALERTS_SLACK_URL = 'https://hooks.slack.test/services/T000/B000/slacksecretpart0001';
const ALERTS_DISCORD_URL = 'https://discord.test/api/webhooks/123/discordsecretpart0001';
const ALERTS_TELEGRAM_TOKEN = '123456:telegramSecretPart0001';

function webhookRoutes(): array
{
    return [
        'slack' => ALERTS_SLACK_URL,
        'discord' => ALERTS_DISCORD_URL,
        'telegram' => ['token' => ALERTS_TELEGRAM_TOKEN, 'chat_id' => '-1001', 'api_base' => 'https://telegram.test'],
    ];
}

function failingCounters(): CounterStore
{
    return new class implements CounterStore
    {
        public function increment(string $key, int $ttl): int
        {
            throw new RuntimeException('the cache is down');
        }

        public function get(string $key): int
        {
            throw new RuntimeException('the cache is down');
        }

        public function forget(string $key): void {}

        public function touch(string $pool, string $member, int $ttl): int
        {
            return 1;
        }

        public function forgetPool(string $pool): void {}
    };
}

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('app.name', 'Shop');
    config()->set('app.url', 'https://shop.test');
    config()->set('shieldon.notifications.events', ['ban_escalated', 'temporary_ban', 'manual_ban']);
    config()->set('shieldon.notifications.routes', ['mail' => 'ops@example.com']);
});

afterEach(function () {
    Carbon::setTestNow();
});

/** @return list<FirewallAlert> */
function sentAlerts(): array
{
    $sent = [];
    Notification::assertSentOnDemand(FirewallAlert::class, function (FirewallAlert $alert) use (&$sent) {
        $sent[] = $alert;

        return true;
    });

    return $sent;
}

it('sends one alert per kind and window, then queues the summary for the end of the window', function () {
    Notification::fake();
    Queue::fake();
    config()->set('queue.default', 'database');

    Shieldon::ban('192.0.2.1');
    Shieldon::ban('192.0.2.2');
    Shieldon::ban('192.0.2.3');

    Notification::assertSentOnDemandTimes(FirewallAlert::class, 1);
    // The window of 600 seconds ends at 1_700_000_400; one job for it, however many bans.
    Queue::assertPushed(SendAlertSummaries::class, 1);
    Queue::assertPushed(SendAlertSummaries::class, fn (SendAlertSummaries $job) => $job->delay === 400 + AlertNotifier::SUMMARY_DELAY);

    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_401));
    $job = new SendAlertSummaries(405);
    $job->handle(app(AlertNotifier::class));
    $job->handle(app(AlertNotifier::class)); // claimed once

    $sent = sentAlerts();

    expect($sent)->toHaveCount(2)
        ->and($sent[1]->kind)->toBe('summary.manual_ban')
        ->and($sent[1]->ip)->toBe('')
        ->and($sent[1]->subject)->toBe('Shop: 2 more manual bans during this period')
        ->and($sent[1]->details)->toBe([
            'From' => '2023-11-14 22:10:00 UTC',
            'Until' => '2023-11-14 22:20:00 UTC',
            'Site' => 'Shop (https://shop.test)',
        ]);
});

it('sends the summary before the first alert of a later window when no job did', function () {
    Notification::fake();
    Queue::fake();

    Shieldon::ban('192.0.2.1');
    Shieldon::ban('192.0.2.2');
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_600));
    Shieldon::ban('192.0.2.3');

    expect(array_map(fn (FirewallAlert $alert) => $alert->kind.' '.$alert->ip, sentAlerts()))
        ->toBe(['manual_ban 192.0.2.1', 'summary.manual_ban ', 'manual_ban 192.0.2.3']);
});

it('queues no summary job on a sync connection, which would run it before the window ends', function () {
    Notification::fake();
    Queue::fake();
    config()->set('queue.default', 'database');
    config()->set('shieldon.notifications.queue.connection', 'sync');

    Shieldon::ban('192.0.2.1');
    Shieldon::ban('192.0.2.2');
    Queue::assertNothingPushed();

    // The next ban of the kind brings the summary.
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_600));
    Shieldon::ban('192.0.2.3');

    expect(array_map(fn (FirewallAlert $alert) => $alert->kind.' '.$alert->ip, sentAlerts()))
        ->toBe(['manual_ban 192.0.2.1', 'summary.manual_ban ', 'manual_ban 192.0.2.3']);
});

it('throttles each kind on its own', function () {
    Notification::fake();
    Queue::fake();
    Route::middleware('shieldon')->get('/page', fn () => 'page');
    config()->set('shieldon.stages', [RuleListRule::class, FrequencyFilter::class]);
    config()->set('shieldon.filters.frequency', ['per_second' => null, 'per_minute' => 1, 'per_hour' => null, 'per_day' => null]);

    $this->get('/page')->assertOk();
    $this->get('/page')->assertForbidden(); // a temporary ban
    Shieldon::ban('192.0.2.1');
    Shieldon::ban('192.0.2.2', 600); // a manual ban too, held back

    expect(array_map(fn (FirewallAlert $alert) => $alert->kind.' '.$alert->ip, sentAlerts()))->toBe(['temporary_ban 127.0.0.1', 'manual_ban 192.0.2.1']);
});

it('sends every alert with the throttle off', function (?int $window) {
    Notification::fake();
    Queue::fake();
    config()->set('shieldon.notifications.throttle.window', $window);

    Shieldon::ban('192.0.2.1');
    Shieldon::ban('192.0.2.2');
    app(AlertNotifier::class)->flush();

    Notification::assertSentOnDemandTimes(FirewallAlert::class, 2);
    Queue::assertNothingPushed();
})->with(['null' => [null], '0' => [0]]);

it('takes an empty throttle window, as an environment variable set to nothing gives, as the default', function () {
    config()->set('shieldon.notifications.throttle.window', '');

    expect(app(AlertNotifier::class)->throttle()?->window)->toBe(600);
});

it('flushes nothing without routes', function () {
    Notification::fake();
    config()->set('shieldon.notifications.routes', ['mail' => null]);

    app(AlertNotifier::class)->flush();

    Notification::assertNothingSent();
});

it('sends nothing, and reports it, when the throttle cannot count', function () {
    Notification::fake();
    Exceptions::fake();
    app()->instance(CounterStore::class, failingCounters());

    Shieldon::ban('192.0.2.1');

    Exceptions::assertReported(fn (RuntimeException $e) => $e->getMessage() === 'the cache is down');
    Notification::assertNothingSent();
    expect(Shieldon::rule('192.0.2.1'))->not->toBeNull();
});

it('reports a throttle window out of range, naming the setting', function () {
    Notification::fake();
    Exceptions::fake();
    config()->set('shieldon.notifications.throttle.window', -1);

    Shieldon::ban('192.0.2.1');

    Exceptions::assertReported(fn (InvalidConfig $e) => str_starts_with($e->getMessage(), 'shieldon.notifications.throttle: The alert window must last at least one second'));
    Notification::assertNothingSent();
});

it('writes the summaries in the configured locale, or the app\'s', function (?string $locale, string $subject) {
    Notification::fake();
    Queue::fake();
    config()->set('shieldon.notifications.locale', $locale);
    app()->setLocale('ja');

    Shieldon::ban('192.0.2.1');
    Shieldon::ban('192.0.2.2');
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_600));
    app(AlertNotifier::class)->flush();

    expect(sentAlerts()[1]->subject)->toBe($subject);
})->with([
    'the app\'s locale' => [null, 'Shop：この期間に、ほかに 1 件の管理者によるブロックがありました'],
    'a locale of its own' => ['zh_TW', 'Shop：這段期間另有 1 次管理員封鎖'],
]);

it('words a summary in the plural form its language has for the count', function (string $locale, int $bans, string $subject) {
    Notification::fake();
    Queue::fake();
    config()->set('shieldon.notifications.locale', $locale);
    app('translator')->addLines(['notifications.summary.manual_ban' => match ($locale) {
        'ru' => ':app: ещё :count блокировка|:app: ещё :count блокировки|:app: ещё :count блокировок',
        'ar' => ':app: لا حظر|:app: حظر واحد|:app: حظران|:app: :count حالات حظر|:app: :count حالة حظر|:app: :count حالة حظر',
    }], $locale, 'shieldon');

    for ($i = 0; $i <= $bans; $i++) {
        Shieldon::ban('192.0.2.'.($i + 1));
    }

    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_600));
    app(AlertNotifier::class)->flush();

    expect(sentAlerts()[1]->subject)->toBe($subject);
})->with([
    'Russian, 1' => ['ru', 1, 'Shop: ещё 1 блокировка'],
    'Russian, 3' => ['ru', 3, 'Shop: ещё 3 блокировки'],
    'Russian, 5' => ['ru', 5, 'Shop: ещё 5 блокировок'],
    'Arabic, 2' => ['ar', 2, 'Shop: حظران'],
    'Arabic, 3' => ['ar', 3, 'Shop: 3 حالات حظر'],
    'Arabic, 11' => ['ar', 11, 'Shop: 11 حالة حظر'],
]);

it('words a summary by English\'s plural rule where its message is English', function (string $fallback) {
    Notification::fake();
    Queue::fake();
    // No Thai translation, whose rule has one form: the English message,
    // from the fallback locale or from Core, keeps English's rule.
    config()->set('shieldon.notifications.locale', 'th');
    app('translator')->setFallback($fallback);

    Shieldon::ban('192.0.2.1');
    Shieldon::ban('192.0.2.2');
    Shieldon::ban('192.0.2.3');
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_600));
    app(AlertNotifier::class)->flush();

    expect(sentAlerts()[1]->subject)->toBe('Shop: 2 more manual bans during this period');
})->with([
    'the fallback locale\'s' => 'en',
    'Core\'s' => 'th',
]);

it('keeps webhook secrets out of the queued notification', function () {
    Notification::fake();
    config()->set('shieldon.notifications.routes', ['mail' => 'ops@example.com'] + webhookRoutes());

    Shieldon::ban('192.0.2.1');

    Notification::assertSentOnDemand(FirewallAlert::class, function (FirewallAlert $alert, array $channels, AnonymousNotifiable $notifiable) {
        $queued = serialize($notifiable).serialize($alert);

        return $notifiable->routes === [
            'mail' => 'ops@example.com',
            'slack' => AlertRoutes::CONFIGURED,
            'discord' => AlertRoutes::CONFIGURED,
            'telegram' => AlertRoutes::CONFIGURED,
        ]
            && $channels === ['mail', SlackWebhookChannel::class, DiscordWebhookChannel::class, TelegramBotChannel::class]
            && ! str_contains($queued, 'secretpart')
            && ! str_contains($queued, 'SecretPart');
    });
});

it('posts Core\'s payloads to every webhook through the queue, reading the secrets when it sends', function () {
    Notification::swap(new ChannelManager($this->app));
    config()->set('queue.default', 'sync');
    config()->set('shieldon.notifications.routes', webhookRoutes());
    Http::fake(['*' => Http::response(['ok' => true])]);

    Shieldon::ban('192.0.2.1');

    $requests = Http::recorded()->map(fn (array $pair) => $pair[0]);
    $urls = $requests->map(fn (HttpRequest $request) => $request->url())->all();
    $expected = new Alert(AlertKind::ManualBan, 'Shop: 192.0.2.1 was banned by an administrator', 'An administrator banned this address.', [], '192.0.2.1');

    expect($urls)->toBe([ALERTS_SLACK_URL, ALERTS_DISCORD_URL, 'https://telegram.test/bot'.ALERTS_TELEGRAM_TOKEN.'/sendMessage'])
        ->and($requests[0]['blocks'][0]['text']['text'])->toBe($expected->subject)
        ->and($requests[1]['content'])->toStartWith(DiscordWebhookSender::payload($expected)['content'])
        ->and($requests[1]['allowed_mentions'])->toBe(['parse' => []])
        ->and($requests[2]['chat_id'])->toBe('-1001')
        ->and($requests[2]['text'])->toStartWith(TelegramBotSender::payload($expected, '-1001')['text'])
        ->and($requests[2]['text'])->toContain('Site: Shop (https://shop.test)');
});

it('lets a webhook channel take its route directly, outside Shieldon\'s listener', function () {
    Http::fake(['*' => Http::response()]);
    $alert = new FirewallAlert('manual_ban', '192.0.2.1', 'Subject', 'Intro', []);

    app(DiscordWebhookChannel::class)->send((new AnonymousNotifiable)->route('discord', ALERTS_DISCORD_URL), $alert);
    app(TelegramBotChannel::class)->send((new AnonymousNotifiable)->route('telegram', ['token' => ALERTS_TELEGRAM_TOKEN, 'chat_id' => '@shieldon_ops']), $alert);

    Http::assertSentCount(2);
    Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://api.telegram.org/bot'.ALERTS_TELEGRAM_TOKEN.'/sendMessage');
});

it('fails a webhook channel whose route is missing, malformed or refused, without its secret', function (mixed $route, string $message) {
    Http::fake(['*' => Http::response(['ok' => false, 'description' => 'Unauthorized: '.ALERTS_TELEGRAM_TOKEN], 401)]);
    config()->set('shieldon.notifications.routes.telegram', $route);
    $alert = new FirewallAlert('manual_ban', '192.0.2.1', 'Subject', 'Intro', []);

    try {
        app(TelegramBotChannel::class)->send((new AnonymousNotifiable)->route('telegram', AlertRoutes::CONFIGURED), $alert);
        $this->fail('The channel should have thrown.');
    } catch (InvalidAlertSetting|AlertFailed $e) {
        expect($e->getMessage())->toBe($message)->not->toContain('SecretPart');
    }
})->with([
    'missing' => [null, 'The telegram route of shieldon.notifications is not set.'],
    'one half' => [['token' => ALERTS_TELEGRAM_TOKEN], 'The Telegram channel needs both telegram_bot_token and telegram_chat_id.'],
    'not an array' => ['123:abc', 'shieldon.notifications.routes.telegram must be an array with "token" and "chat_id".'],
    'a bad token' => [['token' => 'nope', 'chat_id' => '1'], 'The Telegram bot token must look like "123456:ABC-DEF...".'],
    'refused' => [['token' => ALERTS_TELEGRAM_TOKEN, 'chat_id' => '1'], 'Telegram answered with HTTP 401: Unauthorized: 123456:[redacted]'],
]);

it('finds the routes that are set, as unset environment variables leave them', function () {
    expect(AlertRoutes::configured([
        'mail' => '',
        'slack' => null,
        'discord' => '  ',
        'telegram' => ['token' => null, 'chat_id' => '', 'api_base' => 'https://telegram.test'],
        'database' => [],
        0 => 'numbered',
        'custom' => ['to' => [null, 'x']],
    ]))->toBe(['custom' => ['to' => [null, 'x']]]);
});

it('maps the webhook routes to Core\'s settings, refusing a wrong type', function (array $routes, string $key) {
    try {
        AlertRoutes::settings($routes);
        $this->fail('settings() should have thrown.');
    } catch (InvalidAlertSetting $e) {
        expect($e->key)->toBe($key)->and($e->getMessage())->toBe(AlertRoutes::CONFIG_KEYS[$key].' must be a string.');
    }
})->with([
    'slack' => [['slack' => ['x']], 'slack_webhook_url'],
    'discord' => [['discord' => 1], 'discord_webhook_url'],
    'telegram chat' => [['telegram' => ['token' => 'a', 'chat_id' => -100.5]], 'telegram_chat_id'],
]);

it('takes a Telegram chat id written as a number', function () {
    expect(AlertRoutes::settings(['telegram' => ['token' => 'a', 'chat_id' => -1001234567890]])['telegram_chat_id'])->toBe('-1001234567890');
});

it('maps every webhook route to Core\'s settings and leaves the others out', function () {
    expect(AlertRoutes::settings(webhookRoutes() + ['mail' => 'ops@example.com']))->toBe([
        'slack_webhook_url' => ALERTS_SLACK_URL,
        'discord_webhook_url' => ALERTS_DISCORD_URL,
        'telegram_bot_token' => ALERTS_TELEGRAM_TOKEN,
        'telegram_chat_id' => '-1001',
        'telegram_api_base' => 'https://telegram.test',
    ]);
});

it('describes a failure safely, with the configuration key at fault', function (Throwable $e, string $text) {
    expect(AlertRoutes::describe($e))->toBe($text);
})->with([
    'a sender\'s setting' => [new InvalidAlertSetting('The Slack webhook URL must be an https URL.', 'slack_webhook_url'), 'The Slack webhook URL must be an https URL. (shieldon.notifications.routes.slack)'],
    'already named' => [new InvalidAlertSetting('shieldon.notifications.routes.slack must be a string.', 'slack_webhook_url'), 'shieldon.notifications.routes.slack must be a string.'],
    'no key' => [new InvalidAlertSetting('Bad name.'), 'Bad name.'],
    'another key' => [new InvalidAlertSetting('Bad window.', 'window'), 'Bad window.'],
    'anything else' => [new RuntimeException('https://hooks.slack.test/secret'), 'RuntimeException'],
]);

it('turns Core\'s alerts into notifications and back', function () {
    $ban = FirewallAlert::fromAlert(new Alert(AlertKind::ManualBan, 'S', 'I', ['IP address' => '192.0.2.1'], '192.0.2.1'), connection: 'redis', queue: 'alerts');
    $test = FirewallAlert::fromAlert(new Alert(null, 'S', 'I'));
    $summary = FirewallAlert::fromAlert(new Alert(AlertKind::TemporaryBan, 'S', 'I'), FirewallAlert::SUMMARY.'temporary_ban');

    expect([$ban->kind, $ban->ip, $ban->connection, $ban->queue])->toBe(['manual_ban', '192.0.2.1', 'redis', 'alerts'])
        ->and([$test->kind, $test->ip])->toBe([FirewallAlert::TEST, ''])
        ->and($test->toAlert()->kind)->toBeNull()
        ->and($test->toAlert()->ip)->toBeNull()
        ->and($summary->toAlert()->kind)->toBe(AlertKind::TemporaryBan)
        ->and($ban->toAlert())->toEqual(new Alert(AlertKind::ManualBan, 'S', 'I', ['IP address' => '192.0.2.1'], '192.0.2.1'));
});

it('posts JSON without following redirects, and turns every failure into an AlertFailed without the URL', function (Closure $fake, array $payload, string $message) {
    Http::fake(['*' => $fake]);

    try {
        (new HttpWebhookPoster(app(HttpFactory::class), 2))->post('Slack', ALERTS_SLACK_URL, $payload);
        $this->fail('post() should have thrown.');
    } catch (AlertFailed $e) {
        expect($e->getMessage())->toBe($message)->and($e->channel)->toBe('Slack');
    }
})->with([
    'a refusal' => [fn () => fn () => Http::response('invalid_token', 403), ['text' => 'x'], 'Slack answered with HTTP 403: invalid_token'],
    'a redirect' => [fn () => fn () => Http::response('', 302, ['Location' => 'https://elsewhere.test/']), ['text' => 'x'], 'Slack answered with HTTP 302.'],
    'a network error' => [fn () => fn () => throw new ConnectionException('cURL error 6 for '.ALERTS_SLACK_URL), ['text' => 'x'], 'Slack could not be reached (network error).'],
    'another error' => [fn () => fn () => throw new LogicException(ALERTS_SLACK_URL), ['text' => 'x'], 'Slack could not be reached (LogicException).'],
    'an anonymous error' => [fn () => fn () => throw new class('x') extends RuntimeException {}, ['text' => 'x'], 'Slack could not be reached.'],
    'a payload JSON cannot hold' => [fn () => fn () => Http::response(), ['n' => INF], 'Slack: the request could not be built; check the webhook URL or token.'],
]);

it('posts the payload as JSON and succeeds on a 2xx answer', function () {
    Http::fake(['*' => Http::response('ok')]);

    (new HttpWebhookPoster(app(HttpFactory::class)))->post('Slack', ALERTS_SLACK_URL, ['text' => "caf\xC3\xA9 \xFF"]);

    Http::assertSent(fn (HttpRequest $request) => $request->isJson()
        && $request->body() === '{"text":"café �"}'
        && $request->hasHeader('Accept', 'application/json'));
});

it('sends a test alert to every route and says how each went', function () {
    config()->set('mail.default', 'array');
    config()->set('shieldon.notifications.routes', ['mail' => 'ops@example.com'] + webhookRoutes());
    Http::fake(['*' => Http::response(['ok' => true])]);

    $this->artisan('shieldon:alert-test')
        ->expectsOutputToContain('mail')
        ->expectsOutputToContain('telegram')
        ->doesntExpectOutputToContain('FAIL')
        ->assertSuccessful();

    $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();

    expect($messages)->toHaveCount(1)
        ->and($messages[0]->getOriginalMessage()->getSubject())->toBe('Shop: test alert');
    Http::assertSentCount(3);
    Http::assertSent(fn (HttpRequest $request) => str_contains($request->url(), 'telegram') && str_starts_with($request['text'], "Shop: test alert\nShieldon alerts reach this channel."));
});

it('reports each route that fails, with what the service said but never the secret', function () {
    Exceptions::fake();
    config()->set('shieldon.notifications.routes', [
        'slack' => ALERTS_SLACK_URL,
        'discord' => 'http://discord.test/api/webhooks/1/discordsecretpart0001',
        'telegram' => ['token' => ALERTS_TELEGRAM_TOKEN, 'chat_id' => '-1001'],
        'nowhere' => 'x',
    ]);
    Http::fake([
        'hooks.slack.test/*' => Http::response('ok'),
        'api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Bad Request: chat not found'], 400),
    ]);

    $this->artisan('shieldon:alert-test')
        ->expectsOutputToContain('SENT')
        ->expectsOutputToContain('The Discord webhook URL must be an https URL. (shieldon.notifications.routes.discord)')
        ->expectsOutputToContain('Telegram answered with HTTP 400: Bad Request: chat not found')
        ->expectsOutputToContain('InvalidArgumentException, see the application log')
        ->doesntExpectOutputToContain('secretpart')
        ->doesntExpectOutputToContain('SecretPart')
        ->assertFailed();

    // Only the exception Core does not vouch for goes to the log, in full.
    Exceptions::assertReported(fn (InvalidArgumentException $e) => str_contains($e->getMessage(), 'nowhere'));
    Exceptions::assertNotReported(AlertFailed::class);
});

it('says when there is no route to test', function () {
    config()->set('shieldon.notifications.routes', ['mail' => null, 'telegram' => ['token' => null, 'chat_id' => null]]);

    $this->artisan('shieldon:alert-test')->expectsOutputToContain('No route is set')->assertFailed();
});

it('fails the test on a throttle setting every real alert would fail on', function () {
    Http::fake();
    config()->set('shieldon.notifications.routes', webhookRoutes());
    config()->set('shieldon.notifications.throttle.window', -1);

    $this->artisan('shieldon:alert-test')
        ->expectsOutputToContain('shieldon.notifications.throttle: The alert window must last at least one second')
        ->assertFailed();
    Http::assertNothingSent();
});

it('refuses to test with a notification class that is not a FirewallAlert', function () {
    config()->set('shieldon.notifications.notification', stdClass::class);

    $this->artisan('shieldon:alert-test')->expectsOutputToContain('shieldon.notifications.notification must be')->assertFailed();
});
