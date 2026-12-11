<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Closure;
use ReflectionClass;
use Throwable;

/**
 * Safe text for the edge module's failures, as AlertLog is for alerts.
 *
 * Only the messages Core vouches for (EdgeSyncFailed, InvalidEdgeSetting)
 * are quoted. Anything else, such as an HTTP client's exception from an
 * EdgeHttp of your own or a database error from the rule repository, may
 * quote a URL, a header or a DSN, so only its class is named.
 */
final class EdgeLog
{
    /**
     * @internal
     *
     * @param  (Closure(Throwable, string): void)|null  $report
     * @param  string  $source  The provider's name ("cloudflare").
     * @param  string  $what  What failed, for the log: "set up the edge provider "cloudflare"".
     */
    public static function report(?Closure $report, Throwable $e, string $source, string $what): void
    {
        if ($report === null) {
            error_log(sprintf('Shieldon could not %s: %s', $what, self::describe($e)));

            return;
        }

        try {
            $report($e, $source);
        } catch (Throwable) {
            error_log(sprintf('Shieldon could not %s, and the report closure failed too.', $what));
        }
    }

    /**
     * What $e says, safe to log: the message of Core's own edge
     * exceptions, the class of any other.
     */
    public static function describe(Throwable $e): string
    {
        if ($e instanceof EdgeSyncFailed || $e instanceof InvalidEdgeSetting) {
            return $e->getMessage();
        }

        $class = new ReflectionClass($e);

        return $class->isAnonymous() ? 'an exception' : $class->getShortName();
    }
}
