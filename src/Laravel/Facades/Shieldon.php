<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Facades;

use Illuminate\Support\Facades\Facade;
use Shieldon\Laravel\Shieldon as Service;

/**
 * @method static \Shieldon\Core\Rules\Rule ban(string $ip, ?int $seconds = null)
 * @method static \Shieldon\Core\Rules\Rule|null unban(string $ip, bool $resetCounters = true)
 * @method static \Shieldon\Core\Rules\Rule allow(string $ip, ?int $seconds = null)
 * @method static \Shieldon\Core\Rules\Rule|null revokeAllow(string $ip)
 * @method static void resetCounters(string $ip)
 * @method static \Shieldon\Core\Rules\Rule|null rule(string $ip)
 * @method static \Shieldon\Core\Settings\Settings updateSettings(array<string, mixed> $values, list<string> $forget = [])
 * @method static \Shieldon\Core\Settings\Settings settings()
 * @method static \Shieldon\Core\Events\ExpiredPruned prune(?int $logDays)
 *
 * @see Service
 */
final class Shieldon extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return Service::class;
    }
}
