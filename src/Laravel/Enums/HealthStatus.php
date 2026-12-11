<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * The outcome of one of the doctor's checks (shieldon:doctor and the
 * panel's System page).
 */
enum HealthStatus: string
{
    case Ok = 'ok';

    /** Works, but not as it should in production, or not on several servers. */
    case Warn = 'warn';

    /** Broken: requests, the panel or alerts fail until it is fixed. */
    case Fail = 'fail';

    /** Not checked, because what it needs already failed (or was not asked for). */
    case Skip = 'skip';

    /** As shieldon:doctor prints it. */
    public function label(): string
    {
        return match ($this) {
            self::Ok => 'OK',
            self::Warn => 'WARN',
            self::Fail => 'FAIL',
            self::Skip => 'SKIP',
        };
    }
}
