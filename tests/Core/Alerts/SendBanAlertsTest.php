<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Alerts\AlertChannels;
use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\AlertLog;
use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Alerts\DiscordWebhookSender;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Core\Alerts\SendBanAlerts;
use Shieldon\Core\Alerts\SlackWebhookSender;
use Shieldon\Core\Alerts\Suppressed;
use Shieldon\Core\Alerts\TelegramBotSender;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Contracts\AlertWriter;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Contracts\WebhookPoster;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Events\IpUnbanned;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Tests\Core\Fakes\RecordingSender;

function errorLogOf(Closure $run): string
{
    $log = (string) tempnam(sys_get_temp_dir(), 'shieldon');
    $previous = ini_set('error_log', $log);

    try {
        $run();
    } finally {
        ini_set('error_log', (string) $previous);
    }

    $written = (string) file_get_contents($log);
    unlink($log);

    return $written;
}

function escalated(string $ip = '192.0.2.1'): BanEscalated
{
    return new BanEscalated(new Visitor($ip), Reason::SecondlyLimit, 10, Timestamp::at(1_700_000_000));
}

function manualBan(string $ip = '192.0.2.9'): IpBanned
{
    return new IpBanned(Rule::deny($ip, Reason::ManualBan, Timestamp::at(1_700_000_000)), manual: true);
}

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_400);
    $this->sender = new RecordingSender;
    $this->failures = [];
    $this->report = function (Throwable $e, string $channel): void {
        $this->failures[] = [$channel, $e->getMessage()];
    };
});

it('sends an alert for the kinds it is told to, permanent bans by default', function () {
    $alerts = SendBanAlerts::unthrottled(new AlertChannels(['test' => $this->sender]));

    $alerts(escalated());
    $alerts(manualBan());
    $alerts(new IpUnbanned(manualBan()->rule));

    expect($this->sender->subjects())->toBe(['Shieldon: 192.0.2.1 is now banned for good']);
});

it('sends every alert without a throttle', function () {
    $alerts = SendBanAlerts::unthrottled(new AlertChannels(['test' => $this->sender]), kinds: [AlertKind::BanEscalated, AlertKind::ManualBan]);

    $alerts(escalated('192.0.2.1'));
    $alerts(escalated('192.0.2.2'));
    $alerts(manualBan());
    $alerts->flush();

    expect($this->sender->alerts)->toHaveCount(3);
});

it('holds back repeats and sends the summary with the next window\'s first alert', function () {
    $alerts = SendBanAlerts::throttled(
        new AlertChannels(['test' => $this->sender]),
        new AlertThrottle(new InMemoryCounterStore($this->clock), $this->clock),
    );

    foreach (range(1, 5) as $i) {
        $alerts(escalated('192.0.2.'.$i));
    }

    $this->clock->advance(600);
    $alerts(escalated('192.0.2.99'));

    expect($this->sender->subjects())->toBe([
        'Shieldon: 192.0.2.1 is now banned for good',
        'Shieldon: 4 more bans made permanent during this period',
        'Shieldon: 192.0.2.99 is now banned for good',
    ]);
});

it('sends a due summary when flushed', function () {
    $alerts = SendBanAlerts::throttled(
        new AlertChannels(['test' => $this->sender]),
        new AlertThrottle(new InMemoryCounterStore($this->clock), $this->clock),
    );

    $alerts(escalated('192.0.2.1'));
    $alerts(escalated('192.0.2.2'));
    $alerts->flush();
    $this->clock->advance(600);
    $alerts->flush();
    $alerts->flush();

    expect($this->sender->subjects())->toBe([
        'Shieldon: 192.0.2.1 is now banned for good',
        'Shieldon: 1 more ban made permanent during this period',
    ]);
});

it('keeps sending to the other channels when one fails, and reports the failure', function () {
    $alerts = SendBanAlerts::unthrottled(new AlertChannels([
        'slack' => new RecordingSender(AlertFailed::status('Slack', 500)),
        'test' => $this->sender,
    ]), report: $this->report);

    $alerts(escalated());

    expect($this->sender->alerts)->toHaveCount(1)
        ->and($this->failures)->toBe([['slack', 'Slack answered with HTTP 500.']]);
});

it('sends nothing and reports when the throttle\'s store fails', function () {
    $store = new class implements CounterStore
    {
        public function increment(string $key, int $ttl): int
        {
            throw new RuntimeException('store down');
        }

        public function get(string $key): int
        {
            throw new RuntimeException('store down');
        }

        public function forget(string $key): void {}

        public function touch(string $pool, string $member, int $ttl): int
        {
            return 1;
        }

        public function forgetPool(string $pool): void {}
    };

    $alerts = SendBanAlerts::throttled(new AlertChannels(['test' => $this->sender]), new AlertThrottle($store, $this->clock), report: $this->report);

    $alerts(escalated());
    $alerts->flush();

    expect($this->sender->alerts)->toBe([])
        ->and($this->failures)->toBe([['@throttle', 'store down'], ['@throttle', 'store down']]);
});

it('writes failures to the PHP error log without a reporter', function () {
    $log = errorLogOf(fn () => SendBanAlerts::unthrottled(new AlertChannels(['slack' => new RecordingSender(AlertFailed::unreachable('Slack'))]))(escalated()));

    expect($log)->toContain('Shieldon could not send an alert through slack: Slack could not be reached.');
});

it('logs a reporter that throws instead of throwing into the request', function () {
    $throwing = function (Throwable $e, string $channel): void {
        throw new RuntimeException('reporter broken: secret');
    };

    $log = errorLogOf(function () use ($throwing) {
        $alerts = SendBanAlerts::throttled(
            new AlertChannels(['slack' => new RecordingSender(AlertFailed::status('Slack', 500))]),
            new AlertThrottle(new InMemoryCounterStore($this->clock), $this->clock),
            report: $throwing,
        );

        $alerts(escalated('192.0.2.1'));
        $alerts(escalated('192.0.2.2'));
        $this->clock->advance(600);
        $alerts->flush();
    });

    expect(substr_count($log, 'Shieldon could not send an alert through slack, and the report closure failed too.'))->toBe(2)
        ->and($log)->not->toContain('secret');
});

it('reports a writer that throws and sends nothing for it', function () {
    $writer = new class implements AlertWriter
    {
        public function forBan(IpBanned|BanEscalated $event): Alert
        {
            throw new RuntimeException('no translation');
        }

        public function summary(Suppressed $suppressed): Alert
        {
            return new Alert($suppressed->kind, $suppressed->count.' more', '');
        }

        public function test(DateTimeImmutable $now): Alert
        {
            return new Alert(null, 'test', '');
        }
    };

    $alerts = SendBanAlerts::unthrottled(new AlertChannels(['test' => $this->sender]), $writer, report: $this->report);
    $alerts(escalated());

    expect($this->sender->alerts)->toBe([])
        ->and($this->failures)->toBe([['@writer', 'no translation']]);
});

it('uses the composer it is given', function () {
    SendBanAlerts::unthrottled(new AlertChannels(['test' => $this->sender]), new AlertComposer('example.com'))(escalated());

    expect($this->sender->subjects())->toBe(['example.com: 192.0.2.1 is now banned for good']);
});

it('lists itself for the events it handles', function () {
    $alerts = SendBanAlerts::unthrottled(new AlertChannels([]));

    expect($alerts->listeners())->toBe([IpBanned::class => [$alerts], BanEscalated::class => [$alerts]]);
});

it('reports how each channel went', function () {
    $failure = new RuntimeException('custom channel down');
    $channels = new AlertChannels(['ok' => $this->sender, 'broken' => new RecordingSender($failure)]);

    expect($channels->names())->toBe(['ok', 'broken'])
        ->and($channels->send((new AlertComposer)->test(Timestamp::at(0))))->toBe(['ok' => null, 'broken' => $failure]);
});

it('does nothing, and touches no store, without channels', function () {
    $counters = new InMemoryCounterStore($this->clock);
    $alerts = SendBanAlerts::throttled(AlertChannels::build([]), new AlertThrottle($counters, $this->clock));

    $alerts(escalated());
    $alerts->flush();

    expect($counters->get('shieldon:alert:default:ban_escalated:600:'.intdiv(1_700_000_400, 600)))->toBe(0);
});

it('sends one summary of every late window, then the alert, per ban', function () {
    $counters = new InMemoryCounterStore($this->clock);
    $alerts = SendBanAlerts::throttled(new AlertChannels(['test' => $this->sender]), new AlertThrottle($counters, $this->clock));

    $alerts(escalated('192.0.2.1'));
    $alerts(escalated('192.0.2.2'));
    $this->clock->advance(600);
    $counters->increment('shieldon:alert:default:ban_escalated:600:'.(intdiv(1_700_000_400, 600) + 1), 4200);
    $counters->increment('shieldon:alert:default:ban_escalated:600:'.(intdiv(1_700_000_400, 600) + 1), 4200);
    $this->clock->advance(600);
    $alerts(escalated('192.0.2.3'));

    expect($this->sender->subjects())->toBe([
        'Shieldon: 192.0.2.1 is now banned for good',
        'Shieldon: 2 more bans made permanent during this period',
        'Shieldon: 192.0.2.3 is now banned for good',
    ]);
});

it('names its throttle and its intent', function () {
    $unthrottled = SendBanAlerts::unthrottled(new AlertChannels(['test' => $this->sender]), kinds: [AlertKind::ManualBan]);

    $unthrottled(manualBan());
    $unthrottled(manualBan());
    $unthrottled(escalated());

    expect($this->sender->subjects())->toBe([
        'Shieldon: 192.0.2.9 was banned by an administrator',
        'Shieldon: 192.0.2.9 was banned by an administrator',
    ]);
});

it('logs only the class of an exception Core does not vouch for', function () {
    $leaky = new RuntimeException('cURL error 28 for https://hooks.slack.com/services/T0/B0/secret');
    $anonymous = new class('https://api.telegram.org/bot123:secret/sendMessage') extends RuntimeException {};

    $log = errorLogOf(fn () => SendBanAlerts::unthrottled(new AlertChannels([
        'custom' => new RecordingSender($leaky),
        'other' => new RecordingSender($anonymous),
    ]))(escalated()));

    expect($log)->toContain('Shieldon could not send an alert through custom: RuntimeException')
        ->and($log)->toContain('Shieldon could not send an alert through other: an exception')
        ->and($log)->not->toContain('secret')
        ->and($log)->not->toContain('hooks.slack.com');
});

it('builds the channels it can and leaves out a malformed one, without throwing', function () {
    $poster = new class implements WebhookPoster
    {
        /** @var list<string> */
        public array $channels = [];

        public function post(string $channel, string $url, array $payload): void
        {
            $this->channels[] = $channel;
        }
    };

    $factories = [
        'slack' => fn () => new SlackWebhookSender($poster, 'https://hooks.slack.com/services/T0/B0/secret'),
        'telegram' => fn () => new TelegramBotSender($poster, '123456secret', '-1001'),
        'discord' => fn () => new DiscordWebhookSender($poster, 'https://discord.com/api/webhooks/1/secret'),
    ];

    $log = errorLogOf(function () use ($factories) {
        $channels = AlertChannels::build($factories);
        SendBanAlerts::unthrottled($channels)(escalated());
        $this->channels = $channels;
    });

    expect($this->channels->names())->toBe(['slack', 'discord'])
        ->and($poster->channels)->toBe(['Slack', 'Discord'])
        ->and($log)->toContain('Shieldon could not set up the alert channel "telegram": The Telegram bot token must look like "123456:ABC-DEF...".')
        ->and($log)->not->toContain('secret');

    AlertChannels::build($factories, $this->report);

    expect($this->failures)->toBe([['telegram', 'The Telegram bot token must look like "123456:ABC-DEF...".']]);
});

it('logs a setup failure whose report closure throws', function () {
    $log = errorLogOf(fn () => AlertChannels::build(
        ['custom' => fn () => throw new RuntimeException('secret')],
        fn () => throw new RuntimeException('secret'),
    ));

    expect($log)->toContain('Shieldon could not set up the alert channel "custom", and the report closure failed too.')
        ->and($log)->not->toContain('secret');
});

it('refuses a channel name that is empty, a number or reserved', function (array $senders) {
    new AlertChannels($senders);
})->with([
    'empty' => fn () => [['' => new RecordingSender]],
    'reserved' => fn () => [['@throttle' => new RecordingSender]],
    'a list' => fn () => [[new RecordingSender]],
    'a numeric name' => fn () => [['123' => new RecordingSender]],
])->throws(InvalidAlertSetting::class, 'An alert channel\'s name must not be empty, a number or start with "@"');

it('leaves out a channel with a numeric name when it builds them, and reports it', function () {
    $channels = AlertChannels::build(['5' => fn () => new RecordingSender], $this->report);

    expect($channels->isEmpty())->toBeTrue()
        ->and($this->failures[0][0])->toBe('5')
        ->and($this->failures[0][1])->toStartWith('An alert channel\'s name must not be empty, a number or start with "@"');
});

it('leaves out a channel with a reserved name when it builds them, and reports it', function () {
    $built = false;

    $channels = AlertChannels::build([
        '@writer' => function () use (&$built): RecordingSender {
            $built = true;

            return new RecordingSender;
        },
        'test' => fn () => $this->sender,
    ], $this->report);

    expect($channels->names())->toBe(['test'])
        ->and($built)->toBeFalse()
        ->and($this->failures[0][0])->toBe('@writer')
        ->and($this->failures[0][1])->toStartWith('An alert channel\'s name must not be empty, a number or start with "@"');
});

it('builds the configured channels from settings, leaving out the empty ones quietly and reporting the bad ones', function (array $settings, array $names, array $failures) {
    $poster = new class implements WebhookPoster
    {
        /** @var list<array{string, string}> */
        public array $posts = [];

        public function post(string $channel, string $url, array $payload): void
        {
            $this->posts[] = [$channel, $url];
        }
    };

    $channels = AlertChannels::fromSettings($poster, $settings, $this->report);
    $channels->send((new AlertComposer)->test(Timestamp::at(0)));

    expect($channels->names())->toBe($names)
        ->and(array_column($poster->posts, 0))->toBe(array_map(ucfirst(...), $names))
        ->and($this->failures)->toBe($failures);

    foreach ($this->failures as [, $message]) {
        expect($message)->not->toContain('secret');
    }
})->with([
    'nothing' => [[], [], []],
    'empty and null values' => [['slack_webhook_url' => '', 'discord_webhook_url' => null, 'telegram_bot_token' => ' ', 'telegram_chat_id' => ''], [], []],
    'every channel' => [
        [
            'slack_webhook_url' => 'https://hooks.slack.com/services/T0/B0/secret',
            'discord_webhook_url' => ' https://discord.com/api/webhooks/1/secret ',
            'telegram_bot_token' => '123456:secret',
            'telegram_chat_id' => '-1001',
            'mail_to' => 'ignored@example.com',
        ],
        ['slack', 'discord', 'telegram'],
        [],
    ],
    'a malformed URL' => [
        ['slack_webhook_url' => 'http://hooks.slack.com/secret', 'discord_webhook_url' => 'https://discord.com/api/webhooks/1/secret'],
        ['discord'],
        [['slack', 'The Slack webhook URL must be an https URL.']],
    ],
    'telegram without its chat' => [
        ['telegram_bot_token' => '123456:secret'],
        [],
        [['telegram', 'The Telegram channel needs both telegram_bot_token and telegram_chat_id.']],
    ],
    'telegram without its token' => [
        ['telegram_chat_id' => '-1001', 'telegram_api_base' => 'https://tg.example.com'],
        [],
        [['telegram', 'The Telegram channel needs both telegram_bot_token and telegram_chat_id.']],
    ],
    'telegram with a malformed token' => [
        ['telegram_bot_token' => 'secret', 'telegram_chat_id' => '-1001'],
        [],
        [['telegram', 'The Telegram bot token must look like "123456:ABC-DEF...".']],
    ],
]);

it('posts to the Telegram Bot API server the settings name', function () {
    $poster = new class implements WebhookPoster
    {
        public string $url = '';

        public function post(string $channel, string $url, array $payload): void
        {
            $this->url = $url;
        }
    };

    AlertChannels::fromSettings($poster, [
        'telegram_bot_token' => '123456:ABC',
        'telegram_chat_id' => '-1001',
        'telegram_api_base' => 'https://tg.example.com/',
    ])->send((new AlertComposer)->test(Timestamp::at(0)));

    expect($poster->url)->toBe('https://tg.example.com/bot123456:ABC/sendMessage');
});

it('names the missing Telegram setting', function (array $settings, string $key) {
    $keys = [];
    $poster = new class implements WebhookPoster
    {
        public function post(string $channel, string $url, array $payload): void {}
    };

    AlertChannels::fromSettings($poster, $settings, function (Throwable $e) use (&$keys): void {
        $keys[] = $e instanceof InvalidAlertSetting ? $e->key : null;
    });

    expect($keys)->toBe([$key]);
})->with([
    'no token' => [['telegram_chat_id' => '-1001'], 'telegram_bot_token'],
    'no chat' => [['telegram_bot_token' => '123456:secret'], 'telegram_chat_id'],
]);

it('takes the kinds by their values too, once each', function () {
    $alerts = SendBanAlerts::unthrottled(new AlertChannels(['test' => $this->sender]), kinds: ['manual_ban', AlertKind::ManualBan, 'ban_escalated']);

    $alerts(manualBan());
    $alerts(escalated());

    expect($this->sender->subjects())->toBe([
        'Shieldon: 192.0.2.9 was banned by an administrator',
        'Shieldon: 192.0.2.1 is now banned for good',
    ]);
});

it('refuses an unknown kind, so a typo never silences the alerts', function (mixed $kind, string $named) {
    try {
        SendBanAlerts::unthrottled(new AlertChannels([]), kinds: [AlertKind::BanEscalated, $kind]);
        $this->fail('No InvalidAlertSetting thrown.');
    } catch (InvalidAlertSetting $e) {
        expect($e->key)->toBe('kinds')
            ->and($e->getMessage())->toBe("Unknown alert kind {$named}; use an AlertKind or one of ban_escalated, temporary_ban, manual_ban, honeypot_ban, probe_ban, stage_ban.");
    }
})->with([
    'a misspelled value' => ['manual_bans', '"manual_bans"'],
    'a number' => [1, 'int'],
]);

it('names the channel next to the service in the error log, to tell two webhooks of one service apart', function () {
    $log = errorLogOf(fn () => SendBanAlerts::unthrottled(new AlertChannels([
        'ops' => new RecordingSender(AlertFailed::status('Slack', 404)),
        'security' => new RecordingSender(AlertFailed::status('Slack', 404)),
    ]))(escalated()));

    expect($log)->toContain('Shieldon could not send an alert through ops: Slack answered with HTTP 404.')
        ->and($log)->toContain('Shieldon could not send an alert through security: Slack answered with HTTP 404.');
});

it('describes a failure safely for a logger of your own', function () {
    expect(AlertLog::describe(AlertFailed::status('Slack', 404)))->toBe('Slack answered with HTTP 404.')
        ->and(AlertLog::describe(new RuntimeException('https://hooks.slack.com/services/T0/B0/secret')))->toBe('RuntimeException');
});
