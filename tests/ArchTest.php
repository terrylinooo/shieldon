<?php

declare(strict_types=1);

use Shieldon\Core\Inspection\Stage;

arch('core stays framework-agnostic')
    ->expect('Shieldon\Core')
    ->not->toUse(['Illuminate', 'Laravel', 'Symfony', 'Shieldon\Laravel']);

// The 2.x namespace is gone; this keeps it from coming back.
arch('nothing uses the removed 2.x code')
    ->expect(['Shieldon\Core', 'Shieldon\Laravel'])
    ->not->toUse('Shieldon\Firewall');

arch('core and laravel layers use strict types')
    ->expect(['Shieldon\Core', 'Shieldon\Laravel'])
    ->toUseStrictTypes();

arch('contracts are interfaces')
    ->expect('Shieldon\Core\Contracts')
    ->toBeInterfaces();

arch('rules and filters are final stages')
    ->expect(['Shieldon\Core\Inspection\Rules', 'Shieldon\Core\Inspection\Filters'])
    ->classes()
    ->toBeFinal();

arch('filters are stages')
    ->expect('Shieldon\Core\Inspection\Filters')
    ->classes()
    ->toImplement(Stage::class)->ignoring('Shieldon\Core\Inspection\Filters\Window');

arch('rules are stages')
    ->expect('Shieldon\Core\Inspection\Rules')
    ->classes()
    ->toImplement(Stage::class)->ignoring([
        'Shieldon\Core\Inspection\Rules\TrustedBot',
        'Shieldon\Core\Inspection\Rules\Fragments',
    ]);

arch('no debugging leftovers')
    ->expect(['dd', 'dump', 'var_dump', 'print_r', 'ray'])
    ->not->toBeUsed();

arch('Eloquent models stay inside the Laravel storage layer')
    ->expect('Shieldon\Laravel\Storage\Models')
    ->toOnlyBeUsedIn('Shieldon\Laravel\Storage');

arch('storage implementations are final')
    ->expect(['Shieldon\Core\Storage', 'Shieldon\Laravel\Storage'])
    ->classes()
    ->toBeFinal();

arch('the shared rule SQL stays inside the Shieldon storage layers')
    ->expect('Shieldon\Core\Storage\Pdo\RuleSql')
    ->toOnlyBeUsedIn(['Shieldon\Core\Storage\Pdo', 'Shieldon\Laravel\Storage']);

arch('actions are final invokable classes')
    ->expect('Shieldon\Core\Actions')
    ->classes()
    ->toBeFinal()
    ->toBeInvokable()->ignoring('Shieldon\Core\Enums\ChallengeOutcome');

arch('events are final readonly value objects')
    ->expect('Shieldon\Core\Events')
    ->classes()
    ->toBeFinal()
    ->toBeReadonly();

arch('actions depend only on Core and PSR interfaces')
    ->expect('Shieldon\Core\Actions')
    ->toOnlyUse(['Shieldon\Core', 'Psr\EventDispatcher', 'InvalidArgumentException']);

arch('panel queries are final readonly and depend only on Core')
    ->expect('Shieldon\Core\Queries')
    ->classes()
    ->toBeFinal()
    ->toBeReadonly()
    ->toOnlyUse(['Shieldon\Core', 'DateTimeImmutable', 'InvalidArgumentException']);

// Enums live in one folder so their names are recognisable without opening them.
arch('the enums folder holds only enums')
    ->expect('Shieldon\Core\Enums')
    ->toBeEnums();

arch('enums live only in the enums folder')
    ->expect(['Shieldon\Core', 'Shieldon\Laravel'])
    ->not->toBeEnums()
    ->ignoring(['Shieldon\Core\Enums', 'Shieldon\Laravel\Enums']);

arch('alert classes are final')
    ->expect(['Shieldon\Core\Alerts', 'Shieldon\Core\Dispatch'])
    ->classes()
    ->toBeFinal();

// Alerts run in plain PHP and WordPress: Core and PSR interfaces only.
// Pest always allows PHP's own classes (Closure, Throwable, ...), so they
// are not listed.
arch('alerts depend only on Core, PSR interfaces and PHP')
    ->expect(['Shieldon\Core\Alerts', 'Shieldon\Core\Dispatch'])
    ->toOnlyUse([
        'Shieldon\Core',
        'Psr\Http\Client',
        'Psr\Http\Message',
        'Psr\EventDispatcher',
    ]);

arch('edge classes are final')
    ->expect('Shieldon\Core\Edge')
    ->classes()
    ->toBeFinal();

// The edge sync runs in plain PHP and from a scheduler: Core, PSR
// interfaces and PHP only, and no cloud SDK.
arch('edge classes depend only on Core, PSR interfaces and PHP')
    ->expect('Shieldon\Core\Edge')
    ->toOnlyUse([
        'Shieldon\Core',
        'Psr\Http\Client',
        'Psr\Http\Message',
    ]);
