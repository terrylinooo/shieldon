<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Closure;
use ReflectionClass;
use Throwable;

/**
 * Hands the alert module's failures to a report closure, or writes them to
 * PHP's error log without one, and never throws.
 *
 * Only the messages Core vouches for (AlertFailed, InvalidAlertSetting)
 * are logged in full. Anything else, such as an HTTP client's exception
 * thrown by your own sender, may quote a webhook URL or a bot token, so
 * only its class is named.
 *
 * @internal
 */
final class AlertLog
{
    /**
     * @param  (Closure(Throwable, string): void)|null  $report
     * @param  string  $source  The channel's name, or "@throttle" or "@writer".
     * @param  string  $what  What failed, for the log: "send an alert through slack".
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
            // What either exception says may be anything; the source's name is safe.
            error_log(sprintf('Shieldon could not %s, and the report closure failed too.', $what));
        }
    }

    public static function describe(Throwable $e): string
    {
        if ($e instanceof AlertFailed || $e instanceof InvalidAlertSetting) {
            return $e->getMessage();
        }

        $class = new ReflectionClass($e);

        return $class->isAnonymous() ? 'an exception' : $class->getShortName();
    }
}
