<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Illuminate\Contracts\Hashing\Hasher;
use SensitiveParameter;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Storage\AccountStore;
use Shieldon\Laravel\Storage\ApiKeyStore;

/**
 * The rules about the panel's accounts, which the panel's Users screen,
 * the Account screen and shieldon:admin share: a username is unique and
 * plain, a password has at least 12 characters and is kept only as a
 * Laravel Hash, an Owner holds every permission, the last Owner can be
 * neither demoted nor deleted, and an account's API keys go with it.
 */
final readonly class Accounts
{
    public const MIN_PASSWORD = 12;

    /** Long enough for any passphrase, short enough to keep hashing cheap. */
    public const MAX_PASSWORD = 256;

    public const USERNAME = '/^[A-Za-z0-9][A-Za-z0-9._@-]{1,63}$/';

    public const MAX_NAME = 100;

    public function __construct(
        private AccountStore $store,
        private ApiKeyStore $keys,
        private Hasher $hasher,
        private Clock $clock,
    ) {}

    public function find(int $id): ?Account
    {
        return $this->store->find($id);
    }

    public function findByUsername(string $username): ?Account
    {
        return $this->store->findByUsername($username);
    }

    /**
     * @return list<Account>
     */
    public function all(): array
    {
        return $this->store->all();
    }

    public function hasOwner(): bool
    {
        return $this->store->owners() > 0;
    }

    /**
     * @param  Permissions|null  $permissions  The boxes ticked; null for the role's preset.
     *
     * @throws AccountException
     */
    public function create(string $username, string $name, #[SensitiveParameter] string $password, Role $role, ?Permissions $permissions = null): Account
    {
        $username = trim($username);

        if (preg_match(self::USERNAME, $username) !== 1) {
            throw new AccountException('username', 'A username has 2 to 64 letters, digits, dots, dashes, underscores or @, and starts with a letter or a digit.');
        }

        if ($this->store->findByUsername($username) !== null) {
            throw new AccountException('username', 'This username is taken.');
        }

        self::assertPassword($password);

        $id = $this->store->insert([
            'username' => $username,
            'name' => $this->name($name, $username),
            'password' => $this->hasher->make($password),
            'role' => $role,
            'permissions' => $role->grant($permissions),
        ], $this->now());

        return $this->store->find($id) ?? throw new AccountException('username', 'The account could not be read back.');
    }

    /**
     * @throws AccountException when it would leave no Owner.
     */
    public function update(Account $account, string $name, Role $role, ?Permissions $permissions = null): Account
    {
        $name = $this->name($name, $account->username);
        $write = fn () => $this->store->update($account->id, $name, $role, $role->grant($permissions), $this->now());

        $role === Role::Owner
            ? $write()
            : $this->unlessLastOwner($account, 'role', 'The last Owner cannot be given another role: make someone else an Owner first.', $write);

        return $this->store->find($account->id) ?? $account;
    }

    /**
     * @throws AccountException when the password is too short or too long.
     */
    public function setPassword(Account $account, #[SensitiveParameter] string $password): void
    {
        self::assertPassword($password);

        $this->store->setPassword($account->id, $this->hasher->make($password), $this->now());
    }

    /**
     * Delete $account and, in the same transaction, the API keys it made,
     * so none of them can come back for a later account given its id.
     *
     * @return list<ApiKey> The keys revoked with it, for the audit log.
     *
     * @throws AccountException when it is the last Owner.
     */
    public function delete(Account $account): array
    {
        $revoked = [];

        $this->unlessLastOwner($account, 'account', 'The last Owner cannot be deleted: make someone else an Owner first.', function () use ($account, &$revoked): void {
            $revoked = $this->keys->deleteForAccount($account->id);
            $this->store->delete($account->id);
        });

        return $revoked;
    }

    public function checkPassword(Account $account, #[SensitiveParameter] string $password): bool
    {
        $hash = $this->store->password($account->id);

        return $hash !== null && $this->hasher->check($password, $hash);
    }

    /**
     * The account $username names, if $password is its password. An
     * unknown username costs one hash check too, against another
     * account's hash, so the time taken does not say whether it exists.
     */
    public function attempt(string $username, #[SensitiveParameter] string $password): ?Account
    {
        $account = mb_strlen($password) > self::MAX_PASSWORD ? null : $this->store->findByUsername(trim($username));

        if ($account === null) {
            $any = $this->store->all()[0] ?? null;

            if ($any !== null) {
                $this->checkPassword($any, $password);
            }

            return null;
        }

        return $this->checkPassword($account, $password) ? $account : null;
    }

    /**
     * A fingerprint of the password hash: a session keeps it, and ends
     * when the password changes.
     */
    public function fingerprint(Account $account): string
    {
        return hash('sha256', (string) $this->store->password($account->id));
    }

    public function recordLogin(Account $account, ?string $ip): void
    {
        $this->store->recordLogin($account->id, $this->now(), $ip);
    }

    /**
     * @throws AccountException
     */
    public static function assertPassword(#[SensitiveParameter] string $password): void
    {
        $length = mb_strlen($password);

        if ($length < self::MIN_PASSWORD) {
            throw new AccountException('password', sprintf('A password has at least %d characters.', self::MIN_PASSWORD));
        }

        if ($length > self::MAX_PASSWORD) {
            throw new AccountException('password', sprintf('A password has at most %d characters.', self::MAX_PASSWORD));
        }
    }

    /**
     * Run $write, which takes away $account's Owner role, unless that
     * leaves no Owner. The check and the write share a transaction that
     * locks the Owners' rows, so two Owners removing each other at once
     * cannot both succeed.
     *
     * @param  callable(): void  $write
     *
     * @throws AccountException
     */
    private function unlessLastOwner(Account $account, string $field, string $message, callable $write): void
    {
        $this->store->transaction(function () use ($account, $field, $message, $write): void {
            $owners = $this->store->lockOwners();

            if ($owners === [$account->id]) {
                throw new AccountException($field, $message);
            }

            $write();
        });
    }

    private function name(string $name, string $username): string
    {
        $name = trim($name);

        if (mb_strlen($name) > self::MAX_NAME) {
            throw new AccountException('name', sprintf('A name has at most %d characters.', self::MAX_NAME));
        }

        return $name === '' ? $username : $name;
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
