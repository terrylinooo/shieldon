<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use Shieldon\Core\Components\Component;
use Shieldon\Core\Components\InvalidComponent;

/**
 * Where the components built in the panel are kept. The firewall reads
 * only() on every request that runs a component, so an implementation
 * should serve it from a cache shared by every server, refresh that
 * cache on every change, and build only the components asked for.
 */
interface ComponentRepository
{
    /**
     * Every component, by id.
     *
     * @return list<Component>
     *
     * @throws InvalidComponent when a stored component does not fit (a row edited by hand).
     */
    public function all(): array;

    /**
     * The stored components among $ids, by id; an id with none is left out.
     *
     * @param  list<int>  $ids
     * @return list<Component>
     *
     * @throws InvalidComponent when one of them does not fit.
     */
    public function only(array $ids): array;

    /**
     * Every stored component that fits, and why each other one does not,
     * by its id: what the panel and the doctor list, so a broken one can
     * be found and deleted.
     *
     * @return array{list<Component>, array<int, string>}
     */
    public function survey(): array;

    /**
     * @throws InvalidComponent when the stored component does not fit.
     */
    public function find(int $id): ?Component;

    /**
     * Store a new component and return it with its id.
     */
    public function add(Component $component): Component;

    /**
     * Replace a stored component (by its id); false when there is none.
     */
    public function update(Component $component): bool;

    /**
     * Delete a component, one that does not fit included; false when there was none.
     */
    public function delete(int $id): bool;

    /**
     * How many components are stored, those that do not fit included.
     */
    public function count(): int;

    /**
     * A hash of every stored component as it stands, which changes with
     * any add, update or delete: the panel sends it back with a change,
     * so a change made meanwhile by someone else is noticed (409).
     */
    public function version(): string;
}
