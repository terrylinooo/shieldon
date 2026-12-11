<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use LogicException;
use Shieldon\Core\Contracts\AlertWriter;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;

/**
 * Writes the alerts about the firewall's bans: in English, or in the
 * messages you give it.
 *
 * The keys follow the Laravel layer's translation file
 * (resources/lang/en/notifications.php): "subject.ban_escalated",
 * "intro.manual_ban", "reason" and so on, with ":app" for the site's name
 * and ":ip" for the address. The summaries add "summary.<kind>" (for the
 * three ban kinds) with ":count", written "one|many" when the plural
 * differs, and
 * "summary_intro"; the test message adds "test.subject" and "test.intro".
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

    /** @var array<string, string> */
    private array $messages;

    /**
     * @param  string  $site  Your site's name or URL, to tell sites apart in a shared channel.
     * @param  DateTimeZone|string  $timezone  The zone the times are written in.
     * @param  array<string, string>  $messages  Messages to use instead of the English ones, by key (see above); missing keys stay English.
     *
     * @throws Exception when $timezone is not a known time zone.
     */
    public function __construct(
        private string $site = '',
        DateTimeZone|string $timezone = 'UTC',
        array $messages = [],
    ) {
        $this->timezone = is_string($timezone) ? new DateTimeZone($timezone) : $timezone;
        $this->messages = [...self::MESSAGES, ...$messages];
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

    /**
     * @throws LogicException for test alerts, which AlertThrottle never holds back.
     */
    public function summary(Suppressed $suppressed): Alert
    {
        if ($suppressed->kind === AlertKind::Test) {
            throw new LogicException('Test alerts are never held back, so they have no summary.');
        }

        $forms = explode('|', $this->messages['summary.'.$suppressed->kind->value]);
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
        return $this->write(AlertKind::Test, $this->message('test.subject'), $this->message('test.intro'), ['time' => $this->time($now)]);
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
    private function write(AlertKind $kind, string $subject, string $intro, array $details, ?string $ip = null): Alert
    {
        if ($this->site !== '') {
            $details['site'] = $this->site;
        }

        $labelled = [];

        foreach ($details as $key => $value) {
            $labelled[$this->message($key)] = $value;
        }

        return new Alert($kind, $subject, $intro, $labelled, $ip);
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function message(string $key, array $replace = []): string
    {
        return $this->replace($this->messages[$key], $replace);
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
