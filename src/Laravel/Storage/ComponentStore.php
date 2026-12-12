<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Shieldon\Core\Components\Component;
use Shieldon\Core\Components\InvalidComponent;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\ComponentRepository;
use Throwable;

/**
 * The components built in the panel, in the "components" table
 * (shieldon_components), one row each, conditions as JSON.
 *
 * The rows are kept in the settings cache store for the settings'
 * cache_ttl, with a version (a hash of the rows): a miss reads the table
 * once and adds them, and every change writes the new rows over them,
 * so every server sharing the cache runs the change from its next
 * request. A component is built from its row once per process and
 * version, and only when asked for (only()), so a long-running worker
 * checks the conditions of the components switched on once, not on
 * every request.
 *
 * Like the settings, rows that cannot be read fail the request rather
 * than letting it through unchecked, and a row edited by hand that does
 * not fit is refused, naming it, when it is asked for; survey() lists it
 * instead, so the panel can delete it.
 */
final class ComponentStore implements ComponentRepository
{
    public const CACHE_KEY = 'shieldon:components';

    /**
     * The components built in this process, for the version of the rows
     * they were built from: by id, a Component or why the row does not fit.
     *
     * @var array{version: string, built: array<int, Component|InvalidComponent>}|null
     */
    private static ?array $memo = null;

    /**
     * @param  ?Cache  $cache  Where the rows are kept for $ttl seconds; null reads the table every time.
     */
    public function __construct(
        private readonly ConnectionResolverInterface $db,
        private readonly Clock $clock,
        private readonly ?Cache $cache = null,
        private readonly int $ttl = 3600,
        private readonly ?string $connection = null,
        private readonly string $table = 'shieldon_components',
    ) {}

    public function all(): array
    {
        $entry = $this->entry();

        return array_map(fn (array $row): Component => $this->built($entry['version'], $row), array_values($entry['rows']));
    }

    public function only(array $ids): array
    {
        $entry = $this->entry();
        $components = [];

        foreach (array_unique($ids) as $id) {
            if (isset($entry['rows'][$id])) {
                $components[$id] = $this->built($entry['version'], $entry['rows'][$id]);
            }
        }

        ksort($components);

        return array_values($components);
    }

    public function survey(): array
    {
        $entry = $this->entry();
        $components = [];
        $broken = [];

        foreach ($entry['rows'] as $id => $row) {
            try {
                $components[] = $this->built($entry['version'], $row);
            } catch (InvalidComponent $e) {
                $broken[$id] = $e->getMessage();
            }
        }

        return [$components, $broken];
    }

    public function find(int $id): ?Component
    {
        return $this->only([$id])[0] ?? null;
    }

    public function count(): int
    {
        return count($this->entry()['rows']);
    }

    public function version(): string
    {
        return $this->entry()['version'];
    }

    /**
     * Forget the components built in this process, so the next read
     * builds them again.
     *
     * @internal For tests.
     */
    public static function forgetBuilt(): void
    {
        self::$memo = null;
    }

    public function add(Component $component): Component
    {
        $now = $this->clock->now()->getTimestamp();
        $id = (int) $this->query()->insertGetId([...$this->columns($component), 'created_at' => $now, 'updated_at' => $now]);
        $this->refresh();

        return $component->withId($id);
    }

    public function update(Component $component): bool
    {
        if ($component->id === null) {
            return false;
        }

        $updated = $this->query()->where('id', $component->id)->update([
            ...$this->columns($component),
            'updated_at' => $this->clock->now()->getTimestamp(),
        ]);
        $this->refresh();

        return $updated > 0;
    }

    public function delete(int $id): bool
    {
        $deleted = $this->query()->where('id', $id)->delete();
        $this->refresh();

        return $deleted > 0;
    }

    /**
     * Read the table again and put the rows in the cache, over what a
     * request may have added meanwhile. Should that fail, the entry is
     * dropped so the next request reads the table itself.
     */
    public function refresh(): void
    {
        if ($this->cache === null) {
            return;
        }

        try {
            $this->cache->put(self::CACHE_KEY, $this->read(), $this->ttl);
        } catch (Throwable $e) {
            $this->cache->forget(self::CACHE_KEY);

            throw $e;
        }
    }

    /**
     * The rows by id, and their version, from the cache or the table.
     *
     * @return array{version: string, rows: array<int, array<string, mixed>>}
     */
    private function entry(): array
    {
        $entry = $this->cache?->get(self::CACHE_KEY);

        // Anything but what read() writes (a corrupt entry) is read again.
        // add() leaves rows a change wrote meanwhile in place.
        if (! is_array($entry) || ! is_string($entry['version'] ?? null) || ! is_array($entry['rows'] ?? null)) {
            $entry = $this->read();
            $this->cache?->add(self::CACHE_KEY, $entry, $this->ttl);
        }

        /** @var array{version: string, rows: array<int, array<string, mixed>>} $entry */
        return $entry;
    }

    /**
     * @return array{version: string, rows: array<int, array<string, mixed>>}
     */
    private function read(): array
    {
        $rows = [];

        foreach ($this->query()->orderBy('id')->get(['id', 'name', 'description', 'match', 'action', 'conditions']) as $row) {
            $row = (array) $row;
            $conditions = is_string($row['conditions'] ?? null) ? json_decode($row['conditions'], true) : null;
            $rows[(int) $row['id']] = [...$row, 'conditions' => $conditions];
        }

        return ['version' => hash('xxh128', serialize($rows)), 'rows' => $rows];
    }

    /**
     * The component a row holds, built once per process and version.
     *
     * @param  array<string, mixed>  $row
     *
     * @throws InvalidComponent when the row does not fit.
     */
    private function built(string $version, array $row): Component
    {
        if (self::$memo === null || self::$memo['version'] !== $version) {
            self::$memo = ['version' => $version, 'built' => []];
        }

        $id = is_numeric($row['id'] ?? null) ? (int) $row['id'] : 0;
        $built = self::$memo['built'][$id] ??= self::component($id, $row);

        return $built instanceof Component ? $built : throw $built;
    }

    /**
     * @param  array<string, mixed>  $row
     */
    private static function component(int $id, array $row): Component|InvalidComponent
    {
        try {
            return Component::fromArray($row, $id);
        } catch (InvalidComponent $e) {
            return new InvalidComponent(sprintf('Component %d in the components table does not fit: %s', $id, $e->getMessage()), $e->field, $e);
        }
    }

    /**
     * @return array<string, string>
     */
    private function columns(Component $component): array
    {
        $data = $component->toArray();

        return [
            'name' => $data['name'],
            'description' => $data['description'],
            'match' => $data['match'],
            'action' => $data['action'],
            'conditions' => json_encode($data['conditions'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
    }

    private function query(): Builder
    {
        return $this->db->connection($this->connection)->table($this->table);
    }
}
