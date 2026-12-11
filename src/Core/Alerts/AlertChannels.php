<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Closure;
use Shieldon\Core\Contracts\AlertSender;
use Throwable;

/**
 * The channels an alert goes to, by name. A channel that fails does not
 * keep the alert from the others.
 *
 * Names that start with "@" are reserved: SendBanAlerts reports its own
 * failures as "@throttle" and "@writer".
 */
final readonly class AlertChannels
{
    /**
     * @param  array<string, AlertSender>  $senders  Keyed by a name of your choice, such as "slack".
     */
    public function __construct(private array $senders) {}

    /**
     * The channels whose senders could be built, leaving out the others.
     *
     * The senders' constructors refuse a malformed URL, token or chat id.
     * Built here, such a setting costs its own channel, not the request:
     * what was thrown goes to $report with the channel's name, or to PHP's
     * error log without it, and the other channels are kept.
     *
     * @param  array<string, Closure(): AlertSender>  $factories  Keyed by the channel's name.
     * @param  (Closure(Throwable, string): void)|null  $report
     */
    public static function build(array $factories, ?Closure $report = null): self
    {
        $senders = [];

        foreach ($factories as $name => $factory) {
            try {
                $senders[$name] = $factory();
            } catch (Throwable $e) {
                AlertLog::report($report, $e, $name, sprintf('set up the alert channel %s', $name));
            }
        }

        return new self($senders);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->senders);
    }

    public function isEmpty(): bool
    {
        return $this->senders === [];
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
