<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Audit;

use Illuminate\Contracts\Auth\Authenticatable;
use Shieldon\Laravel\Auth\Account;
use Shieldon\Laravel\Auth\ApiKey;
use Shieldon\Laravel\Enums\AuditActorType;

/**
 * Who an audit log entry names. The name is copied into the entry, so it
 * still reads after the account is renamed or deleted.
 */
final readonly class AuditActor
{
    public function __construct(
        public AuditActorType $type,
        public ?string $id,
        public string $name,
    ) {}

    public static function account(Account $account): self
    {
        return new self(AuditActorType::Account, (string) $account->id, $account->username);
    }

    /**
     * One of the app's users in gate mode, named by its email, name or
     * username, whichever it has first, or else by its id. A gate that
     * lets guests in gives no user.
     */
    public static function appUser(?Authenticatable $user): self
    {
        if ($user === null) {
            return new self(AuditActorType::AppUser, null, 'guest');
        }

        $id = $user->getAuthIdentifier();
        $id = is_scalar($id) ? (string) $id : '';
        $name = '';

        foreach (['email', 'name', 'username'] as $attribute) {
            $value = data_get($user, $attribute);

            if (is_string($value) && trim($value) !== '') {
                $name = trim($value);

                break;
            }
        }

        return new self(AuditActorType::AppUser, $id === '' ? null : $id, $name === '' ? '#'.$id : $name);
    }

    /**
     * An API key, by its public id, named by its own name and its
     * account's username, so the entry reads after either is gone.
     */
    public static function apiKey(ApiKey $key, ?Account $account): self
    {
        return new self(AuditActorType::ApiKey, $key->keyId, $key->name.' ('.($account === null ? '#'.$key->userId : $account->username).')');
    }

    /**
     * An Artisan command, named by its own name.
     */
    public static function console(string $command): self
    {
        return new self(AuditActorType::Console, null, 'artisan '.$command);
    }

    /**
     * No one signed in.
     */
    public static function guest(): self
    {
        return new self(AuditActorType::Guest, null, 'guest');
    }
}
