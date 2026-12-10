<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use DateTimeImmutable;
use Exception;
use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule as Valid;
use Illuminate\Validation\ValidationException;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Core\Net\IpAddress;

/**
 * GET shieldon.panel.api.logs?ip=&action=&reason=&since=&until=&page=&per_page=
 *
 * The log, newest first. "since" (inclusive) and "until" (exclusive) are
 * ISO 8601 times, for example 2026-12-01T00:00:00+08:00.
 */
final readonly class LogController
{
    public const MAX_PER_PAGE = 100;

    /**
     * A date, or a date and time with an optional offset: "since" and
     * "until" are ISO 8601, not the relative words ("tomorrow", "+1 day")
     * PHP's date parser would also take.
     */
    private const ISO_8601 = '/^\d{4}-\d{2}-\d{2}(T\d{2}:\d{2}(:\d{2}(\.\d{1,6})?)?(Z|[+-]\d{2}:?\d{2})?)?$/';

    public function __construct(
        private LogRepository $logs,
        private Validation $validation,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        $input = $this->validation->make($request->query(), [
            'ip' => ['nullable', 'string', 'ip'],
            'action' => ['nullable', Valid::enum(Action::class)],
            'reason' => ['nullable', Valid::enum(Reason::class)],
            'since' => ['nullable', 'string', 'regex:'.self::ISO_8601, 'date'],
            'until' => ['nullable', 'string', 'regex:'.self::ISO_8601, 'date'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ])->validate();

        $page = (int) ($input['page'] ?? 1);
        $perPage = (int) ($input['per_page'] ?? 25);
        $ip = isset($input['ip']) ? (string) $input['ip'] : null;

        if ($ip !== null && IpAddress::canonical($ip) === null) {
            throw ValidationException::withMessages(['ip' => sprintf('"%s" is not a valid IP address.', $ip)]);
        }

        $query = new LogQuery(
            ip: $ip,
            action: isset($input['action']) ? Action::from((string) $input['action']) : null,
            reason: isset($input['reason']) ? Reason::from((string) $input['reason']) : null,
            since: self::time('since', $input['since'] ?? null),
            until: self::time('until', $input['until'] ?? null),
            limit: $perPage,
            offset: ($page - 1) * $perPage,
        );

        return new JsonResponse([
            'data' => array_map(Json::log(...), $this->logs->query($query)),
            'meta' => Json::paging($this->logs->count($query), $page, $perPage),
        ]);
    }

    private static function time(string $field, mixed $value): ?DateTimeImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (Exception) {
            throw ValidationException::withMessages([$field => sprintf('The %s field must be a valid date.', $field)]);
        }
    }
}
