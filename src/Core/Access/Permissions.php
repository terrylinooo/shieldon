<?php

declare(strict_types=1);

namespace Shieldon\Core\Access;

use InvalidArgumentException;
use Shieldon\Core\Enums\AccessAction;
use Shieldon\Core\Enums\AccessResource;

/**
 * A set of "resource:action" permissions (rules:create, edge:sync), each
 * one of the matrix AccessResource::actions() defines. Kept in matrix
 * order, without duplicates, so two equal sets compare and serialise
 * alike.
 */
final readonly class Permissions
{
    /**
     * @param  list<string>  $list
     */
    private function __construct(private array $list) {}

    /**
     * Every permission of the matrix, in its order.
     *
     * @return list<string>
     */
    public static function matrix(): array
    {
        $all = [];

        foreach (AccessResource::cases() as $resource) {
            foreach ($resource->actions() as $action) {
                $all[] = $resource->permission($action);
            }
        }

        return $all;
    }

    public static function all(): self
    {
        return new self(self::matrix());
    }

    public static function none(): self
    {
        return new self([]);
    }

    /**
     * @param  iterable<mixed>  $permissions
     *
     * @throws InvalidArgumentException when one is not a permission of the matrix.
     */
    public static function of(iterable $permissions): self
    {
        $wanted = [];

        foreach ($permissions as $permission) {
            if (! is_string($permission) || ! self::isValid($permission)) {
                throw new InvalidArgumentException(sprintf(
                    '"%s" is not a permission; use "resource:action", such as "rules:view".',
                    is_string($permission) ? $permission : get_debug_type($permission),
                ));
            }

            $wanted[$permission] = true;
        }

        return new self(array_values(array_filter(self::matrix(), static fn (string $permission): bool => isset($wanted[$permission]))));
    }

    /**
     * Like of(), but drops what is not a permission (a stored set written
     * by an older version, say) instead of refusing it.
     *
     * @param  iterable<mixed>  $permissions
     */
    public static function lenient(iterable $permissions): self
    {
        $valid = [];

        foreach ($permissions as $permission) {
            if (is_string($permission) && self::isValid($permission)) {
                $valid[] = $permission;
            }
        }

        return self::of($valid);
    }

    public static function isValid(string $permission): bool
    {
        return in_array($permission, self::matrix(), true);
    }

    public function allows(AccessResource $resource, AccessAction $action): bool
    {
        return $this->has($resource->permission($action));
    }

    public function has(string $permission): bool
    {
        return in_array($permission, $this->list, true);
    }

    /**
     * Whether every permission of $other is in this set.
     */
    public function contains(self $other): bool
    {
        return array_diff($other->list, $this->list) === [];
    }

    /**
     * This set without any permission on $resources.
     */
    public function without(AccessResource ...$resources): self
    {
        $prefixes = array_map(static fn (AccessResource $resource): string => $resource->value.':', $resources);

        return new self(array_values(array_filter(
            $this->list,
            static function (string $permission) use ($prefixes): bool {
                foreach ($prefixes as $prefix) {
                    if (str_starts_with($permission, $prefix)) {
                        return false;
                    }
                }

                return true;
            },
        )));
    }

    /**
     * The permissions both sets hold.
     */
    public function intersect(self $other): self
    {
        return new self(array_values(array_intersect($this->list, $other->list)));
    }

    public function equals(self $other): bool
    {
        return $this->list === $other->list;
    }

    /**
     * @return list<string>
     */
    public function toArray(): array
    {
        return $this->list;
    }
}
