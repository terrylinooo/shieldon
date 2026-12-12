<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * An app's own TrustProxies, as the Laravel 10 skeleton has it, trusting
 * every address.
 */
final class TrustEveryProxy extends TrustProxies
{
    /** @var array<int, string>|string|null */
    protected $proxies = '*';
}
