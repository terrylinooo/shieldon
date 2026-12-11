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
 * A name may be any string but an empty one or one that starts with "@":
 * SendBanAlerts reports its own failures as "@throttle" and "@writer", so
 * a channel must never be mistaken for them. Integer keys (a list, or a
 * numeric name such as "123", which PHP keys by the integer) are names
 * too, as strings.
 */
final readonly class AlertChannels
{
    /** @var array<array-key, AlertSender> */
    private array $senders;

    /**
     * @param  array<array-key, AlertSender>  $senders  Keyed by a name of your choice, such as "slack".
     *
     * @throws InvalidAlertSetting when a name is empty or starts with "@".
     */
    public function __construct(array $senders)
    {
        foreach (array_keys($senders) as $name) {
            self::assertName((string) $name);
        }

        $this->senders = $senders;
    }

    /**
     * The channels whose senders could be built, leaving out the others.
     *
     * The senders' constructors refuse a malformed URL, token or chat id.
     * Built here, such a setting, or a reserved name, costs its own
     * channel, not the request: what was thrown goes to $report with the
     * channel's name, or to PHP's error log without it, and the other
     * channels are kept.
     *
     * @param  array<array-key, Closure(): AlertSender>  $factories  Keyed by the channel's name.
     * @param  (Closure(Throwable, string): void)|null  $report
     */
    public static function build(array $factories, ?Closure $report = null): self
    {
        $senders = [];

        foreach ($factories as $key => $factory) {
            $name = (string) $key;

            try {
                self::assertName($name);
                $senders[$key] = $factory();
            } catch (Throwable $e) {
                AlertLog::report($report, $e, $name, sprintf('set up the alert channel "%s"', $name));
            }
        }

        return new self($senders);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_map(strval(...), array_keys($this->senders));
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
     * @return array<array-key, Throwable|null> Keyed by the channel's name; cast the key to a string, since PHP keys a numeric name by the integer.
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

    /**
     * @throws InvalidAlertSetting when $name is empty or reserved.
     */
    private static function assertName(string $name): void
    {
        if ($name === '' || str_starts_with($name, '@')) {
            throw new InvalidAlertSetting('An alert channel\'s name must not be empty or start with "@", which SendBanAlerts keeps for its own reports.');
        }
    }
}
