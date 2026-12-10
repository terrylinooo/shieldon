<?php

declare(strict_types=1);

use Shieldon\Core\Firewall;

it('reports its version in php artisan about', function () {
    $this->artisan('about', ['--only' => 'shieldon'])
        ->expectsOutputToContain('Shieldon')
        ->expectsOutputToContain(Firewall::VERSION)
        ->assertSuccessful();
});
