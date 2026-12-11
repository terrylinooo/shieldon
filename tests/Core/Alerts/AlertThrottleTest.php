<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Storage\InMemoryCounterStore;

beforeEach(function () {
    // The start of a 10-minute window.
    $this->clock = new FrozenClock(1_700_000_400);
    $this->counters = new InMemoryCounterStore($this->clock);
    $this->throttle = new AlertThrottle($this->counters, $this->clock);
});

it('lets the first alert of a kind through per window and holds back the rest', function () {
    expect($this->throttle->hit(AlertKind::BanEscalated)->send)->toBeTrue()
        ->and($this->throttle->hit(AlertKind::BanEscalated)->send)->toBeFalse()
        ->and($this->throttle->hit(AlertKind::TemporaryBan)->send)->toBeTrue();

    $this->clock->advance(599);

    expect($this->throttle->hit(AlertKind::BanEscalated)->send)->toBeFalse();
});

it('reports the held back count once, with the first alert of the next window', function () {
    foreach (range(1, 4) as $i) {
        $this->throttle->hit(AlertKind::BanEscalated);
    }

    $this->clock->advance(600);
    $decision = $this->throttle->hit(AlertKind::BanEscalated);

    expect($decision->send)->toBeTrue()
        ->and($decision->summary?->kind)->toBe(AlertKind::BanEscalated)
        ->and($decision->summary?->count)->toBe(3)
        ->and($decision->summary?->from->getTimestamp())->toBe(1_700_000_400)
        ->and($decision->summary?->until->getTimestamp())->toBe(1_700_001_000)
        ->and($this->throttle->due([AlertKind::BanEscalated]))->toBe([]);
});

it('has no summary when nothing was held back', function () {
    $this->throttle->hit(AlertKind::BanEscalated);
    $this->clock->advance(600);

    expect($this->throttle->hit(AlertKind::BanEscalated)->summary)->toBeNull()
        ->and($this->throttle->due([AlertKind::BanEscalated]))->toBe([]);
});

it('hands out a due summary once, across workers sharing the store', function () {
    $this->throttle->hit(AlertKind::BanEscalated);
    $this->throttle->hit(AlertKind::BanEscalated);
    $this->throttle->hit(AlertKind::TemporaryBan);
    $this->throttle->hit(AlertKind::TemporaryBan);
    $this->throttle->hit(AlertKind::TemporaryBan);

    $this->clock->advance(700);
    $otherWorker = new AlertThrottle($this->counters, $this->clock);
    $due = $otherWorker->due([AlertKind::BanEscalated, AlertKind::TemporaryBan, AlertKind::ManualBan]);

    expect(array_map(fn ($s) => [$s->kind, $s->count], $due))->toBe([[AlertKind::BanEscalated, 1], [AlertKind::TemporaryBan, 2]])
        ->and($this->throttle->due([AlertKind::BanEscalated, AlertKind::TemporaryBan]))->toBe([])
        ->and($this->throttle->hit(AlertKind::BanEscalated)->summary)->toBeNull();
});

it('lets only one worker send the first alert of a window', function () {
    $otherWorker = new AlertThrottle($this->counters, $this->clock);

    expect($this->throttle->hit(AlertKind::ManualBan)->send)->toBeTrue()
        ->and($otherWorker->hit(AlertKind::ManualBan)->send)->toBeFalse();
});

it('still reports a window whose summary is late', function () {
    $this->throttle->hit(AlertKind::BanEscalated);
    $this->throttle->hit(AlertKind::BanEscalated);
    $this->throttle->hit(AlertKind::BanEscalated);
    $this->clock->advance(3 * 600);

    // The scheduled flush skipped two windows; the next one still finds it.
    $due = $this->throttle->due([AlertKind::BanEscalated]);

    expect(array_map(fn ($s) => [$s->count, $s->from->getTimestamp()], $due))->toBe([[2, 1_700_000_400]])
        ->and($this->throttle->due([AlertKind::BanEscalated]))->toBe([]);
});

it('sums several late windows into one summary', function () {
    $this->throttle->hit(AlertKind::BanEscalated);
    $this->throttle->hit(AlertKind::BanEscalated);
    $this->clock->advance(600);
    // Two bans in the next window, counted directly so that no hit claims the first window's summary.
    $key = 'shieldon:alert:default:ban_escalated:600:'.(intdiv(1_700_000_400, 600) + 1);
    $this->counters->increment($key, 4200);
    $this->counters->increment($key, 4200);
    $this->clock->advance(600);

    expect(array_map(fn ($s) => [$s->count, $s->from->getTimestamp(), $s->until->getTimestamp()], $this->throttle->due([AlertKind::BanEscalated])))
        ->toBe([[2, 1_700_000_400, 1_700_001_600]]);
});

it('reports late summaries with the first alert of a later window, summed into one', function () {
    $this->throttle->hit(AlertKind::TemporaryBan);
    $this->throttle->hit(AlertKind::TemporaryBan);
    $this->clock->advance(600);
    // The next window's bans, counted directly so that no hit claims the first window's summary.
    $key = 'shieldon:alert:default:temporary_ban:600:'.(intdiv(1_700_000_400, 600) + 1);
    $this->counters->increment($key, 4200);
    $this->counters->increment($key, 4200);
    $this->counters->increment($key, 4200);
    $this->clock->advance(2 * 600);

    $decision = $this->throttle->hit(AlertKind::TemporaryBan);

    expect($decision->send)->toBeTrue()
        ->and($decision->summary?->count)->toBe(3)
        ->and($decision->summary?->from->getTimestamp())->toBe(1_700_000_400)
        ->and($decision->summary?->until->getTimestamp())->toBe(1_700_001_600);
});

it('drops a summary older than the lookback', function () {
    $throttle = new AlertThrottle($this->counters, $this->clock, lookback: 2);

    $throttle->hit(AlertKind::BanEscalated);
    $throttle->hit(AlertKind::BanEscalated);
    $this->clock->advance(3 * 600);

    expect($throttle->lookback)->toBe(2)
        ->and($throttle->due([AlertKind::BanEscalated]))->toBe([]);
});

it('keeps the counts of each scope apart', function () {
    $ops = new AlertThrottle($this->counters, $this->clock, scope: 'ops');
    $security = new AlertThrottle($this->counters, $this->clock, scope: 'security');

    expect($ops->hit(AlertKind::BanEscalated)->send)->toBeTrue()
        ->and($ops->hit(AlertKind::BanEscalated)->send)->toBeFalse()
        ->and($security->hit(AlertKind::BanEscalated)->send)->toBeTrue()
        ->and($this->throttle->hit(AlertKind::BanEscalated)->send)->toBeTrue()
        ->and($security->scope)->toBe('security');

    $this->clock->advance(600);

    expect($ops->due([AlertKind::BanEscalated])[0]->count ?? null)->toBe(1)
        ->and($security->due([AlertKind::BanEscalated]))->toBe([])
        ->and($this->throttle->due([AlertKind::BanEscalated]))->toBe([]);
});

it('refuses a malformed scope', function (string $scope) {
    new AlertThrottle($this->counters, $this->clock, scope: $scope);
})->with(['empty' => '', 'a colon' => 'a:b'])->throws(InvalidAlertSetting::class, 'The alert scope must be made of letters, digits, "_", "-" and ".".');

it('takes the window length from its argument', function () {
    $throttle = new AlertThrottle($this->counters, $this->clock, window: 60);

    $throttle->hit(AlertKind::BanEscalated);
    $throttle->hit(AlertKind::BanEscalated);
    $this->clock->advance(60);

    expect($throttle->window)->toBe(60)
        ->and($throttle->due([AlertKind::BanEscalated])[0]->count ?? null)->toBe(1);
});

it('refuses a window or lookback out of bounds, naming the setting', function (array $arguments, string $key, string $message) {
    try {
        new AlertThrottle($this->counters, $this->clock, ...$arguments);
        $this->fail('No InvalidAlertSetting thrown.');
    } catch (InvalidAlertSetting $e) {
        expect($e->key)->toBe($key)
            ->and($e->getMessage())->toBe($message);
    }
})->with([
    'a window shorter than a second' => [['window' => 0], 'window', 'The alert window must last at least one second, 0 given.'],
    'no lookback' => [['lookback' => 0], 'lookback', 'The alert lookback must be from one to 1000 windows, 0 given.'],
    'too long a lookback' => [['lookback' => 1001], 'lookback', 'The alert lookback must be from one to 1000 windows, 1001 given.'],
    'counts kept too long' => [['window' => 31_622_401, 'lookback' => 1], 'window', 'The alert window (31622401 seconds) times the lookback plus one (2) must not exceed 366 days.'],
    'a window that would overflow' => [['window' => PHP_INT_MAX, 'lookback' => 1000], 'window', 'The alert window ('.PHP_INT_MAX.' seconds) times the lookback plus one (1001) must not exceed 366 days.'],
    'a malformed scope' => [['scope' => 'a:b'], 'scope', 'The alert scope must be made of letters, digits, "_", "-" and ".".'],
]);

it('accepts the longest lookback and span', function () {
    $longest = new AlertThrottle($this->counters, $this->clock, window: 60, lookback: AlertThrottle::MAX_LOOKBACK);
    $widest = new AlertThrottle($this->counters, $this->clock, window: intdiv(AlertThrottle::MAX_SPAN, 2), lookback: 1);

    expect($longest->hit(AlertKind::BanEscalated)->send)->toBeTrue()
        ->and($widest->hit(AlertKind::BanEscalated)->send)->toBeTrue();
});
