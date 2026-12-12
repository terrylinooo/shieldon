<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Closure;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Routing\UrlGenerator;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Shieldon\Core\Alerts\Alert;
use Shieldon\Laravel\Enums\AgentWrite;

/**
 * Writes the alert that an API key's write waits for a person's approval,
 * as Core's AlertComposer writes a ban's: subject, intro and details in
 * the package's translations (shieldon::notifications.approval.*), with
 * English behind a locale that has none. AlertNotifier::approval() sends it.
 *
 * The agent's note is its own words, from a party the approval exists not
 * to trust, so it comes last, on one line, after the link to the Approvals
 * page: it cannot pose as a field of the alert.
 */
final readonly class ApprovalAlert
{
    public function __construct(
        private Config $config,
        private Translator $translator,
        private UrlGenerator $urls,
    ) {}

    /**
     * The alert about $approval, in $locale (null for the app's current one).
     */
    public function compose(Approval $approval, ?string $locale = null): Alert
    {
        $line = fn (string $key, array $replace = [], ?int $count = null): string => $this->line($key, $replace, $locale, $count);
        $ip = isset($approval->arguments['ip']) && is_string($approval->arguments['ip']) ? $approval->arguments['ip'] : null;
        $replace = ['app' => $this->stringConfig('app.name', 'Laravel'), 'ip' => $ip ?? '', 'key' => $approval->keyName];

        $details = [$line('approval.key') => $approval->keyName];

        if ($ip !== null) {
            $details[$line('ip')] = $ip;
        }

        if ($approval->write === AgentWrite::BanIp) {
            $seconds = $approval->arguments['seconds'] ?? null;
            $details[$line('approval.duration')] = is_int($seconds) ? $this->duration($seconds, $line) : $line('approval.permanent');
        }

        $details[$line('expires')] = (new DateTimeImmutable('@'.$approval->expiresAt))
            ->setTimezone(new DateTimeZone($this->stringConfig('app.timezone', 'UTC')))
            ->format('Y-m-d H:i:s (\U\T\CP)');
        $details[$line('approval.decide')] = $this->panelUrl('approvals');

        if ($approval->note !== null) {
            $note = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', $approval->note));

            if ($note !== '') {
                $details[$line('approval.note')] = $note;
            }
        }

        return new Alert(null, $line('approval.subject.'.$approval->write->value, $replace), $line('approval.intro', $replace), $details, $ip);
    }

    /**
     * The package's translation of shieldon::notifications.$key in
     * $locale, or in English when neither it nor the app's fallback
     * locale has one; with $count, the plural form for it.
     *
     * @param  array<string, string>  $replace
     */
    private function line(string $key, array $replace, ?string $locale, ?int $count = null): string
    {
        $name = 'shieldon::notifications.'.$key;
        $get = fn (?string $in): mixed => $count === null
            ? $this->translator->get($name, $replace, $in)
            : $this->translator->choice($name, $count, $replace, $in);
        $line = $get($locale);

        if (! is_string($line) || $line === $name) {
            $line = $get('en');
        }

        return is_string($line) ? $line : $name;
    }

    /**
     * $seconds in the largest unit that holds it whole: "2 days", "90 minutes".
     *
     * @param  Closure(string, array<string, string>, int): string  $line
     */
    private function duration(int $seconds, Closure $line): string
    {
        foreach (['days' => 86400, 'hours' => 3600, 'minutes' => 60] as $unit => $size) {
            if ($seconds % $size === 0) {
                return $line('approval.'.$unit, ['count' => (string) intdiv($seconds, $size)], intdiv($seconds, $size));
            }
        }

        return $line('approval.seconds', ['count' => (string) $seconds], $seconds);
    }

    /**
     * The absolute URL of the panel's $page, for a person reading the
     * alert elsewhere: the route's own URL when the panel has a domain
     * (with URL::defaults() for one with parameters), otherwise the path
     * under app.url (which must include any subdirectory the app is served
     * from), never the host of the request that caused the alert: an agent
     * may call the app at an address only it can reach. When the route
     * cannot be built (a domain parameter with no default), the panel path
     * under app.url, or under the request's root without one.
     */
    private function panelUrl(string $page): string
    {
        $base = rtrim($this->stringConfig('app.url', ''), '/');

        try {
            if ($this->stringConfig('shieldon.panel.domain', '') !== '' || $base === '') {
                return $this->urls->route('shieldon.panel.shell', ['page' => $page]);
            }

            return $base.$this->urls->route('shieldon.panel.shell', ['page' => $page], false);
        } catch (UrlGenerationException) {
            $path = implode('/', array_filter([trim($this->stringConfig('shieldon.panel.path', 'shieldon'), '/'), $page], static fn (string $part): bool => $part !== ''));

            // Without app.url, the request's own root: still a link to open.
            return $base === '' ? $this->urls->to($path) : $base.'/'.$path;
        }
    }

    private function stringConfig(string $key, string $default): string
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
