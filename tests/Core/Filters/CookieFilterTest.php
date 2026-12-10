<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Filters\CookieFilter;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Storage\InMemoryCounterStore;

beforeEach(function () {
    $this->clock = new FrozenClock(1_728_000_000);
    $this->filter = new CookieFilter(new InMemoryCounterStore($this->clock), $this->clock, limit: 2, window: 60);
});

it('passes visitors that carry the cookie, without counting them', function () {
    for ($i = 0; $i < 10; $i++) {
        expect($this->filter->inspect(new Visitor('192.0.2.1', headers: ['Cookie' => 'a=b; ssjd=1; c=d'])))->toBeNull();
    }

    expect($this->filter->inspect(new Visitor('192.0.2.1')))->toBeNull();
});

it('challenges a client that keeps coming without the cookie', function () {
    expect($this->filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($this->filter->inspect(new Visitor('192.0.2.1', headers: ['Cookie' => 'ssjd=0'])))->toBeNull();

    $verdict = $this->filter->inspect(new Visitor('192.0.2.1', headers: ['Cookie' => 'other=1']));

    expect($verdict?->action)->toBe(Action::Challenge)
        ->and($verdict?->reason)->toBe(Reason::MissingJsCookie)
        ->and($verdict?->context)->toBe(['limit' => 2, 'period' => 60, 'retry_after' => 60]);
});

it('forgives after the window', function () {
    for ($i = 0; $i < 3; $i++) {
        $this->filter->inspect(new Visitor('192.0.2.1'));
    }

    $this->clock->advance(60);

    expect($this->filter->inspect(new Visitor('192.0.2.1')))->toBeNull();
});

it('ignores malformed cookie headers instead of failing', function (string $header) {
    expect($this->filter->inspect(new Visitor('192.0.2.1', headers: ['Cookie' => $header])))->toBeNull();
})->with(['', ';;;', 'ssjd', '=1', 'ssjd1']);

it('renders the script that sets the cookie', function () {
    $filter = new CookieFilter(new InMemoryCounterStore, new FrozenClock, name: 'js_ok', value: 'yes-1');

    expect($filter->script())->toBe(
        '<script>document.cookie="js_ok=yes-1; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>'
    )->and($filter->script('a"b'))->toStartWith('<script nonce="a&quot;b">');
});

it('only accepts plain tokens as the cookie name and value', function (string $name, string $value) {
    new CookieFilter(new InMemoryCounterStore, new FrozenClock, name: $name, value: $value);
})->throws(InvalidArgumentException::class)->with([
    ['', '1'], ['a b', '1'], ['ssjd', '";alert(1);"'], ['ssjd', ''], ['a=b', '1'], ['ssjd', str_repeat('x', 65)], ["ssjd\n", '1'], ['ssjd', "1\n"],
]);

it('rejects a limit or window below one', function (int $limit, int $window) {
    new CookieFilter(new InMemoryCounterStore, new FrozenClock, limit: $limit, window: $window);
})->throws(InvalidArgumentException::class)->with([[0, 60], [5, 0]]);

it('starts the count of the client over when reset', function () {
    for ($i = 0; $i < 3; $i++) {
        $this->filter->inspect(new Visitor('192.0.2.1'));
    }

    $this->filter->reset(new Visitor('192.0.2.1'));

    expect($this->filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($this->filter->inspect(new Visitor('192.0.2.1')))->toBeNull()
        ->and($this->filter->inspect(new Visitor('192.0.2.1'))?->action)->toBe(Action::Challenge);
});
