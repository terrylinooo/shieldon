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
 * the rest are summed up once the window is over (see AlertThrottle). A
 * ban then sends at most two messages per channel, the summary of earlier
 * windows and its own alert, so the request waits at worst about
 * 2 x channels x the HTTP client's timeout. When the throttle's store
 * fails, nothing is sent (the failure is reported): without the count, a
 * flood of bans would flood the channels. Call flush() from a scheduled
 * job, at least once per window, so the summary of a window also goes out
 * when no ban follows it.
 *
 * Nothing is retried. The throttle counts an alert before it is sent, so
 * when the first alert of a window fails, the window's summary still says
 * "N more", and a summary that fails is not sent again; the failure is
 * reported, and the firewall's logs list every ban.
 *
 * With no channels, it does nothing, and touches no store.
 */
final readonly class SendBanAlerts
{
    /** @var list<AlertKind> */
    private array $kinds;

    /**
     * Built through throttled() or unthrottled(), which say whether a
     * flood of bans is held back.
     *
     * @param  array<array-key, mixed>  $kinds
     * @param  (Closure(Throwable, string): void)|null  $report
     *
     * @throws InvalidAlertSetting when a kind is neither an AlertKind nor one's value.
     */
    private function __construct(
        private AlertChannels $channels,
        private ?AlertThrottle $throttle,
        private AlertWriter $writer,
        array $kinds,
        private ?Closure $report,
    ) {
        $known = [];

        foreach ($kinds as $kind) {
            $kind = is_string($kind) ? AlertKind::tryFrom($kind) ?? $kind : $kind;

            if (! $kind instanceof AlertKind) {
                $values = implode(', ', array_map(fn (AlertKind $case): string => $case->value, AlertKind::cases()));

                throw new InvalidAlertSetting(sprintf('Unknown alert kind %s; use an AlertKind or one of %s.', is_string($kind) ? '"'.$kind.'"' : get_debug_type($kind), $values), 'kinds');
            }

            $known[$kind->value] = $kind;
        }

        $this->kinds = array_values($known);
    }

    /**
     * Alerts held back by $throttle: one per kind and window, then a summary.
     *
     * @param  list<AlertKind|string>  $kinds  The kinds to alert about, as AlertKind cases or their values ("ban_escalated", "temporary_ban", "manual_ban", "honeypot_ban", "probe_ban", "stage_ban"); permanent bans only by default, as in 2.x.
     * @param  (Closure(Throwable, string): void)|null  $report  Receives each failure and the name of the channel, or "@throttle" or "@writer".
     *
     * @throws InvalidAlertSetting when a kind is unknown, so a typo never silences the alerts.
     */
    public static function throttled(
        AlertChannels $channels,
        AlertThrottle $throttle,
        AlertWriter $writer = new AlertComposer,
        array $kinds = [AlertKind::BanEscalated],
        ?Closure $report = null,
    ): self {
        return new self($channels, $throttle, $writer, $kinds, $report);
    }

    /**
     * An alert for every ban, for kinds a flood cannot cause, such as
     * AlertKind::ManualBan alone: without a throttle, every ban sends its
     * alert while the request waits.
     *
     * @param  list<AlertKind|string>  $kinds  The kinds to alert about, as AlertKind cases or their values ("ban_escalated", "temporary_ban", "manual_ban", "honeypot_ban", "probe_ban", "stage_ban"); permanent bans only by default, as in 2.x.
     * @param  (Closure(Throwable, string): void)|null  $report  Receives each failure and the name of the channel, or "@throttle" or "@writer".
     *
     * @throws InvalidAlertSetting when a kind is unknown, so a typo never silences the alerts.
     */
    public static function unthrottled(
        AlertChannels $channels,
        AlertWriter $writer = new AlertComposer,
        array $kinds = [AlertKind::BanEscalated],
        ?Closure $report = null,
    ): self {
        return new self($channels, null, $writer, $kinds, $report);
    }

    public function __invoke(object $event): void
    {
        if ($this->channels->isEmpty() || (! $event instanceof IpBanned && ! $event instanceof BanEscalated)) {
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
            $this->report($e, '@throttle');

            return;
        }

        if ($decision->summary !== null) {
            $summary = $decision->summary;
            $this->deliver(fn (): Alert => $this->writer->summary($summary));
        }

        if ($decision->send) {
            $this->deliver(fn (): Alert => $this->writer->forBan($event));
        }
    }

    /**
     * Send the summaries of past windows that are still due, one per kind.
     *
     * Call it from a scheduled job built like the requests' listener: the
     * same CounterStore, and an AlertThrottle with the same window and
     * scope, with the same kinds (share one bootstrap file). The counts are
     * keyed by scope and window, so a job built otherwise finds nothing,
     * and the summaries are dropped unreported once their lookback is over.
     */
    public function flush(): void
    {
        if ($this->channels->isEmpty()) {
            return;
        }

        try {
            $due = $this->throttle?->due($this->kinds) ?? [];
        } catch (Throwable $e) {
            $this->report($e, '@throttle');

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
            $this->report($e, '@writer');

            return;
        }

        foreach ($this->channels->send($alert) as $channel => $failure) {
            if ($failure !== null) {
                $this->report($failure, $channel);
            }
        }
    }

    private function report(Throwable $e, string $source): void
    {
        AlertLog::report($this->report, $e, $source, sprintf('send an alert through %s', $source));
    }
}
