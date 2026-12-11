<?php

declare(strict_types=1);

namespace Shieldon\Core\Dispatch;

use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\EventDispatcher\StoppableEventInterface;

/**
 * A minimal PSR-14 dispatcher for setups without a framework: give it the
 * listeners per event class, pass it to Firewall and the actions. Give it
 * several maps (the alerts' and your own) and it hears them all, in turn.
 *
 * A listener registered for a class or interface hears its subclasses and
 * implementations too. Listeners run in the order given; what they throw
 * reaches the caller, as PSR-14 says.
 */
final readonly class EventDispatcher implements EventDispatcherInterface
{
    /** @var array<class-string, list<callable(object): mixed>> */
    private array $listeners;

    /**
     * @param  array<class-string, list<callable(object): mixed>>  ...$maps
     */
    public function __construct(array ...$maps)
    {
        $listeners = [];

        foreach ($maps as $map) {
            foreach ($map as $class => $callables) {
                $listeners[$class] = [...$listeners[$class] ?? [], ...$callables];
            }
        }

        $this->listeners = $listeners;
    }

    public function dispatch(object $event): object
    {
        foreach ($this->listeners as $class => $listeners) {
            if (! $event instanceof $class) {
                continue;
            }

            foreach ($listeners as $listener) {
                if ($event instanceof StoppableEventInterface && $event->isPropagationStopped()) {
                    return $event;
                }

                $listener($event);
            }
        }

        return $event;
    }
}
