<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Shieldon\Core\Access\Permissions;

/**
 * Who is using the panel or the REST API on this request, and what they
 * may do: one of the panel's accounts, in gate mode one of the app's
 * users, or an API key (acting for the account that made it, with the
 * key's scopes).
 */
final readonly class PanelActor
{
    public function __construct(
        public Permissions $permissions,
        public ?Account $account = null,
        /** Signed in with a password only, by a role an Owner requires a second factor of. */
        public bool $mustSetUpTwoFactor = false,
        /** The API key the request came with; null in the panel. */
        public ?ApiKey $apiKey = null,
        /** What the key holds but, its writes needing approval, may not do on the REST API. */
        public ?Permissions $heldForApproval = null,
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
            throw new PermissionDenied($permission, ! $this->mustSetUpTwoFactor && ($this->heldForApproval?->has($permission) ?? false));
        }
    }
}
