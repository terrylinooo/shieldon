<?php

declare(strict_types=1);

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\SlackWebhookSender;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Enums\Locale;
use Shieldon\Laravel\Facades\Shieldon;
use Shieldon\Laravel\Notifications\AlertNotifier;
use Shieldon\Laravel\Notifications\FirewallAlert;
use Shieldon\Laravel\Notifications\SlackWebhookChannel;
use Shieldon\Laravel\Support\InvalidConfig;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    Route::middleware('shieldon')->get('/page', fn () => 'page');
    config()->set('app.name', 'Shop');
    config()->set('shieldon.stages', [RuleListRule::class, FrequencyFilter::class]);
    config()->set('shieldon.filters.frequency', ['per_second' => null, 'per_minute' => 1, 'per_hour' => null, 'per_day' => null]);
    config()->set('shieldon.bans.escalation', ['enabled' => true, 'attempts' => 2, 'within' => 5, 'reset_after' => 1800]);
    config()->set('shieldon.notifications.routes', ['mail' => 'ops@example.com', 'slack' => null]);
    Notification::fake();
});

afterEach(function () {
    Carbon::setTestNow();
});

it('notifies when a temporary ban becomes permanent, as 2.x did', function () {
    $this->get('/page')->assertOk();
    $this->get('/page')->assertForbidden(); // banned for a while
    $this->get('/page')->assertForbidden(); // attempt 1
    $this->get('/page')->assertForbidden(); // attempt 2: escalated

    Notification::assertSentOnDemandTimes(FirewallAlert::class, 1);
    Notification::assertSentOnDemand(FirewallAlert::class, function (FirewallAlert $alert, array $channels, AnonymousNotifiable $notifiable) {
        $mail = $alert->toMail($notifiable);

        return $alert->kind === AlertKind::BanEscalated->value
            && $channels === ['mail']
            && $notifiable->routes === ['mail' => 'ops@example.com']
            && $mail->subject === 'Shop: 127.0.0.1 is now banned for good'
            && in_array('Reason: minutely_limit', $mail->introLines, true)
            && in_array('Requests in a row: 2', $mail->introLines, true);
    });
});

it('says nothing about temporary and manual bans by default', function () {
    $this->get('/page');
    $this->get('/page')->assertForbidden();
    Shieldon::ban('192.0.2.1');

    Notification::assertNothingSent();
});

it('notifies about temporary and manual bans when the stored settings ask for it', function () {
    Shieldon::updateSettings(['notifications.events' => ['temporary_ban', 'manual_ban']]);

    Shieldon::ban('192.0.2.2', 600);
    $this->get('/page');
    $this->get('/page')->assertForbidden();

    $kinds = [];
    Notification::assertSentOnDemand(FirewallAlert::class, function (FirewallAlert $alert) use (&$kinds) {
        $kinds[] = $alert->kind.' '.$alert->ip;

        return true;
    });

    expect($kinds)->toBe(['manual_ban 192.0.2.2', 'temporary_ban 127.0.0.1']);
});

it('sends nothing without routes', function () {
    config()->set('shieldon.notifications.routes', ['mail' => '', 'slack' => null]);
    config()->set('shieldon.notifications.events', ['manual_ban']);

    Shieldon::ban('192.0.2.1');

    Notification::assertNothingSent();
});

it('queues the notification on the configured queue, in the configured locale', function () {
    config()->set('shieldon.notifications.events', ['manual_ban']);
    config()->set('shieldon.notifications.queue', ['connection' => 'redis', 'name' => 'alerts']);
    config()->set('shieldon.notifications.locale', 'zh_TW');
    app()->setLocale('ja');

    Shieldon::ban('192.0.2.1');

    Notification::assertSentOnDemand(FirewallAlert::class, fn (FirewallAlert $alert) => $alert instanceof ShouldQueue
        && $alert->connection === 'redis'
        && $alert->queue === 'alerts'
        && $alert->subject === 'Shop：管理員封鎖了 192.0.2.1'
        && $alert->details['到期時間'] === '永不');
});

it('reports a notification class that is not a FirewallAlert, and bans all the same', function () {
    Exceptions::fake();
    config()->set('shieldon.notifications.events', ['manual_ban']);
    config()->set('shieldon.notifications.notification', stdClass::class);

    Shieldon::ban('192.0.2.1');

    Exceptions::assertReported(fn (InvalidConfig $e) => str_contains($e->getMessage(), 'shieldon.notifications.notification'));
    expect(Shieldon::rule('192.0.2.1'))->not->toBeNull();
    Notification::assertNothingSent();
});

it('still shows the block page when the notification fails', function () {
    Exceptions::fake();
    config()->set('shieldon.notifications.events', ['temporary_ban']);
    config()->set('shieldon.notifications.notification', stdClass::class);

    $this->get('/page')->assertOk();
    $this->get('/page')->assertForbidden();

    Exceptions::assertReported(InvalidConfig::class);
});

it('posts to a Slack incoming webhook', function () {
    Http::fake(['hooks.slack.test/*' => Http::response('ok')]);
    $alert = new FirewallAlert('manual_ban', '192.0.2.1', 'A <b> & c', 'Intro', ['IP address' => '192.0.2.1']);
    $notifiable = (new AnonymousNotifiable)->route('slack', 'https://hooks.slack.test/services/x');

    expect($alert->via($notifiable))->toBe([SlackWebhookChannel::class]);

    app(SlackWebhookChannel::class)->send($notifiable, $alert);

    Http::assertSent(fn (HttpRequest $request) => $request->url() === 'https://hooks.slack.test/services/x'
        && $request['text'] === "A &lt;b&gt; &amp; c\nIntro\nIP address: 192.0.2.1"
        && $request['blocks'][0]['text']['text'] === 'A <b> & c'
        && $request['unfurl_links'] === false);
});

it('writes the Slack payload as Core\'s sender does, whatever the kind', function (string $kind, ?AlertKind $coreKind) {
    $alert = new FirewallAlert($kind, '192.0.2.1', 'A <b> & c', 'Intro', ['IP address' => '192.0.2.1']);

    expect($alert->toSlackWebhook(new AnonymousNotifiable))
        ->toBe(SlackWebhookSender::payload(new Alert($coreKind, 'A <b> & c', 'Intro', ['IP address' => '192.0.2.1'], '192.0.2.1')));
})->with([
    'a ban' => ['manual_ban', AlertKind::ManualBan],
    'a custom kind' => ['custom', null],
]);

it('keeps Core\'s English alert messages in step with the translation file', function () {
    /** @var array<string, mixed> $translations */
    $translations = Arr::dot(require __DIR__.'/../../resources/lang/en/notifications.php');

    // Laravel's escalation alert also names the artisan command that lifts the ban.
    $differ = ['intro.ban_escalated'];

    // The approval_requested alert is Laravel's own: Core has no approvals.
    $translations = array_filter($translations, static fn (string $key): bool => ! str_starts_with($key, 'approval.'), ARRAY_FILTER_USE_KEY);

    foreach ($translations as $key => $english) {
        expect(AlertComposer::MESSAGES)->toHaveKey($key);

        if (! in_array($key, $differ, true)) {
            expect(AlertComposer::MESSAGES[$key])->toBe($english, $key);
        }
    }

    expect(AlertComposer::MESSAGES['intro.ban_escalated'])->not->toBe($translations['intro.ban_escalated']);
});

it('refuses a Slack route that is not https', function () {
    Http::fake();
    $alert = new FirewallAlert('manual_ban', '192.0.2.1', 'Subject', 'Intro', []);

    app(SlackWebhookChannel::class)->send((new AnonymousNotifiable)->route('slack', 'http://hooks.slack.test/x'), $alert);
})->throws(InvalidArgumentException::class);

it('describes itself for the database and broadcast channels', function () {
    $alert = new FirewallAlert('ban_escalated', '192.0.2.1', 'Subject', 'Intro', ['Reason' => 'daily_limit']);

    expect($alert->toArray(new AnonymousNotifiable))->toBe([
        'kind' => 'ban_escalated',
        'ip' => '192.0.2.1',
        'subject' => 'Subject',
        'intro' => 'Intro',
        'details' => ['Reason' => 'daily_limit'],
    ]);
});

it('sends the mail through the queue for real', function () {
    Notification::swap(new ChannelManager($this->app));
    config()->set('mail.default', 'array');
    config()->set('queue.default', 'sync');
    config()->set('shieldon.notifications.events', ['manual_ban']);

    Shieldon::ban('192.0.2.1');

    $messages = app('mail.manager')->mailer('array')->getSymfonyTransport()->messages();

    expect($messages)->toHaveCount(1)
        ->and($messages[0]->getOriginalMessage()->getSubject())->toBe('Shop: 192.0.2.1 was banned by an administrator')
        ->and($messages[0]->getOriginalMessage()->getTo()[0]->getAddress())->toBe('ops@example.com');
});

it('notifies about the kinds Core\'s AlertKind names, so one list of names serves both', function () {
    // And approval_requested, Laravel's own: Core has no approvals.
    expect(config('shieldon.notifications.events'))->toBe([AlertKind::BanEscalated->value, AlertNotifier::APPROVAL_REQUESTED])
        ->and(app(SettingsSchema::class)->setting('notifications.events')->choices)->toBe([...array_map(fn (AlertKind $kind) => $kind->value, AlertKind::cases()), AlertNotifier::APPROVAL_REQUESTED]);
});

it('adds approval_requested to the alert events of a schema the app binds itself', function () {
    app()->singleton(SettingsSchema::class, fn (): SettingsSchema => SettingsSchema::defaults());
    app()->forgetInstance(Settings::class);

    expect(app(SettingsSchema::class)->setting('notifications.events')->choices)->toContain(AlertNotifier::APPROVAL_REQUESTED)
        // The configuration's default events load with it.
        ->and(app(Settings::class)->strings('notifications.events'))->toBe(['ban_escalated', AlertNotifier::APPROVAL_REQUESTED]);

    // A schema without the setting is left as it is.
    app()->singleton(SettingsSchema::class, fn (): SettingsSchema => new SettingsSchema([]));
    expect(app(SettingsSchema::class)->has('notifications.events'))->toBeFalse();
});

it('has every message Core\'s composer words, in every locale it ships', function (string $locale) {
    /** @var array<string, mixed> $translations */
    $translations = Arr::dot(require __DIR__.'/../../resources/lang/'.$locale.'/notifications.php');

    $english = Arr::dot(require __DIR__.'/../../resources/lang/en/notifications.php');
    $approval = static fn (string $key): bool => str_starts_with($key, 'approval.');

    expect(array_keys(array_filter($translations, fn ($line, string $key) => ! $approval($key), ARRAY_FILTER_USE_BOTH)))->toEqualCanonicalizing(array_keys(AlertComposer::MESSAGES))
        // The approval_requested alert's own messages, as in English.
        ->and(array_keys(array_filter($translations, fn ($line, string $key) => $approval($key), ARRAY_FILTER_USE_BOTH)))
        ->toEqualCanonicalizing(array_keys(array_filter($english, fn ($line, string $key) => $approval($key), ARRAY_FILTER_USE_BOTH)));
})->with(Locale::values());
