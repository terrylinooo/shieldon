<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Http\JsonResponse;
use Shieldon\Laravel\System\SystemReport;

/**
 * shieldon.panel.api.system and shieldon.api.v1.system: how this install
 * is set up and whether it is healthy (system:view), read only and with
 * every secret only "set" or "not set" (SystemReport).
 *
 * The doctor's checks run without network calls on every load; the
 * panel's "Run network checks" (system/network-checks, which needs
 * edge:test too and is throttled) also asks each edge firewall for its
 * list, as shieldon:doctor --edge does.
 */
final readonly class SystemController
{
    public function __construct(private SystemReport $report) {}

    public function show(): JsonResponse
    {
        return new JsonResponse($this->report->toArray());
    }

    public function network(): JsonResponse
    {
        return new JsonResponse($this->report->toArray(network: true));
    }
}
