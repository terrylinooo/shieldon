<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\Pdo;

use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Storage\SettingValues;

/**
 * A SettingsRepository in a SQL database, one row per key, values as JSON.
 */
final readonly class PdoSettingsRepository implements SettingsRepository
{
    public function __construct(private Database $db) {}

    public function all(): array
    {
        $values = [];

        foreach ($this->db->run("SELECT name, value FROM {$this->table()}")->fetchAll() as $row) {
            if (is_array($row) && is_string($row['name']) && is_string($row['value'])) {
                $values[$row['name']] = SettingValues::decode($row['value']);
            }
        }

        ksort($values, SORT_STRING);

        return $values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->db->value(
            "SELECT value FROM {$this->table()} WHERE name = ?",
            [SettingValues::assertKey($key)],
        );

        return is_string($value) ? SettingValues::decode($value) : $default;
    }

    public function put(array $values): void
    {
        $encoded = SettingValues::encodeAll($values);

        if ($encoded === []) {
            return;
        }

        $sql = $this->db->dialect->upsert($this->table(), ['name', 'value'], ['name'], ['value']);

        $this->db->atomically(function () use ($encoded, $sql): void {
            foreach ($encoded as $key => $json) {
                $this->db->run($sql, [$key, $json]);
            }
        });
    }

    public function forget(string ...$keys): void
    {
        $keys = array_map(SettingValues::assertKey(...), array_values($keys));

        if ($keys === []) {
            return;
        }

        $this->db->run(
            sprintf('DELETE FROM %s WHERE name IN (%s)', $this->table(), implode(', ', array_fill(0, count($keys), '?'))),
            $keys,
        );
    }

    private function table(): string
    {
        return $this->db->table('settings');
    }
}
