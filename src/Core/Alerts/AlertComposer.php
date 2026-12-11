<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Exception;
use Shieldon\Core\Contracts\AlertWriter;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

/**
 * Writes the alerts about the firewall's bans: in English, or in the
 * messages you give it.
 *
 * MESSAGES lists every key: "subject.ban_escalated", "intro.manual_ban",
 * "reason" and so on, with ":app" for the site's name and ":ip" for the
 * address. "summary.<kind>" (for the three ban kinds) has ":count", written
 * "one|many" when the plural differs. The labels of the details ("ip",
 * "reason", "time", "from", "site"...) should differ from one another; when
 * two come out the same, the second has its English label added in
 * brackets, so no line is lost.
 */
final readonly class AlertComposer implements AlertWriter
{
    /**
     * The English messages.
     */
    public const MESSAGES = [
        'subject.ban_escalated' => ':app: :ip is now banned for good',
        'subject.temporary_ban' => ':app: :ip is banned for a while',
        'subject.manual_ban' => ':app: :ip was banned by an administrator',
        'intro.ban_escalated' => 'A temporarily banned visitor kept sending requests in quick succession, so the ban became permanent. It stays until you lift it.',
        'intro.temporary_ban' => 'A visitor tripped a filter. They are challenged until the ban expires or they solve the CAPTCHA.',
        'intro.manual_ban' => 'An administrator banned this address.',
        'summary.ban_escalated' => ':app: :count more ban made permanent during this period|:app: :count more bans made permanent during this period',
        'summary.temporary_ban' => ':app: :count more temporary ban during this period|:app: :count more temporary bans during this period',
        'summary.manual_ban' => ':app: :count more manual ban during this period|:app: :count more manual bans during this period',
        'summary_intro' => 'Only the first alert of a kind in each period is sent, so a flood of bans does not flood this channel. These were held back; the firewall logs list every one.',
        'test.subject' => ':app: test alert',
        'test.intro' => 'Shieldon alerts reach this channel. Nothing was banned.',
        'ip' => 'IP address',
        'reason' => 'Reason',
        'attempts' => 'Requests in a row',
        'expires' => 'Expires',
        'never' => 'Never',
        'time' => 'Time',
        'from' => 'From',
        'until' => 'Until',
        'site' => 'Site',
    ];

    private DateTimeZone $timezone;

    /**
     * @param  string  $site  Your site's name or URL, to tell sites apart in a shared channel.
     * @param  DateTimeZone|string  $timezone  The zone the times are written in.
     * @param  array<string, string>|(Closure(): array<string, string>)  $messages  Messages to use instead of the English ones, by key (see above); missing keys stay English. A closure is called each time a message is needed, not before, for translations that are not loaded yet when the composer is built.
     *
     * @throws InvalidAlertSetting when $timezone is not a known time zone. Strict on purpose: pass a constant, or validate a zone that comes from a user's settings first.
     */
    public function __construct(
        private string $site = '',
        DateTimeZone|string $timezone = 'UTC',
        private array|Closure $messages = [],
    ) {
        if ($timezone instanceof DateTimeZone) {
            $this->timezone = $timezone;

            return;
        }

        try {
            $this->timezone = new DateTimeZone($timezone);
        } catch (Exception) {
            throw new InvalidAlertSetting(sprintf('The alert time zone "%s" is not a known time zone.', $timezone));
        }
    }

    public function forEvent(IpBanned|BanEscalated $event): Alert
    {
        $kind = AlertKind::fromEvent($event);

        if ($event instanceof BanEscalated) {
            $ip = $event->visitor->ip;

            return $this->alert($kind, $ip, [
                'ip' => $ip,
                'reason' => $event->reason->value,
                'attempts' => (string) $event->attempts,
                'expires' => $this->message('never'),
                'time' => $this->time($event->occurredAt),
            ]);
        }

        $rule = $event->rule;

        return $this->alert($kind, $rule->ip, [
            'ip' => $rule->ip,
            'reason' => $rule->reason->value,
            'expires' => $rule->expiresAt === null ? $this->message('never') : $this->time($rule->expiresAt),
            'time' => $this->time($rule->createdAt),
        ]);
    }

    public function summary(Suppressed $suppressed): Alert
    {
        $forms = explode('|', $this->raw('summary.'.$suppressed->kind->value));
        $subject = $suppressed->count === 1 || count($forms) === 1 ? $forms[0] : $forms[1];

        return $this->write(
            $suppressed->kind,
            $this->replace($subject, ['count' => (string) $suppressed->count]),
            $this->message('summary_intro'),
            ['from' => $this->time($suppressed->from), 'until' => $this->time($suppressed->until)],
        );
    }

    public function test(DateTimeImmutable $now): Alert
    {
        return $this->write(null, $this->message('test.subject'), $this->message('test.intro'), ['time' => $this->time($now)]);
    }

    /**
     * @param  array<string, string>  $details  Values by message key.
     */
    private function alert(AlertKind $kind, string $ip, array $details): Alert
    {
        return $this->write(
            $kind,
            $this->message('subject.'.$kind->value, ['ip' => $ip]),
            $this->message('intro.'.$kind->value, ['ip' => $ip]),
            $details,
            $ip,
        );
    }

    /**
     * @param  array<string, string>  $details  Values by message key.
     */
    private function write(?AlertKind $kind, string $subject, string $intro, array $details, ?string $ip = null): Alert
    {
        if ($this->site !== '') {
            $details['site'] = $this->site;
        }

        $labelled = [];

        foreach ($details as $key => $value) {
            $label = $this->message($key);

            if (array_key_exists($label, $labelled)) {
                $label .= ' ('.self::MESSAGES[$key].')';
            }

            $labelled[$label] = $value;
        }

        return new Alert($kind, $subject, $intro, $labelled, $ip);
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function message(string $key, array $replace = []): string
    {
        return $this->replace($this->raw($key), $replace);
    }

    /**
     * The message $key, before its placeholders are replaced.
     */
    private function raw(string $key): string
    {
        $messages = $this->messages instanceof Closure ? ($this->messages)() : $this->messages;

        return $messages[$key] ?? self::MESSAGES[$key];
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function replace(string $text, array $replace): string
    {
        $pairs = [':app' => $this->site !== '' ? $this->site : 'Shieldon'];

        foreach ($replace as $name => $value) {
            $pairs[':'.$name] = $value;
        }

        return strtr($text, $pairs);
    }

    private function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone($this->timezone)->format('Y-m-d H:i:s T');
    }
}
