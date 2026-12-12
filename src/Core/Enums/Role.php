<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

use Shieldon\Core\Access\Permissions;

/**
 * A preset that ticks the permission matrix. Every box stays editable per
 * account, except that an Owner holds every permission and only an Owner
 * holds the users:* ones (only Owners manage accounts).
 */
enum Role: string
{
    case Owner = 'owner';

    case Admin = 'admin';

    case Operator = 'operator';

    case Viewer = 'viewer';

    /**
     * The permissions the preset ticks.
     */
    public function preset(): Permissions
    {
        $view = static fn (AccessResource ...$resources): array => array_map(
            static fn (AccessResource $resource): string => $resource->permission(AccessAction::View),
            $resources,
        );

        return match ($this) {
            self::Owner => Permissions::all(),
            self::Admin => Permissions::all()->without(AccessResource::Users),
            self::Operator => Permissions::of([
                ...$view(AccessResource::Dashboard, AccessResource::Logs, AccessResource::EdgeCredentials, AccessResource::Settings, AccessResource::Components, AccessResource::ApiKeys),
                'rules:create', 'rules:update', 'rules:delete', 'rules:view',
                'logs:export',
                'edge:view', 'edge:create', 'edge:update', 'edge:delete', 'edge:sync', 'edge:test',
                'api_keys:create', 'api_keys:delete',
                'approvals:view', 'approvals:update',
            ]),
            self::Viewer => Permissions::of($view(
                AccessResource::Dashboard,
                AccessResource::Rules,
                AccessResource::Logs,
                AccessResource::Edge,
                AccessResource::EdgeCredentials,
                AccessResource::Settings,
                AccessResource::Components,
                AccessResource::Approvals,
            )),
        };
    }

    /**
     * What an account of this role holds when $chosen is ticked: every
     * permission for an Owner, $chosen (the preset when null) without the
     * Owners' own users:* for the others.
     */
    public function grant(?Permissions $chosen = null): Permissions
    {
        return $this === self::Owner
            ? Permissions::all()
            : ($chosen ?? $this->preset())->without(AccessResource::Users);
    }
}
