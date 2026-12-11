<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Closure;
use ReflectionFunction;

/**
 * The viewShieldon gate until the app defines its own: it refuses everyone,
 * in every environment. shieldon:doctor tells it from the app's gate.
 */
final class ClosedGate
{
    public static function callback(): Closure
    {
        return static fn (mixed $user = null): bool => false;
    }

    /**
     * Whether $callback is the gate callback() made, not the app's.
     */
    public static function is(mixed $callback): bool
    {
        return $callback instanceof Closure && (new ReflectionFunction($callback))->getClosureScopeClass()?->getName() === self::class;
    }
}
