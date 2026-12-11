<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Http\EdgeRanges;
use Shieldon\Core\Http\ProxyRanges;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Core\Net\IpRange;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Edge\EdgeRangesEditor;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Storage\EdgeRangesStore;
use Throwable;

/**
 * shieldon.panel.api.edge.ranges.*: the published ranges of the edge
 * networks the trusted-proxy presets trust (shieldon.trusted_proxies.preset),
 * as every server reads them (EdgeRangesStore: the copy in the database,
 * or the ranges Shieldon ships), and the changes an administrator makes
 * to that copy (EdgeRangesEditor): ranges added or removed, a reset to
 * the shipped ranges, a refresh from the provider's list. A change
 * applies to every server without a deploy, from its next read of the
 * settings cache. Each change goes into the audit log.
 */
final readonly class EdgeRangesController
{
    public const MAX_PER_PAGE = 200;

    /**
     * The most ranges one change takes.
     */
    public const MAX_BATCH = 1000;

    public function __construct(
        private EdgeRangesStore $store,
        private Config $config,
        private Validation $validation,
        private ExceptionHandler $exceptions,
        private AuditTrail $audit,
    ) {}

    /**
     * GET edge/ranges: each edge network, its ranges counted.
     */
    public function index(): JsonResponse
    {
        return new JsonResponse([
            'preset' => $this->preset()?->value,
            'edges' => array_map(fn (TrustedEdge $edge): array => $this->summary($this->store->ranges($edge)), TrustedEdge::cases()),
        ]);
    }

    /**
     * GET edge/ranges/{edge}?search=&page=&per_page=
     */
    public function show(Request $request, string $edge): JsonResponse
    {
        $input = $this->validation->make($request->query(), [
            'search' => ['nullable', 'string', 'max:64'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ])->validate();

        $ranges = $this->store->ranges(TrustedEdge::from($edge));
        $search = strtolower(trim((string) ($input['search'] ?? '')));
        $page = (int) ($input['page'] ?? 1);
        $perPage = (int) ($input['per_page'] ?? 100);
        $matching = $search === '' ? $ranges->ranges : array_values(array_filter($ranges->ranges, static fn (string $range): bool => str_contains($range, $search)));

        return new JsonResponse([
            'data' => array_slice($matching, ($page - 1) * $perPage, $perPage),
            'meta' => [...Json::paging(count($matching), $page, $perPage), 'edge' => $this->summary($ranges)],
        ]);
    }

    /**
     * GET edge/ranges/{edge}/check?ip=: whether an address is inside the
     * edge's ranges, and the range that holds it.
     */
    public function check(Request $request, string $edge): JsonResponse
    {
        $input = $this->validation->make($request->query(), ['ip' => ['required', 'string', 'max:64']])->validate();
        $ip = IpAddress::canonical((string) $input['ip'])
            ?? throw ValidationException::withMessages(['ip' => sprintf('"%s" is not a valid IP address.', $input['ip'])]);

        $holder = null;

        foreach ($this->store->ranges(TrustedEdge::from($edge))->ranges as $range) {
            if (IpRange::parse($range)->contains($ip)) {
                $holder = $range;

                break;
            }
        }

        return new JsonResponse(['ip' => $ip, 'inside' => $holder !== null, 'range' => $holder]);
    }

    /**
     * POST edge/ranges/{edge} {ranges: [...]}: add ranges by hand.
     */
    public function store(Request $request, string $edge, EdgeRangesEditor $editor): JsonResponse
    {
        $ranges = $this->ranges($request);

        return $this->change(function () use ($request, $editor, $edge, $ranges): JsonResponse {
            [$now, $added] = $editor->add(TrustedEdge::from($edge), $ranges);
            $this->audit->record($request, AuditEvent::RangesAdded, $edge, after: ['ranges' => $ranges, 'added' => $added]);

            return new JsonResponse(['added' => $added, 'edge' => $this->summary($now)]);
        });
    }

    /**
     * DELETE edge/ranges/{edge} {ranges: [...]}: remove ranges; at least
     * one must stay.
     */
    public function destroy(Request $request, string $edge, EdgeRangesEditor $editor): JsonResponse
    {
        $ranges = $this->ranges($request);

        return $this->change(function () use ($request, $editor, $edge, $ranges): JsonResponse {
            [$now, $removed] = $editor->remove(TrustedEdge::from($edge), $ranges);
            $this->audit->record($request, AuditEvent::RangesRemoved, $edge, after: ['ranges' => $ranges, 'removed' => $removed]);

            return new JsonResponse(['removed' => $removed, 'edge' => $this->summary($now)]);
        });
    }

    /**
     * POST edge/ranges/{edge}/reset: back to the ranges Shieldon ships.
     */
    public function reset(Request $request, string $edge, EdgeRangesEditor $editor): JsonResponse
    {
        return $this->change(fn (): JsonResponse => $this->replaced($request, AuditEvent::RangesReset, TrustedEdge::from($edge), $editor->reset(...)));
    }

    /**
     * POST edge/ranges/{edge}/refresh: the provider's published list in
     * place of the copy, edits included (Cloudflare and AWS; Azure's file
     * moves every week and Google publishes none: 422).
     */
    public function refresh(Request $request, string $edge, EdgeRangesEditor $editor): JsonResponse
    {
        return $this->change(fn (): JsonResponse => $this->replaced($request, AuditEvent::RangesRefreshed, TrustedEdge::from($edge), $editor->refresh(...)));
    }

    /**
     * Replaces the edge's ranges as a whole, and records how many there
     * were before and after.
     *
     * @param  callable(TrustedEdge): ProxyRanges  $replace
     */
    private function replaced(Request $request, AuditEvent $event, TrustedEdge $edge, callable $replace): JsonResponse
    {
        $before = $this->store->ranges($edge);
        $after = $replace($edge);
        $this->audit->record($request, $event, $edge->value, self::counts($before), self::counts($after));

        return new JsonResponse(['edge' => $this->summary($after)]);
    }

    /**
     * @return array{source: string, ranges: int}
     */
    private static function counts(ProxyRanges $ranges): array
    {
        return ['source' => $ranges->source, 'ranges' => count($ranges->ranges)];
    }

    /**
     * Runs a change: a range refused answers 422 under "ranges"; a store,
     * a cache or a provider that fails answers 502 with its message, and
     * is reported.
     *
     * @param  callable(): JsonResponse  $change
     */
    private function change(callable $change): JsonResponse
    {
        try {
            return $change();
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['ranges' => $e->getMessage()]);
        } catch (Throwable $e) {
            $this->exceptions->report($e);

            return new JsonResponse(['message' => $e->getMessage()], 502);
        }
    }

    /**
     * @return list<string>
     */
    private function ranges(Request $request): array
    {
        $input = $this->validation->make($request->all(), [
            'ranges' => ['required', 'array', 'min:1', 'max:'.self::MAX_BATCH],
            'ranges.*' => ['required', 'string', 'max:64'],
        ])->validate();

        return array_values(array_map('strval', $input['ranges']));
    }

    private function preset(): ?TrustedEdge
    {
        $preset = $this->config->get('shieldon.trusted_proxies.preset');

        try {
            return is_string($preset) && trim($preset) !== '' ? TrustedEdge::fromName($preset) : null;
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(ProxyRanges $ranges): array
    {
        $ipv4 = count(array_filter($ranges->ranges, static fn (string $range): bool => ! str_contains($range, ':')));

        return [
            'edge' => $ranges->edge->value,
            'label' => $ranges->edge->label(),
            'active' => $this->preset() === $ranges->edge,
            'refreshed' => $ranges->refreshed,
            'edited' => $ranges->edited,
            'updated' => $ranges->updated,
            'source' => $ranges->source,
            'problem' => $ranges->problem,
            'ipv4' => $ipv4,
            'ipv6' => count($ranges->ranges) - $ipv4,
            'refreshable' => EdgeRangesEditor::refreshable($ranges->edge),
            'published' => EdgeRanges::SOURCES[$ranges->edge->value] ?? ($ranges->edge === TrustedEdge::Azure ? EdgeRanges::AZURE_DOWNLOAD : null),
        ];
    }
}
