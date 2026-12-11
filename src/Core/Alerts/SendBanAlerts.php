<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Closure;
use Shieldon\Core\Contracts\AlertWriter;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Throwable;

/**
 * A PSR-14 listener that turns the firewall's bans (IpBanned and
 * BanEscalated) into alerts, for setups without Laravel.
 *
 * Register it with any PSR-14 dispatcher, or with the one in Core:
 * `new EventDispatcher($alerts->listeners())`. It runs inside the request
 * that caused the ban and never throws into it: a channel, the throttle's
 * store or the writer that fails is passed to $report, or written to PHP's
 * error log without it, and a $report that throws is logged as well.
 *
 * With an AlertThrottle, one alert of each kind is sent per window and
 * the rest are summed up once the window is over (see AlertThrottle).
 * Call flush() from a scheduled job, at least once per window, so the
 * summary of a window also goes out when no ban follows it.
 */
final readonly class SendBanAlerts
{
    /**
     * @param  AlertThrottle|null  $throttle  Required on purpose: pass null only for kinds a flood cannot cause, since without it every ban sends its alert, while the request waits.
     * @param  list<AlertKind>  $kinds  The kinds to alert about; permanent bans only by default, as in 2.x.
     * @param  (Closure(Throwable, string): void)|null  $report  Receives each failure and the name of the channel, or "throttle" or "writer".
     */
    public function __construct(
        private AlertChannels $channels,
        private ?AlertThrottle $throttle,
        private AlertWriter $writer = new AlertComposer,
        private array $kinds = [AlertKind::BanEscalated],
        private ?Closure $report = null,
    ) {}

    public function __invoke(object $event): void
    {
        if (! $event instanceof IpBanned && ! $event instanceof BanEscalated) {
            return;
        }

        $kind = AlertKind::fromEvent($event);

        if (! in_array($kind, $this->kinds, true)) {
            return;
        }

        try {
            $decision = $this->throttle?->hit($kind) ?? new ThrottleDecision(true);
        } catch (Throwable $e) {
            // Without the throttle's count, sending could flood the channels.
            $this->report($e, 'throttle');

            return;
        }

        foreach ($decision->summaries as $summary) {
            $this->deliver(fn (): Alert => $this->writer->summary($summary));
        }

        if ($decision->send) {
            $this->deliver(fn (): Alert => $this->writer->forEvent($event));
        }
    }

    /**
     * Send the summaries of past windows that are still due.
     */
    public function flush(): void
    {
        try {
            $due = $this->throttle?->due($this->kinds) ?? [];
        } catch (Throwable $e) {
            $this->report($e, 'throttle');

            return;
        }

        foreach ($due as $summary) {
            $this->deliver(fn (): Alert => $this->writer->summary($summary));
        }
    }

    /**
     * This listener for the events it handles, for EventDispatcher.
     *
     * @return array<class-string, list<callable(object): void>>
     */
    public function listeners(): array
    {
        return [IpBanned::class => [$this], BanEscalated::class => [$this]];
    }

    /**
     * @param  Closure(): Alert  $write
     */
    private function deliver(Closure $write): void
    {
        try {
            $alert = $write();
        } catch (Throwable $e) {
            $this->report($e, 'writer');

            return;
        }

        foreach ($this->channels->send($alert) as $channel => $failure) {
            if ($failure !== null) {
                $this->report($failure, $channel);
            }
        }
    }

    private function report(Throwable $e, string $channel): void
    {
        if ($this->report === null) {
            error_log(sprintf('Shieldon could not send an alert through %s: %s', $channel, $e->getMessage()));

            return;
        }

        try {
            ($this->report)($e, $channel);
        } catch (Throwable) {
            // What either exception says may be anything; the channel's name is safe.
            error_log(sprintf('Shieldon could not send an alert through %s, and the report closure failed too.', $channel));
        }
    }
}
