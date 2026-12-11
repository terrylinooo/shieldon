<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Shieldon\Laravel\Audit\AuditActor;
use Shieldon\Laravel\Audit\AuditEntry;
use Shieldon\Laravel\Audit\AuditQuery;
use Shieldon\Laravel\Enums\AuditActorType;

/**
 * The audit log, in the "audit" table (shieldon_audit). It records who
 * used the Laravel panel and its Artisan commands, whose accounts live
 * in Laravel's own AccountStore, so the store is Laravel's own too.
 * Entries are only added, read and pruned: none is ever changed.
 */
final readonly class AuditStore
{
    public function __construct(
        private ConnectionResolverInterface $db,
        private ?string $connection = null,
        private string $table = 'shieldon_audit',
    ) {}

    /**
     * @param  array<array-key, mixed>|null  $before
     * @param  array<array-key, mixed>|null  $after
     */
    public function add(
        AuditActor $actor,
        string $event,
        string $resource,
        ?string $target,
        ?array $before,
        ?array $after,
        ?string $ip,
        ?string $userAgent,
        int $now,
    ): int {
        return (int) $this->table()->insertGetId([
            'actor_type' => $actor->type->value,
            'actor_id' => $actor->id === null ? null : mb_substr($actor->id, 0, 64),
            'actor_name' => mb_substr($actor->name, 0, 191),
            'event' => $event,
            'resource' => $resource,
            'target' => $target === null ? null : mb_substr($target, 0, 255),
            'before' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'after' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            'ip' => $ip === null ? null : mb_substr($ip, 0, 45),
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
            'created_at' => $now,
        ]);
    }

    /**
     * The entries $query picks, newest first.
     *
     * @return list<AuditEntry>
     */
    public function query(AuditQuery $query): array
    {
        return array_values($this->filtered($query)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($query->limit)
            ->offset($query->offset)
            ->get()
            ->map($this->fromRow(...))
            ->all());
    }

    public function count(AuditQuery $query): int
    {
        return $this->filtered($query)->count();
    }

    /**
     * Delete the entries recorded before $before (Unix seconds).
     */
    public function prune(int $before): int
    {
        return $this->table()->where('created_at', '<', $before)->delete();
    }

    private function filtered(AuditQuery $query): Builder
    {
        $builder = $this->table();

        if ($query->actor !== null && $query->actor !== '') {
            // Part of the name, in any case, matched as text: "%" and "_"
            // are escaped, with an escape character every database takes.
            $builder->whereRaw("lower(actor_name) like ? escape '!'", ['%'.strtr(mb_strtolower($query->actor), ['!' => '!!', '%' => '!%', '_' => '!_']).'%']);
        }

        if ($query->resource !== null) {
            $builder->where('resource', $query->resource);
        }

        if ($query->event !== null) {
            $builder->where('event', $query->event);
        }

        if ($query->since !== null) {
            $builder->where('created_at', '>=', $query->since);
        }

        if ($query->until !== null) {
            $builder->where('created_at', '<', $query->until);
        }

        return $builder;
    }

    private function fromRow(object $row): AuditEntry
    {
        /** @var object{id: int|string, actor_type: string, actor_id: ?string, actor_name: string, event: string, resource: string, target: ?string, before: ?string, after: ?string, ip: ?string, user_agent: ?string, created_at: int|string} $row */
        return new AuditEntry(
            (int) $row->id,
            new AuditActor(AuditActorType::tryFrom($row->actor_type) ?? AuditActorType::Guest, $row->actor_id, $row->actor_name),
            $row->event,
            $row->resource,
            $row->target,
            self::decode($row->before),
            self::decode($row->after),
            $row->ip,
            $row->user_agent,
            (int) $row->created_at,
        );
    }

    /**
     * @return array<array-key, mixed>|null
     */
    private static function decode(?string $json): ?array
    {
        $value = $json === null ? null : json_decode($json, true);

        return is_array($value) ? $value : null;
    }

    private function table(): Builder
    {
        return $this->db->connection($this->connection)->table($this->table);
    }
}
