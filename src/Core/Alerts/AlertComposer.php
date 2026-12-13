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
 * address. "summary.<kind>" (for each ban kind) has ":count", written
 * "one|many" when the plural differs; for a language with other plural
 * forms (Russian has three, Arabic six), pass $plural, which picks the
 * form for the count. The labels of the details ("ip",
 * "reason", "time", "from", "site"...) should differ from one another; when
 * two come out the same, the second has its English label added in
 * brackets (and its key, if that is taken too), so no line is lost.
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
        'subject.honeypot_ban' => ':app: :ip requested a decoy URL and is banned',
        'subject.probe_ban' => ':app: :ip kept probing for paths scanners try and is banned',
        'subject.stage_ban' => ':app: :ip is banned by an inspection stage',
        'intro.ban_escalated' => 'A temporarily banned visitor kept sending requests in quick succession, so the ban became permanent. It stays until you lift it.',
        'intro.temporary_ban' => 'A visitor tripped a filter. They are challenged until the ban expires or they solve the CAPTCHA.',
        'intro.manual_ban' => 'An administrator banned this address.',
        'intro.honeypot_ban' => 'A client requested one of the decoy URLs hidden in your scripts, which no person follows, so it was banned. The firewall log shows which one.',
        'intro.probe_ban' => 'A client kept requesting paths vulnerability scanners try (such as /.env or /wp-login.php) that no route of your app answers, so it was banned. The firewall log shows which paths.',
        'intro.stage_ban' => 'A stage of the inspection pipeline denied this address and asked for a ban. The firewall log shows the stage\'s reason.',
        'summary.ban_escalated' => ':app: :count more ban made permanent during this period|:app: :count more bans made permanent during this period',
        'summary.temporary_ban' => ':app: :count more temporary ban during this period|:app: :count more temporary bans during this period',
        'summary.manual_ban' => ':app: :count more manual ban during this period|:app: :count more manual bans during this period',
        'summary.honeypot_ban' => ':app: :count more decoy URL ban during this period|:app: :count more decoy URL bans during this period',
        'summary.probe_ban' => ':app: :count more scanner probe ban during this period|:app: :count more scanner probe bans during this period',
        'summary.stage_ban' => ':app: :count more stage ban during this period|:app: :count more stage bans during this period',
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
     * @param  array<string, string>|(Closure(): array<string, string>)  $messages  Messages to use instead of the English ones, by key (see above); missing keys stay English. A closure is called once per alert, when it is written, not before, for translations that are not loaded yet when the composer is built.
     * @param  string  $url  Your site's address, shown after its name in the "site" detail ("Shop (https://shop.example)") but not in the subject, so sites with the same name can be told apart.
     * @param  (Closure(string, int, string): string)|null  $plural  Picks the form of a "summary.<kind>" message for the count, given the message with its forms ("one|many"), the count and the message's key; null takes the first form for 1 and the second for any other count, as English does.
     *
     * @throws InvalidAlertSetting when $timezone is not a known time zone. Strict on purpose: pass a constant, or validate a zone that comes from a user's settings first.
     */
    public function __construct(
        private string $site = '',
        DateTimeZone|string $timezone = 'UTC',
        private array|Closure $messages = [],
        private string $url = '',
        private ?Closure $plural = null,
    ) {
        if ($timezone instanceof DateTimeZone) {
            $this->timezone = $timezone;

            return;
        }

        try {
            $this->timezone = new DateTimeZone($timezone);
        } catch (Exception) {
            throw new InvalidAlertSetting(sprintf('The alert time zone "%s" is not a known time zone.', $timezone), 'timezone');
        }
    }

    public function forBan(IpBanned|BanEscalated $event): Alert
    {
        $messages = $this->messages();
        $kind = AlertKind::fromEvent($event);

        if ($event instanceof BanEscalated) {
            $ip = $event->visitor->ip;

            return $this->alert($messages, $kind, $ip, [
                'ip' => $ip,
                'reason' => $event->reason->value,
                'attempts' => (string) $event->attempts,
                'expires' => $this->message($messages, 'never'),
                'time' => $this->time($event->occurredAt),
            ]);
        }

        $rule = $event->rule;

        return $this->alert($messages, $kind, $rule->ip, [
            'ip' => $rule->ip,
            'reason' => $rule->reason->value,
            'expires' => $rule->expiresAt === null ? $this->message($messages, 'never') : $this->time($rule->expiresAt),
            'time' => $this->time($rule->createdAt),
        ]);
    }

    public function summary(Suppressed $suppressed): Alert
    {
        $messages = $this->messages();
        $subject = $this->plural($messages, 'summary.'.$suppressed->kind->value, $suppressed->count);

        return $this->write(
            $messages,
            $suppressed->kind,
            $this->replace($subject, ['count' => (string) $suppressed->count]),
            $this->message($messages, 'summary_intro'),
            ['from' => $this->time($suppressed->from), 'until' => $this->time($suppressed->until)],
        );
    }

    public function test(DateTimeImmutable $now): Alert
    {
        $messages = $this->messages();

        return $this->write($messages, null, $this->message($messages, 'test.subject'), $this->message($messages, 'test.intro'), ['time' => $this->time($now)]);
    }

    /**
     * The messages for one alert: a closure is called once per alert, so
     * every part of it comes from the same answer.
     *
     * @return array<string, string>
     */
    private function messages(): array
    {
        return $this->messages instanceof Closure ? ($this->messages)() : $this->messages;
    }

    /**
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $details  Values by message key.
     */
    private function alert(array $messages, AlertKind $kind, string $ip, array $details): Alert
    {
        return $this->write(
            $messages,
            $kind,
            $this->message($messages, 'subject.'.$kind->value, ['ip' => $ip]),
            $this->message($messages, 'intro.'.$kind->value, ['ip' => $ip]),
            $details,
            $ip,
        );
    }

    /**
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $details  Values by message key.
     */
    private function write(array $messages, ?AlertKind $kind, string $subject, string $intro, array $details, ?string $ip = null): Alert
    {
        $site = match (true) {
            $this->url === '' => $this->site,
            $this->site === '' => $this->url,
            default => sprintf('%s (%s)', $this->site, $this->url),
        };

        if ($site !== '') {
            $details['site'] = $site;
        }

        $labelled = [];

        foreach ($details as $key => $value) {
            $label = $this->message($messages, $key);

            // Two labels that come out the same keep both lines: the English
            // label, then the key as often as needed, tell them apart.
            if (array_key_exists($label, $labelled)) {
                $label .= ' ('.self::MESSAGES[$key].')';
            }

            while (array_key_exists($label, $labelled)) {
                $label .= ' ('.$key.')';
            }

            $labelled[$label] = $value;
        }

        return new Alert($kind, $subject, $intro, $labelled, $ip);
    }

    /**
     * @param  array<string, string>  $messages
     * @param  array<string, string>  $replace
     */
    private function message(array $messages, string $key, array $replace = []): string
    {
        return $this->replace(self::raw($messages, $key), $replace);
    }

    /**
     * The form of the message $key for $count, before its placeholders
     * are replaced.
     *
     * @param  array<string, string>  $messages
     */
    private function plural(array $messages, string $key, int $count): string
    {
        $message = self::raw($messages, $key);

        if ($this->plural !== null) {
            return ($this->plural)($message, $count, $key);
        }

        $forms = explode('|', $message);

        return $count === 1 || count($forms) === 1 ? $forms[0] : $forms[1];
    }

    /**
     * The message $key, before its placeholders are replaced.
     *
     * @param  array<string, string>  $messages
     */
    private static function raw(array $messages, string $key): string
    {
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
