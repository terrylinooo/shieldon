<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\AlertChannels;
use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Alerts\SendBanAlerts;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Events\IpUnbanned;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\InMemoryCounterStore;
use Shieldon\Tests\Core\Fakes\RecordingSender;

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
    $alerts = new SendBanAlerts(new AlertChannels(['test' => $this->sender]));

    $alerts(escalated());
    $alerts(manualBan());
    $alerts(new IpUnbanned(manualBan()->rule));

    expect($this->sender->subjects())->toBe(['Shieldon: 192.0.2.1 is now banned for good']);
});

it('sends every alert without a throttle', function () {
    $alerts = new SendBanAlerts(new AlertChannels(['test' => $this->sender]), kinds: [AlertKind::BanEscalated, AlertKind::ManualBan]);

    $alerts(escalated('192.0.2.1'));
    $alerts(escalated('192.0.2.2'));
    $alerts(manualBan());
    $alerts->flush();

    expect($this->sender->alerts)->toHaveCount(3);
});

it('holds back repeats and sends the summary with the next window\'s first alert', function () {
    $alerts = new SendBanAlerts(
        new AlertChannels(['test' => $this->sender]),
        throttle: new AlertThrottle(new InMemoryCounterStore($this->clock), $this->clock),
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
    $alerts = new SendBanAlerts(
        new AlertChannels(['test' => $this->sender]),
        throttle: new AlertThrottle(new InMemoryCounterStore($this->clock), $this->clock),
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
    $alerts = new SendBanAlerts(new AlertChannels([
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

    $alerts = new SendBanAlerts(new AlertChannels(['test' => $this->sender]), throttle: new AlertThrottle($store, $this->clock), report: $this->report);

    $alerts(escalated());
    $alerts->flush();

    expect($this->sender->alerts)->toBe([])
        ->and($this->failures)->toBe([['throttle', 'store down'], ['throttle', 'store down']]);
});

it('writes failures to the PHP error log without a reporter', function () {
    $log = tempnam(sys_get_temp_dir(), 'shieldon');
    $previous = ini_set('error_log', (string) $log);

    try {
        (new SendBanAlerts(new AlertChannels(['slack' => new RecordingSender(AlertFailed::unreachable('Slack'))])))(escalated());
    } finally {
        ini_set('error_log', (string) $previous);
    }

    expect((string) file_get_contents((string) $log))->toContain('Shieldon could not send an alert through slack: Slack could not be reached.');
    unlink((string) $log);
});

it('uses the composer it is given', function () {
    (new SendBanAlerts(new AlertChannels(['test' => $this->sender]), new AlertComposer('example.com')))(escalated());

    expect($this->sender->subjects())->toBe(['example.com: 192.0.2.1 is now banned for good']);
});

it('lists itself for the events it handles', function () {
    $alerts = new SendBanAlerts(new AlertChannels([]));

    expect($alerts->listeners())->toBe([IpBanned::class => [$alerts], BanEscalated::class => [$alerts]]);
});

it('reports how each channel went', function () {
    $failure = new RuntimeException('custom channel down');
    $channels = new AlertChannels(['ok' => $this->sender, 'broken' => new RecordingSender($failure)]);

    expect($channels->names())->toBe(['ok', 'broken'])
        ->and($channels->send((new AlertComposer)->test(Timestamp::at(0))))->toBe(['ok' => null, 'broken' => $failure]);
});
