<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Shieldon\Laravel\Agents\Approval;
use Shieldon\Laravel\Audit\AuditActor;
use Shieldon\Laravel\Auth\ApiKey;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\ApprovalStatus;

/**
 * The agents' requests waiting for a person's approval, and those
 * decided, in the "approvals" table (shieldon_approvals). They belong to
 * the panel's API keys (ApiKeyStore), so the store is Laravel's own too.
 * A request is decided once: decide() moves it from pending in one
 * statement, so two people approving at once cannot both run it.
 */
final readonly class ApprovalStore
{
    public function __construct(
        private ConnectionResolverInterface $db,
        private ?string $connection = null,
        private string $table = 'shieldon_approvals',
    ) {}

    /**
     * @param  array<string, mixed>  $arguments
     */
    public function create(ApiKey $key, AgentWrite $write, array $arguments, ?string $note, ?string $ip, ?string $userAgent, int $now, int $expiresAt): Approval
    {
        $row = [
            'api_key_id' => $key->id,
            'key_id' => $key->keyId,
            'key_name' => $key->name,
            'user_id' => $key->userId,
            'tool' => $write->value,
            'arguments' => json_encode($arguments, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES),
            'note' => $note,
            'status' => ApprovalStatus::Pending->value,
            'ip' => $ip,
            'user_agent' => $userAgent === null ? null : mb_substr($userAgent, 0, 512),
            'expires_at' => $expiresAt,
            'created_at' => $now,
        ];

        return $this->fromRow((object) ['id' => $this->query()->insertGetId($row), ...$row, 'result' => null, 'decided_by_id' => null, 'decided_by_name' => null, 'decided_at' => null]);
    }

    public function find(int $id): ?Approval
    {
        $row = $this->query()->where('id', $id)->first();

        return $row === null ? null : $this->fromRow($row);
    }

    /**
     * Newest first; only those still waiting at $now when $pending.
     *
     * @return list<Approval>
     */
    public function list(bool $pending, int $now, int $limit, int $offset): array
    {
        return array_values($this->filtered($pending, $now)->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->offset($offset)->get()->map($this->fromRow(...))->all());
    }

    public function count(bool $pending, int $now): int
    {
        return $this->filtered($pending, $now)->count();
    }

    /**
     * How many requests of the key with row id $apiKeyId wait at $now.
     */
    public function waiting(int $apiKeyId, int $now): int
    {
        return $this->filtered(true, $now)->where('api_key_id', $apiKeyId)->count();
    }

    /**
     * Move a request still waiting at $now to $status, decided by
     * $decider; false when it was decided meanwhile or has expired.
     */
    public function decide(int $id, ApprovalStatus $status, AuditActor $decider, int $now): bool
    {
        return $this->filtered(true, $now)->where('id', $id)->update([
            'status' => $status->value,
            'decided_by_id' => $decider->id === null ? null : mb_substr($decider->id, 0, 64),
            'decided_by_name' => mb_substr($decider->name, 0, 191),
            'decided_at' => $now,
        ]) === 1;
    }

    /**
     * What came of an approved request: done (Approved) or not (Failed).
     *
     * @param  array<string, mixed>  $result
     */
    public function finish(int $id, ApprovalStatus $status, array $result): void
    {
        $this->query()->where('id', $id)->update([
            'status' => $status->value,
            'result' => json_encode($result, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ]);
    }

    /**
     * Delete the requests decided, or expired, before $before.
     */
    public function prune(int $before): int
    {
        return $this->query()
            ->where(static function (Builder $query) use ($before): void {
                $query->where(static fn (Builder $decided): Builder => $decided->where('status', '!=', ApprovalStatus::Pending->value)->where('decided_at', '<', $before))
                    ->orWhere(static fn (Builder $expired): Builder => $expired->where('status', ApprovalStatus::Pending->value)->where('expires_at', '<', $before));
            })
            ->delete();
    }

    private function filtered(bool $pending, int $now): Builder
    {
        $query = $this->query();

        return $pending ? $query->where('status', ApprovalStatus::Pending->value)->where('expires_at', '>', $now) : $query;
    }

    private function fromRow(object $row): Approval
    {
        /** @var object{id: int|string, api_key_id: int|string, key_id: string, key_name: string, user_id: int|string, tool: string, arguments: string, note: ?string, status: string, result: ?string, ip: ?string, user_agent: ?string, decided_by_id: ?string, decided_by_name: ?string, decided_at: int|string|null, expires_at: int|string, created_at: int|string} $row */
        $arguments = json_decode($row->arguments, true);
        $result = $row->result === null ? null : json_decode($row->result, true);

        return new Approval(
            id: (int) $row->id,
            apiKeyId: (int) $row->api_key_id,
            keyId: $row->key_id,
            keyName: $row->key_name,
            userId: (int) $row->user_id,
            write: AgentWrite::from($row->tool),
            arguments: is_array($arguments) ? $arguments : [],
            note: $row->note,
            status: ApprovalStatus::from($row->status),
            result: is_array($result) ? $result : null,
            ip: $row->ip,
            userAgent: $row->user_agent,
            decidedById: $row->decided_by_id,
            decidedByName: $row->decided_by_name,
            decidedAt: $row->decided_at === null ? null : (int) $row->decided_at,
            expiresAt: (int) $row->expires_at,
            createdAt: (int) $row->created_at,
        );
    }

    private function query(): Builder
    {
        return $this->db->connection($this->connection)->table($this->table);
    }
}
