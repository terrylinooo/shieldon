<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel;

use Orchestra\Testbench\TestCase as Orchestra;
use Shieldon\Laravel\ShieldonServiceProvider;

abstract class TestCase extends Orchestra
{
    protected function getPackageProviders($app): array
    {
        return [ShieldonServiceProvider::class];
    }
}
