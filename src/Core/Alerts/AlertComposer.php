<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

/**
 * Writes the alerts about the firewall's bans, in English.
 *
 * The Laravel layer words its notifications through Laravel's translator
 * instead; this is for plain PHP and WordPress setups.
 */
final readonly class AlertComposer
{
    private DateTimeZone $timezone;

    /**
     * @param  string  $site  Your site's name or URL, to tell sites apart in a shared channel.
     * @param  DateTimeZone|string  $timezone  The zone the times are written in.
     *
     * @throws Exception when $timezone is not a known time zone.
     */
    public function __construct(
        private string $site = '',
        DateTimeZone|string $timezone = 'UTC',
    ) {
        $this->timezone = is_string($timezone) ? new DateTimeZone($timezone) : $timezone;
    }

    public static function kindOf(IpBanned|BanEscalated $event): AlertKind
    {
        return match (true) {
            $event instanceof BanEscalated => AlertKind::BanEscalated,
            $event->manual => AlertKind::ManualBan,
            default => AlertKind::TemporaryBan,
        };
    }

    public function forEvent(IpBanned|BanEscalated $event): Alert
    {
        if ($event instanceof BanEscalated) {
            $ip = $event->visitor->ip;

            return $this->alert(AlertKind::BanEscalated, sprintf('%s is now banned for good', $ip), 'A temporarily banned visitor kept sending requests in quick succession, so the ban became permanent. It stays until you lift it.', [
                'IP address' => $ip,
                'Reason' => $event->reason->value,
                'Requests in a row' => (string) $event->attempts,
                'Expires' => 'Never',
                'Time' => $this->time($event->occurredAt),
            ], $ip);
        }

        $rule = $event->rule;
        $details = [
            'IP address' => $rule->ip,
            'Reason' => $rule->reason->value,
            'Expires' => $rule->expiresAt === null ? 'Never' : $this->time($rule->expiresAt),
            'Time' => $this->time($rule->createdAt),
        ];

        return $event->manual
            ? $this->alert(AlertKind::ManualBan, sprintf('%s was banned by an administrator', $rule->ip), 'An administrator banned this address.', $details, $rule->ip)
            : $this->alert(AlertKind::TemporaryBan, sprintf('%s is banned for a while', $rule->ip), 'A visitor tripped a filter. They are challenged until the ban expires or they solve the CAPTCHA.', $details, $rule->ip);
    }

    /**
     * The summary of the alerts AlertThrottle held back in one window.
     */
    public function summary(Suppressed $suppressed): Alert
    {
        $noun = match ($suppressed->kind) {
            AlertKind::BanEscalated => ['ban made permanent', 'bans made permanent'],
            AlertKind::TemporaryBan => ['temporary ban', 'temporary bans'],
            AlertKind::ManualBan => ['manual ban', 'manual bans'],
            AlertKind::Test => ['test alert', 'test alerts'],
        };

        return $this->alert(
            $suppressed->kind,
            sprintf('%d more %s during this period', $suppressed->count, $noun[$suppressed->count === 1 ? 0 : 1]),
            'Only the first alert of a kind in each period is sent, so a flood of bans does not flood this channel. These were held back; the firewall logs list every one.',
            ['From' => $this->time($suppressed->from), 'Until' => $this->time($suppressed->until)],
        );
    }

    /**
     * A message to check that a channel works.
     */
    public function test(DateTimeImmutable $now): Alert
    {
        return $this->alert(AlertKind::Test, 'test alert', 'Shieldon alerts reach this channel. Nothing was banned.', ['Time' => $this->time($now)]);
    }

    /**
     * @param  array<string, string>  $details
     */
    private function alert(AlertKind $kind, string $subject, string $intro, array $details, ?string $ip = null): Alert
    {
        if ($this->site !== '') {
            $details['Site'] = $this->site;
        }

        return new Alert($kind, sprintf('%s: %s', $this->site !== '' ? $this->site : 'Shieldon', $subject), $intro, $details, $ip);
    }

    private function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone($this->timezone)->format('Y-m-d H:i:s T');
    }
}
