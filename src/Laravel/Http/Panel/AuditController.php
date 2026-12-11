<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use DateTimeImmutable;
use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule as Valid;
use Shieldon\Laravel\Audit\AuditQuery;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Storage\AuditStore;

/**
 * GET shieldon.panel.api.audit?actor=&resource=&event=&since=&until=&page=&per_page=
 *
 * The audit log, newest first (audit:view). "actor" matches part of the
 * name an entry was recorded under, in any case; "resource" and "event"
 * are AuditEvent's; "since" (inclusive) and "until" (exclusive) are ISO
 * 8601 times, as on the logs.
 */
final readonly class AuditController
{
    public const MAX_PER_PAGE = 100;

    private const ISO_8601 = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

    public function __construct(
        private AuditStore $store,
        private Validation $validation,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $input = $this->validation->make($request->query(), [
            'actor' => ['nullable', 'string', 'max:191'],
            'resource' => ['nullable', Valid::in(AuditEvent::resources())],
            'event' => ['nullable', Valid::enum(AuditEvent::class)],
            'since' => ['nullable', 'string', 'regex:'.self::ISO_8601, 'date'],
            'until' => ['nullable', 'string', 'regex:'.self::ISO_8601, 'date'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ])->validate();

        $page = (int) ($input['page'] ?? 1);
        $perPage = (int) ($input['per_page'] ?? 25);
        $query = new AuditQuery(
            actor: isset($input['actor']) ? trim((string) $input['actor']) : null,
            resource: isset($input['resource']) ? (string) $input['resource'] : null,
            event: isset($input['event']) ? (string) $input['event'] : null,
            since: self::time($input['since'] ?? null),
            until: self::time($input['until'] ?? null),
            limit: $perPage,
            offset: ($page - 1) * $perPage,
        );

        return new JsonResponse([
            'data' => array_map(Json::audit(...), $this->store->query($query)),
            'meta' => Json::paging($this->store->count($query), $page, $perPage),
        ]);
    }

    /**
     * The "date" rule is strtotime()'s test, the parser DateTimeImmutable
     * uses, so this never fails to parse.
     */
    private static function time(mixed $value): ?int
    {
        return is_string($value) && $value !== '' ? (new DateTimeImmutable($value))->getTimestamp() : null;
    }
}
