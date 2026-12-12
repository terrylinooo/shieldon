<?php

declare(strict_types=1);

use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Enums\AccessAction;
use Shieldon\Core\Enums\AccessResource;
use Shieldon\Core\Enums\Role;

it('lists every resource and action of the matrix in order', function () {
    expect(Permissions::matrix())->toBe([
        'dashboard:view',
        'rules:view', 'rules:create', 'rules:update', 'rules:delete',
        'logs:view', 'logs:export',
        'edge:view', 'edge:create', 'edge:update', 'edge:delete', 'edge:sync', 'edge:test',
        'edge_credentials:view', 'edge_credentials:update',
        'settings:view', 'settings:update',
        'components:view', 'components:create', 'components:update', 'components:delete',
        'users:view', 'users:create', 'users:update', 'users:delete',
        'api_keys:view', 'api_keys:create', 'api_keys:update', 'api_keys:delete',
        'audit:view',
        'approvals:view', 'approvals:update',
        'system:view',
    ])
        ->and(Permissions::all()->toArray())->toBe(Permissions::matrix())
        ->and(Permissions::none()->toArray())->toBe([]);
});

it('keeps a set in matrix order without duplicates', function () {
    $set = Permissions::of(['logs:view', 'rules:create', 'logs:view', 'dashboard:view']);

    expect($set->toArray())->toBe(['dashboard:view', 'rules:create', 'logs:view'])
        ->and($set->has('logs:view'))->toBeTrue()
        ->and($set->has('logs:export'))->toBeFalse()
        ->and($set->allows(AccessResource::Rules, AccessAction::Create))->toBeTrue()
        ->and($set->allows(AccessResource::Rules, AccessAction::Delete))->toBeFalse()
        ->and($set->equals(Permissions::of(['dashboard:view', 'logs:view', 'rules:create'])))->toBeTrue()
        ->and($set->equals(Permissions::none()))->toBeFalse();
});

it('refuses what is not a permission, or drops it when lenient', function (mixed $bad) {
    expect(fn () => Permissions::of(['rules:view', $bad]))->toThrow(InvalidArgumentException::class, 'is not a permission')
        ->and(Permissions::lenient(['rules:view', $bad])->toArray())->toBe(['rules:view']);
})->with(['rules:sync', 'dashboard', 'nothing:view', 'RULES:VIEW', 42, null]);

it('compares, narrows and intersects sets', function () {
    $operator = Role::Operator->preset();
    $viewer = Role::Viewer->preset();

    expect($operator->contains($viewer->without(AccessResource::Rules, AccessResource::Edge)))->toBeTrue()
        ->and($viewer->contains($operator))->toBeFalse()
        ->and($operator->intersect($viewer)->toArray())->toBe([
            'dashboard:view', 'rules:view', 'logs:view', 'edge:view', 'edge_credentials:view', 'settings:view', 'components:view', 'approvals:view',
        ])
        ->and(Permissions::all()->without(AccessResource::Users, AccessResource::Audit)->has('users:view'))->toBeFalse()
        ->and(Permissions::all()->without(AccessResource::Users)->has('audit:view'))->toBeTrue();
});

it('presets the roles, and keeps users:* to Owners', function () {
    expect(Role::Owner->preset()->equals(Permissions::all()))->toBeTrue()
        ->and(Role::Admin->preset()->toArray())->toBe(Permissions::all()->without(AccessResource::Users)->toArray())
        ->and(Role::Operator->preset()->toArray())->toBe([
            'dashboard:view',
            'rules:view', 'rules:create', 'rules:update', 'rules:delete',
            'logs:view', 'logs:export',
            'edge:view', 'edge:create', 'edge:update', 'edge:delete', 'edge:sync', 'edge:test',
            'edge_credentials:view', 'settings:view', 'components:view',
            'api_keys:view', 'api_keys:create', 'api_keys:delete',
            'approvals:view', 'approvals:update',
        ])
        ->and(Role::Viewer->preset()->toArray())->toBe([
            'dashboard:view', 'rules:view', 'logs:view', 'edge:view', 'edge_credentials:view', 'settings:view', 'components:view', 'approvals:view',
        ])
        ->and(Role::Owner->grant(Permissions::none())->equals(Permissions::all()))->toBeTrue()
        ->and(Role::Viewer->grant()->equals(Role::Viewer->preset()))->toBeTrue()
        ->and(Role::Admin->grant(Permissions::all())->has('users:create'))->toBeFalse()
        ->and(Role::Operator->grant(Permissions::of(['users:view', 'logs:view']))->toArray())->toBe(['logs:view']);

    foreach (Role::cases() as $role) {
        expect($role->preset()->has('users:view'))->toBe($role === Role::Owner);
    }
});
