<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Closure;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Auth\Account;

/**
 * The panel's accounts, in the "users" table (shieldon_users). Accounts
 * are how the Laravel panel is reached, not a firewall use case, so the
 * store is Laravel's own, as LogoStore is; Accounts and TwoFactor hold
 * the rules about them.
 *
 * A username is stored in lower case. Secrets go in already hashed or
 * sealed, and come out only through the methods named after them.
 */
final readonly class AccountStore
{
    public function __construct(
        private ConnectionResolverInterface $db,
        private ?string $connection = null,
        private string $table = 'shieldon_users',
    ) {}

    public function find(int $id): ?Account
    {
        return $this->account($this->query()->where('id', $id)->first());
    }

    public function findByUsername(string $username): ?Account
    {
        return $this->account($this->query()->where('username', mb_strtolower($username))->first());
    }

    /**
     * Every account, by username.
     *
     * @return list<Account>
     */
    public function all(): array
    {
        return array_values($this->query()->orderBy('username')->get()->map($this->fromRow(...))->all());
    }

    public function owners(): int
    {
        return $this->query()->where('role', Role::Owner->value)->count();
    }

    /**
     * The Owners' ids, their rows locked until the transaction ends, so
     * two requests cannot each demote or delete a different last Owner.
     *
     * @return list<int>
     */
    public function lockOwners(): array
    {
        return array_values(array_map(intval(...), $this->query()->where('role', Role::Owner->value)->lockForUpdate()->pluck('id')->all()));
    }

    /**
     * @param  Closure(): void  $work
     */
    public function transaction(Closure $work): void
    {
        $this->db->connection($this->connection)->transaction(static function () use ($work): void {
            $work();
        });
    }

    /**
     * @param  array{username: string, name: string, password: string, role: Role, permissions: Permissions}  $account
     */
    public function insert(array $account, int $now): int
    {
        return (int) $this->query()->insertGetId([
            'username' => mb_strtolower($account['username']),
            'name' => $account['name'],
            'password' => $account['password'],
            'role' => $account['role']->value,
            'permissions' => json_encode($account['permissions']->toArray(), JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function update(int $id, string $name, Role $role, Permissions $permissions, int $now): void
    {
        $this->query()->where('id', $id)->update([
            'name' => $name,
            'role' => $role->value,
            'permissions' => json_encode($permissions->toArray(), JSON_THROW_ON_ERROR),
            'updated_at' => $now,
        ]);
    }

    public function delete(int $id): void
    {
        $this->query()->where('id', $id)->delete();
    }

    public function password(int $id): ?string
    {
        $hash = $this->query()->where('id', $id)->value('password');

        return is_string($hash) ? $hash : null;
    }

    public function setPassword(int $id, string $hash, int $now): void
    {
        $this->query()->where('id', $id)->update(['password' => $hash, 'updated_at' => $now]);
    }

    /**
     * The second factor as stored: the sealed secret, whether it is
     * confirmed, the recovery codes' hashes and the last step used.
     *
     * @return array{secret: ?string, confirmed: bool, recovery: list<string>, last_step: ?int}
     */
    public function twoFactor(int $id): array
    {
        $row = $this->query()->where('id', $id)->first(['two_factor_secret', 'two_factor_confirmed_at', 'two_factor_recovery_codes', 'two_factor_last_step']);
        $recovery = json_decode(is_string($row?->two_factor_recovery_codes) ? $row->two_factor_recovery_codes : '[]', true);

        return [
            'secret' => is_string($row?->two_factor_secret) ? $row->two_factor_secret : null,
            'confirmed' => $row?->two_factor_confirmed_at !== null,
            'recovery' => is_array($recovery) ? array_values(array_filter($recovery, is_string(...))) : [],
            'last_step' => is_numeric($row?->two_factor_last_step) ? (int) $row->two_factor_last_step : null,
        ];
    }

    /**
     * @param  array{secret?: ?string, confirmed_at?: ?int, recovery?: list<string>|null, last_step?: ?int}  $values
     */
    public function setTwoFactor(int $id, array $values, int $now): void
    {
        $row = ['updated_at' => $now];

        if (array_key_exists('secret', $values)) {
            $row['two_factor_secret'] = $values['secret'];
        }

        if (array_key_exists('confirmed_at', $values)) {
            $row['two_factor_confirmed_at'] = $values['confirmed_at'];
        }

        if (array_key_exists('recovery', $values)) {
            $row['two_factor_recovery_codes'] = $values['recovery'] === null ? null : json_encode($values['recovery'], JSON_THROW_ON_ERROR);
        }

        if (array_key_exists('last_step', $values)) {
            $row['two_factor_last_step'] = $values['last_step'];
        }

        $this->query()->where('id', $id)->update($row);
    }

    /**
     * Move the last step used forward, only if it is later than the one
     * stored: of two requests with the same code, one wins.
     */
    public function useStep(int $id, int $step): bool
    {
        return $this->query()
            ->where('id', $id)
            ->where(static fn (Builder $query) => $query->whereNull('two_factor_last_step')->orWhere('two_factor_last_step', '<', $step))
            ->update(['two_factor_last_step' => $step]) === 1;
    }

    /**
     * Replace the recovery codes only if they are still $before: a code
     * used twice at once works once.
     *
     * @param  list<string>  $before
     * @param  list<string>  $after
     */
    public function swapRecovery(int $id, array $before, array $after): bool
    {
        return $this->query()
            ->where('id', $id)
            ->where('two_factor_recovery_codes', json_encode($before, JSON_THROW_ON_ERROR))
            ->update(['two_factor_recovery_codes' => json_encode($after, JSON_THROW_ON_ERROR)]) === 1;
    }

    public function recordLogin(int $id, int $now, ?string $ip): void
    {
        $this->query()->where('id', $id)->update(['last_login_at' => $now, 'last_login_ip' => $ip]);
    }

    private function account(?object $row): ?Account
    {
        return $row === null ? null : $this->fromRow($row);
    }

    private function fromRow(object $row): Account
    {
        /** @var object{id: int|string, username: string, name: string, role: string, permissions: string, two_factor_confirmed_at: int|string|null, last_login_at: int|string|null, last_login_ip: ?string, created_at: int|string} $row */
        $role = Role::tryFrom($row->role) ?? Role::Viewer;
        $permissions = json_decode($row->permissions, true);

        return new Account(
            id: (int) $row->id,
            username: $row->username,
            name: $row->name,
            role: $role,
            permissions: $role->grant(Permissions::lenient(is_array($permissions) ? $permissions : [])),
            twoFactor: $row->two_factor_confirmed_at !== null,
            lastLoginAt: $row->last_login_at === null ? null : (int) $row->last_login_at,
            lastLoginIp: $row->last_login_ip,
            createdAt: (int) $row->created_at,
        );
    }

    private function query(): Builder
    {
        return $this->db->connection($this->connection)->table($this->table);
    }
}
