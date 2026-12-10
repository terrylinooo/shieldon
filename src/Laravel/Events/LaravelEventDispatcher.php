<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Events;

use Illuminate\Contracts\Events\Dispatcher;
use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Lets core events reach Laravel listeners.
 */
final readonly class LaravelEventDispatcher implements EventDispatcherInterface
{
    public function __construct(private Dispatcher $events) {}

    public function dispatch(object $event): object
    {
        $this->events->dispatch($event);

        return $event;
    }
}
