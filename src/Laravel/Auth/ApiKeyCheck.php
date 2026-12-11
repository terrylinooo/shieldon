<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Shieldon\Core\Access\Permissions;

/**
 * What ApiKeys::authenticate() made of a bearer token: the key, its
 * account and what it may do on this request, or why it was refused. A
 * refused token names its key only when the key exists, so a made-up
 * token is never tied to a real key.
 */
final readonly class ApiKeyCheck
{
    /** The token is missing or not shaped like a key. */
    public const MALFORMED = 'malformed';

    /** No key has this id: revoked, or never made. */
    public const UNKNOWN = 'unknown';

    public const WRONG_SECRET = 'wrong_secret';

    public const EXPIRED = 'expired';

    /** Used from an address outside the key's allow list. */
    public const ADDRESS = 'address_not_allowed';

    /** The account that made the key is gone. */
    public const NO_ACCOUNT = 'account_deleted';

    /** The key never expires, and its account is no longer an Owner. */
    public const NOT_OWNER = 'never_expires_not_owner';

    private function __construct(
        public ?ApiKey $key,
        public ?string $failure,
        public ?Account $account = null,
        public ?Permissions $permissions = null,
        public bool $mustSetUpTwoFactor = false,
    ) {}

    public static function passed(ApiKey $key, Account $account, Permissions $permissions, bool $mustSetUpTwoFactor): self
    {
        return new self($key, null, $account, $permissions, $mustSetUpTwoFactor);
    }

    public static function failed(string $failure, ?ApiKey $key = null): self
    {
        return new self($key, $failure);
    }
}
