<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Enums\Role;

/**
 * One of the panel's own accounts, as AccountStore reads it. It holds no
 * secret: the password hash, the TOTP secret and the recovery codes stay
 * in the store, read only where they are checked.
 */
final readonly class Account
{
    public function __construct(
        public int $id,
        public string $username,
        public string $name,
        public Role $role,
        public Permissions $permissions,
        public bool $twoFactor,
        public ?int $lastLoginAt,
        public ?string $lastLoginIp,
        public int $createdAt,
    ) {}

    public function isOwner(): bool
    {
        return $this->role === Role::Owner;
    }

    /**
     * Whether the permissions are the role's preset, or ticked by hand.
     */
    public function isCustom(): bool
    {
        return ! $this->permissions->equals($this->role->grant());
    }
}
