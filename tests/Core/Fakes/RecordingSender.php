<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Contracts\AlertSender;
use Throwable;

/**
 * Keeps every alert, or throws what it is given.
 */
final class RecordingSender implements AlertSender
{
    /** @var list<Alert> */
    public array $alerts = [];

    public function __construct(private ?Throwable $failure = null) {}

    public function send(Alert $alert): void
    {
        if ($this->failure !== null) {
            throw $this->failure;
        }

        $this->alerts[] = $alert;
    }

    /**
     * @return list<string>
     */
    public function subjects(): array
    {
        return array_map(static fn (Alert $alert): string => $alert->subject, $this->alerts);
    }
}
