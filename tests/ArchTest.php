<?php

declare(strict_types=1);

arch('core stays framework-agnostic')
    ->expect('Shieldon\Core')
    ->not->toUse(['Illuminate', 'Laravel', 'Symfony', 'Shieldon\Laravel']);

arch('core and laravel layers use strict types')
    ->expect(['Shieldon\Core', 'Shieldon\Laravel'])
    ->toUseStrictTypes();

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'var_dump', 'print_r', 'ray'])
    ->not->toBeUsed();
