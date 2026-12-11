<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Shieldon\Core\Access\Permissions;

/**
 * Who is using the panel on this request, and what they may do: one of
 * the panel's accounts, or in gate mode one of the app's users.
 */
final readonly class PanelActor
{
    public function __construct(
        public Permissions $permissions,
        public ?Account $account = null,
        /** Signed in with a password only, by a role an Owner requires a second factor of. */
        public bool $mustSetUpTwoFactor = false,
    ) {}

    public function can(string $permission): bool
    {
        return ! $this->mustSetUpTwoFactor && $this->permissions->has($permission);
    }

    /**
     * @throws PermissionDenied
     */
    public function authorize(string $permission): void
    {
        if (! $this->can($permission)) {
            throw new PermissionDenied($permission);
        }
    }
}
