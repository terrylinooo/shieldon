<?php

declare(strict_types=1);

namespace Shieldon\Laravel\System;

use Shieldon\Laravel\Enums\HealthStatus;

/**
 * One line of the doctor's report: what was checked, how it went and a
 * short detail. An empty label continues the line before it. No detail
 * ever holds a credential.
 */
final readonly class HealthCheck
{
    public function __construct(
        public string $label,
        public HealthStatus $status,
        public string $detail,
    ) {}

    /**
     * @return array{label: string, status: string, detail: string}
     */
    public function toArray(): array
    {
        return ['label' => $this->label, 'status' => $this->status->value, 'detail' => $this->detail];
    }
}
