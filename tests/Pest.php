<?php

declare(strict_types=1);

use Shieldon\Tests\Laravel\TestCase;

uses(TestCase::class)->in('Laravel');

require_once __DIR__.'/Contracts/CounterStoreContract.php';
require_once __DIR__.'/Contracts/RuleRepositoryContract.php';
require_once __DIR__.'/Contracts/LogRepositoryContract.php';
require_once __DIR__.'/Contracts/SettingsRepositoryContract.php';
require_once __DIR__.'/Contracts/EdgeStateRepositoryContract.php';
