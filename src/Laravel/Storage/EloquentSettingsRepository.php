<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Database\Eloquent\Builder;
use Shieldon\Core\Contracts\SettingsRepository;
use Shieldon\Core\Storage\SettingValues;
use Shieldon\Laravel\Storage\Models\SettingRecord;

/**
 * A SettingsRepository on a Laravel database connection, through Eloquent:
 * one row per key, values as JSON.
 */
final readonly class EloquentSettingsRepository implements SettingsRepository
{
    public function __construct(
        private ?string $connection = null,
        private string $table = 'shieldon_settings',
    ) {}

    public function all(): array
    {
        $values = [];

        foreach ($this->query()->get() as $record) {
            $values[$record->name] = SettingValues::decode($record->value);
        }

        ksort($values, SORT_STRING);

        return $values;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $value = $this->query()->whereKey(SettingValues::assertKey($key))->value('value');

        return is_string($value) ? SettingValues::decode($value) : $default;
    }

    public function put(array $values): void
    {
        $rows = [];

        foreach (SettingValues::encodeAll($values) as $key => $json) {
            $rows[] = ['name' => $key, 'value' => $json];
        }

        if ($rows !== []) {
            // One statement, so either every value is written or none.
            $this->query()->upsert($rows, ['name'], ['value']);
        }
    }

    public function forget(string ...$keys): void
    {
        $keys = array_map(SettingValues::assertKey(...), array_values($keys));

        if ($keys !== []) {
            $this->query()->whereKey($keys)->delete();
        }
    }

    /**
     * @return Builder<SettingRecord>
     */
    private function query(): Builder
    {
        $model = new SettingRecord;
        $model->setConnection($this->connection);
        $model->setTable($this->table);

        return $model->newQuery();
    }
}
