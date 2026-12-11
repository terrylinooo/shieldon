<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Shieldon\Core\Enums\Role;

/**
 * The roles an Owner requires two-factor authentication of, kept in the
 * "files" table (shieldon_files) beside the logo, as JSON. Not a setting:
 * only Owners change it (users:update), and the firewall never reads it.
 *
 * An account of such a role without it is sent to the setup screen right
 * after its password, and can do nothing else until it is on.
 */
final readonly class TwoFactorPolicy
{
    public const NAME = 'panel.two-factor-policy';

    public function __construct(
        private ConnectionResolverInterface $db,
        private ?string $connection = null,
        private string $table = 'shieldon_files',
    ) {}

    /**
     * @return list<Role>
     */
    public function roles(): array
    {
        $content = $this->query()->where('name', self::NAME)->value('content');
        $roles = json_decode(is_string($content) ? $content : '[]', true);

        return array_values(array_filter(
            Role::cases(),
            static fn (Role $role): bool => is_array($roles) && in_array($role->value, $roles, true),
        ));
    }

    /**
     * @param  list<Role>  $roles
     */
    public function put(array $roles, int $now): void
    {
        $this->query()->upsert([[
            'name' => self::NAME,
            'type' => 'application/json',
            'content' => json_encode(array_values(array_unique(array_map(static fn (Role $role): string => $role->value, $roles))), JSON_THROW_ON_ERROR),
            'updated_at' => $now,
        ]], ['name'], ['type', 'content', 'updated_at']);
    }

    public function requires(Account $account): bool
    {
        return in_array($account->role, $this->roles(), true);
    }

    private function query(): Builder
    {
        return $this->db->connection($this->connection)->table($this->table);
    }
}
