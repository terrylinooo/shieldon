<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Listeners;

use Shieldon\Laravel\Support\Options;

/**
 * The "queue" option of a config section: a connection and a queue name,
 * null (or empty, as an unset environment variable gives) for the default.
 *
 * @internal
 */
final class QueueOptions
{
    /**
     * @return array{?string, ?string}
     */
    public static function from(Options $section): array
    {
        $queue = $section->section('queue');
        $connection = $queue->nullableString('connection');
        $name = $queue->nullableString('name');

        return [$connection === '' ? null : $connection, $name === '' ? null : $name];
    }
}
