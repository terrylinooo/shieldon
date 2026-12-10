<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Psr\EventDispatcher\EventDispatcherInterface;

/**
 * Keeps every dispatched event.
 */
final class RecordingDispatcher implements EventDispatcherInterface
{
    /** @var list<object> */
    public array $events = [];

    public function dispatch(object $event): object
    {
        $this->events[] = $event;

        return $event;
    }
}
