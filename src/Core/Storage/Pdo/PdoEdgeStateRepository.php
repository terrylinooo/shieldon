<?php

declare(strict_types=1);

namespace Shieldon\Core\Storage\Pdo;

use DateTimeImmutable;
use PDO;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Edge\EdgeSyncRecord;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Storage\EdgeStateValues;

/**
 * An EdgeStateRepository in a SQL database: one row per provider in
 * "edge_syncs", one per entry a provider holds in "edge_entries".
 *
 * The entries are brought to the new set by their difference, so a run
 * that changed nothing writes nothing but its summary.
 */
final readonly class PdoEdgeStateRepository implements EdgeStateRepository
{
    private const COLUMNS = ['name', 'provider', 'synced_at', 'added', 'removed', 'unchanged', 'duplicates', 'over_cap', 'held', 'excluded', 'error'];

    public function __construct(private Database $db) {}

    public function record(EdgeSyncResult $result, DateTimeImmutable $at): void
    {
        $name = EdgeStateValues::assertName($result->name);

        if ($result->dryRun) {
            return;
        }

        $record = EdgeSyncRecord::fromResult($result, $at);
        $sql = $this->db->dialect->upsert($this->db->table('edge_syncs'), self::COLUMNS, ['name'], array_slice(self::COLUMNS, 1));

        $this->db->atomically(function () use ($name, $record, $result, $sql): void {
            $this->db->run($sql, [
                $name, $record->provider, $record->syncedAt->getTimestamp(), $record->added, $record->removed, $record->unchanged,
                $record->duplicates, $record->overCap, $record->held, EdgeStateValues::encodeExcluded($record->excluded), $record->error,
            ]);

            if ($result->held !== null) {
                $this->replaceHeld($name, $result->held);
            }
        });
    }

    public function syncs(): array
    {
        $records = [];

        foreach ($this->db->run(sprintf('SELECT %s FROM %s ORDER BY name', implode(', ', self::COLUMNS), $this->db->table('edge_syncs')))->fetchAll() as $row) {
            if (is_array($row)) {
                $records[] = self::fromRow($row);
            }
        }

        return $records;
    }

    public function holders(array $cidrs): array
    {
        $holders = [];

        foreach (array_chunk(array_values(array_unique($cidrs)), EdgeStateValues::CHUNK) as $chunk) {
            $rows = $this->db->run(
                sprintf('SELECT name, cidr FROM %s WHERE cidr IN (%s)', $this->db->table('edge_entries'), self::marks($chunk)),
                $chunk,
            )->fetchAll();

            foreach ($rows as $row) {
                if (is_array($row)) {
                    $holders[(string) $row['cidr']][] = (string) $row['name'];
                }
            }
        }

        return EdgeStateValues::sorted($holders);
    }

    public function entries(string $name, string $search = '', int $limit = 100, int $offset = 0): array
    {
        [$where, $params] = $this->matching($name, $search);

        if ($where === null) {
            return [];
        }

        return array_values(array_map('strval', $this->db->run(
            sprintf('SELECT cidr FROM %s WHERE %s ORDER BY cidr LIMIT %d OFFSET %d', $this->db->table('edge_entries'), $where, max(0, $limit), max(0, $offset)),
            $params,
        )->fetchAll(PDO::FETCH_COLUMN)));
    }

    public function countEntries(string $name, string $search = ''): int
    {
        [$where, $params] = $this->matching($name, $search);

        return $where === null ? 0 : (int) $this->db->run(
            sprintf('SELECT COUNT(*) FROM %s WHERE %s', $this->db->table('edge_entries'), $where),
            $params,
        )->fetchColumn();
    }

    /**
     * @return array{?string, list<string>} The condition (null: nothing matches) and its parameters.
     */
    private function matching(string $name, string $search): array
    {
        $search = EdgeStateValues::search($search);

        return match ($search) {
            null => [null, []],
            '' => ['name = ?', [$name]],
            default => ['name = ? AND cidr LIKE ?', [$name, '%'.$search.'%']],
        };
    }

    public function keepOnly(array $names): void
    {
        $names = array_values(array_unique($names));

        $this->db->atomically(function () use ($names): void {
            foreach (['edge_syncs', 'edge_entries'] as $table) {
                $this->db->run(
                    $names === []
                        ? sprintf('DELETE FROM %s', $this->db->table($table))
                        : sprintf('DELETE FROM %s WHERE name NOT IN (%s)', $this->db->table($table), self::marks($names)),
                    $names,
                );
            }
        });
    }

    /**
     * @param  list<string>  $held
     */
    private function replaceHeld(string $name, array $held): void
    {
        $table = $this->db->table('edge_entries');
        $stored = array_values(array_map('strval', $this->db->run("SELECT cidr FROM {$table} WHERE name = ?", [$name])->fetchAll(PDO::FETCH_COLUMN)));
        [$delete, $insert] = EdgeStateValues::diff($stored, $held);

        foreach (array_chunk($delete, EdgeStateValues::CHUNK) as $chunk) {
            $this->db->run(sprintf('DELETE FROM %s WHERE name = ? AND cidr IN (%s)', $table, self::marks($chunk)), [$name, ...$chunk]);
        }

        foreach (array_chunk($insert, EdgeStateValues::CHUNK) as $chunk) {
            $params = [];

            foreach ($chunk as $cidr) {
                array_push($params, $name, $cidr);
            }

            $this->db->run(
                sprintf('INSERT INTO %s (name, cidr) VALUES %s', $table, implode(', ', array_fill(0, count($chunk), '(?, ?)'))),
                $params,
            );
        }
    }

    /**
     * @param  array<array-key, mixed>  $row
     */
    private static function fromRow(array $row): EdgeSyncRecord
    {
        return new EdgeSyncRecord(
            (string) $row['name'],
            (string) $row['provider'],
            Timestamp::at((int) $row['synced_at']),
            (int) $row['added'],
            (int) $row['removed'],
            (int) $row['unchanged'],
            (int) $row['duplicates'],
            EdgeStateValues::decodeExcluded((string) $row['excluded']),
            (int) $row['over_cap'],
            $row['error'] === null ? null : (string) $row['error'],
            $row['held'] === null ? null : (int) $row['held'],
        );
    }

    /**
     * @param  list<string>  $values
     */
    private static function marks(array $values): string
    {
        return implode(', ', array_fill(0, count($values), '?'));
    }
}
