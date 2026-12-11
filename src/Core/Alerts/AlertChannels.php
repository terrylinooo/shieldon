<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Shieldon\Core\Contracts\AlertSender;
use Throwable;

/**
 * The channels an alert goes to, by name. A channel that fails does not
 * keep the alert from the others.
 */
final readonly class AlertChannels
{
    /**
     * @param  array<string, AlertSender>  $senders  Keyed by a name of your choice, such as "slack".
     */
    public function __construct(private array $senders) {}

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->senders);
    }

    /**
     * Send $alert through every channel and say how each went: null when
     * it was delivered, otherwise what was thrown (AlertFailed for the
     * built-in senders).
     *
     * @return array<string, Throwable|null>
     */
    public function send(Alert $alert): array
    {
        $results = [];

        foreach ($this->senders as $name => $sender) {
            try {
                $sender->send($alert);
                $results[$name] = null;
            } catch (Throwable $e) {
                $results[$name] = $e;
            }
        }

        return $results;
    }
}
