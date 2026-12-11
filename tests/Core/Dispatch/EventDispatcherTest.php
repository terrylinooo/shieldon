<?php

declare(strict_types=1);

use Psr\EventDispatcher\StoppableEventInterface;
use Shieldon\Core\Dispatch\EventDispatcher;

it('calls the listeners of the event\'s class and its parents, in order', function () {
    $calls = [];
    $event = new ArrayObject;

    $dispatcher = new EventDispatcher([
        ArrayObject::class => [function (object $e) use (&$calls) {
            $calls[] = 'first';
        }, function (object $e) use (&$calls) {
            $calls[] = 'second';
        }],
        Countable::class => [function (object $e) use (&$calls) {
            $calls[] = 'interface';
        }],
        Exception::class => [function (object $e) use (&$calls) {
            $calls[] = 'unrelated';
        }],
    ]);

    expect($dispatcher->dispatch($event))->toBe($event)
        ->and($calls)->toBe(['first', 'second', 'interface']);
});

it('stops when a stoppable event says so', function () {
    $event = new class implements StoppableEventInterface
    {
        public int $calls = 0;

        public function isPropagationStopped(): bool
        {
            return $this->calls >= 1;
        }
    };

    $listener = function (object $e): void {
        $e->calls++;
    };

    (new EventDispatcher([$event::class => [$listener, $listener]]))->dispatch($event);

    expect($event->calls)->toBe(1);
});

it('does nothing without listeners', function () {
    $event = new stdClass;

    expect((new EventDispatcher)->dispatch($event))->toBe($event);
});

it('hears the listeners of several maps, map by map', function () {
    $calls = [];
    $listener = function (string $name) use (&$calls): Closure {
        return function (object $e) use (&$calls, $name) {
            $calls[] = $name;
        };
    };

    (new EventDispatcher(
        [ArrayObject::class => [$listener('alerts')]],
        [ArrayObject::class => [$listener('log')], Countable::class => [$listener('count')]],
    ))->dispatch(new ArrayObject);

    expect($calls)->toBe(['alerts', 'log', 'count']);
});
