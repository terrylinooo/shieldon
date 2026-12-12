<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use Illuminate\Http\Middleware\TrustProxies;

/**
 * An app's own TrustProxies, as the Laravel 10 skeleton has it, trusting
 * the addresses it lists.
 */
final class TrustListedProxies extends TrustProxies
{
    /** @var array<int, string>|string|null */
    protected $proxies = ['192.168.1.1', '10.0.0.0/8'];
}
