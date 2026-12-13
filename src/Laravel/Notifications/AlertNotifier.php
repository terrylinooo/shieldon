<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Notifications;

use Illuminate\Contracts\Bus\Dispatcher as Bus;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Notifications\Dispatcher as Notifications;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Translation\MessageSelector;
use InvalidArgumentException;
use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Core\Alerts\ThrottleDecision;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Laravel\Agents\Approval;
use Shieldon\Laravel\Agents\ApprovalAlert;
use Shieldon\Laravel\Jobs\SendAlertSummaries;
use Shieldon\Laravel\Listeners\QueueOptions;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Support\InvalidConfig;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * Turns the firewall's bans into FirewallAlert notifications to the routes
 * of shieldon.notifications, held back by Core's AlertThrottle, and tells
 * the same routes of API keys' writes waiting for approval (approval()).
 *
 * The throttle counts in the CounterStore (the shared cache store of
 * shieldon.counters), so every worker shares it: one alert per kind and
 * window, then one summary of the rest. When the first alert of a window
 * is held back, a SendAlertSummaries job is queued for the end of the
 * window, so the summary goes out even when no ban follows; a later ban
 * also brings it, whichever comes first. On a sync queue connection, which
 * would run that job at once, none is queued: the summary waits for the
 * next ban of its kind (within the lookback). The throttle's scope is
 * "laravel", so its counts are never shared with a Core listener of your
 * own on the same store.
 *
 * The text is written by Core's AlertComposer with the package's
 * translations, in shieldon.notifications.locale, or the app's current
 * locale without one. Set it when a middleware switches the locale per
 * visitor, so a ban during their request is not written in theirs.
 */
final readonly class AlertNotifier
{
    public const SCOPE = 'laravel';

    /**
     * Seconds into the next window that SendAlertSummaries runs, so the
     * window is over on a worker whose clock is a little behind.
     */
    public const SUMMARY_DELAY = 5;

    /**
     * The event name, in shieldon.notifications.events, of an API key's
     * write held for a person's approval.
     */
    public const APPROVAL_REQUESTED = 'approval_requested';

    public function __construct(
        private Config $config,
        private SettingsLoader $settings,
        private Notifications $notifications,
        private Translator $translator,
        private CounterStore $counters,
        private Clock $clock,
        private Bus $bus,
        private ApprovalAlert $approvalAlert,
    ) {}

    /**
     * Notify the routes about $event, if its kind is one of
     * shieldon.notifications.events (which may be changed at run time) and
     * the throttle lets it through.
     *
     * @throws Throwable when the configuration is wrong or the throttle's store or the queue fails; nothing is sent then.
     */
    public function ban(IpBanned|BanEscalated $event): void
    {
        $kind = AlertKind::fromEvent($event);
        $options = Options::from($this->config, 'notifications');
        $routes = AlertRoutes::configured($options->section('routes')->all());

        if ($routes === [] || ! in_array($kind->value, $this->settings->load()->strings('notifications.events'), true)) {
            return;
        }

        $class = self::notificationClass($options);
        $composer = $this->composer($options);
        $throttle = $this->throttle($options);
        [$connection, $queue] = QueueOptions::from($options);

        // Without the throttle's count, sending could flood the routes: a
        // store that fails throws here, before anything is sent.
        $decision = $throttle?->hit($kind) ?? new ThrottleDecision(true);

        if ($decision->summary !== null) {
            $summary = $composer->summary($decision->summary);
            $this->notifications->send($this->notifiable($routes), $class::fromAlert($summary, FirewallAlert::SUMMARY.$kind->value, $connection, $queue));
        }

        if ($decision->send) {
            $this->notifications->send($this->notifiable($routes), $class::fromAlert($composer->forBan($event), $kind->value, $connection, $queue));
        } elseif ($throttle !== null) {
            $this->summariseLater($throttle, $connection, $queue);
        }
    }

    /**
     * Tell the routes that an API key's write waits for a person's
     * approval, if approval_requested is one of
     * shieldon.notifications.events. Not throttled: each one waits for a
     * decision, and AgentRequests caps how many a key has waiting at once.
     *
     * ApprovalAlert writes it, as AlertComposer writes a ban's.
     *
     * @throws Throwable when the configuration is wrong or the queue fails; nothing is sent then.
     */
    public function approval(Approval $approval): void
    {
        $options = Options::from($this->config, 'notifications');
        $routes = AlertRoutes::configured($options->section('routes')->all());

        if ($routes === [] || ! in_array(self::APPROVAL_REQUESTED, $this->settings->load()->strings('notifications.events'), true)) {
            return;
        }

        $class = self::notificationClass($options);
        $locale = $options->nullableString('locale');
        $alert = $this->approvalAlert->compose($approval, $locale === '' ? null : $locale);
        [$connection, $queue] = QueueOptions::from($options);
        $this->notifications->send($this->notifiable($routes), $class::fromAlert($alert, self::APPROVAL_REQUESTED, $connection, $queue));
    }

    /**
     * Send the summaries of past windows that are still due, one per kind.
     */
    public function flush(): void
    {
        $options = Options::from($this->config, 'notifications');
        $routes = AlertRoutes::configured($options->section('routes')->all());
        $throttle = $this->throttle($options);

        if ($routes === [] || $throttle === null) {
            return;
        }

        $class = self::notificationClass($options);
        $composer = $this->composer($options);
        [$connection, $queue] = QueueOptions::from($options);

        // Every kind: one taken out of the events since still has its summary due.
        foreach ($throttle->due(AlertKind::cases()) as $summary) {
            $this->notifications->send($this->notifiable($routes), $class::fromAlert($composer->summary($summary), FirewallAlert::SUMMARY.$summary->kind->value, $connection, $queue));
        }
    }

    /**
     * Send a test alert to every configured route now, without the queue
     * or the throttle, and say how each went: null when it was delivered,
     * otherwise what was thrown.
     *
     * @return array<string, Throwable|null> Keyed by the route's channel ("mail", "slack", ...).
     *
     * @throws InvalidArgumentException when the notification class or the locale settings are wrong.
     */
    public function test(): array
    {
        $options = Options::from($this->config, 'notifications');
        $class = self::notificationClass($options);
        $alert = $class::fromAlert($this->composer($options)->test($this->clock->now()), FirewallAlert::TEST);
        $results = [];

        foreach (AlertRoutes::configured($options->section('routes')->all()) as $channel => $route) {
            try {
                $this->notifications->sendNow($this->notifiable([$channel => $route]), $alert);
                $results[$channel] = null;
            } catch (Throwable $e) {
                $results[$channel] = $e;
            }
        }

        return $results;
    }

    /**
     * The throttle of shieldon.notifications.throttle; null when its window
     * is null or 0, which sends every alert. An empty window (an
     * environment variable set to nothing) is the default.
     *
     * @throws InvalidConfig when the window or the lookback is out of range, naming the setting.
     */
    public function throttle(?Options $options = null): ?AlertThrottle
    {
        $throttle = ($options ?? Options::from($this->config, 'notifications'))->section('throttle');
        $window = ($throttle->all()['window'] ?? null) === ''
            ? AlertThrottle::DEFAULT_WINDOW
            : $throttle->nullableInt('window', AlertThrottle::DEFAULT_WINDOW);

        if ($window === null || $window === 0) {
            return null;
        }

        try {
            return new AlertThrottle($this->counters, $this->clock, $window, $throttle->int('lookback', AlertThrottle::DEFAULT_LOOKBACK), self::SCOPE);
        } catch (InvalidAlertSetting $e) {
            throw new InvalidConfig(sprintf('shieldon.notifications.throttle: %s', $e->getMessage()), 0, $e);
        }
    }

    /**
     * Queue a SendAlertSummaries job for the end of the window, once per
     * window across every worker. Not on a sync connection: it would run
     * now, find the window still open and send nothing, yet the window's
     * job would count as queued.
     */
    private function summariseLater(AlertThrottle $throttle, ?string $connection, ?string $queue): void
    {
        $resolved = $connection ?? $this->config->get('queue.default');

        if (is_string($resolved) && $this->config->get(sprintf('queue.connections.%s.driver', $resolved)) === 'sync') {
            return;
        }

        $now = $this->clock->now()->getTimestamp();
        $index = intdiv($now, $throttle->window);
        $key = sprintf('shieldon:alert:%s:flush:%d:%d', self::SCOPE, $throttle->window, $index);

        if ($this->counters->increment($key, $throttle->window * 2) !== 1) {
            return;
        }

        // Into the next window, when this one's count is final.
        $this->bus->dispatch(new SendAlertSummaries(($index + 1) * $throttle->window - $now + self::SUMMARY_DELAY, $connection, $queue));
    }

    /**
     * The routes, with Shieldon's webhook channels pointing at the
     * configuration rather than carrying the secret into the queue.
     *
     * @param  array<string, mixed>  $routes
     */
    private function notifiable(array $routes): AnonymousNotifiable
    {
        $notifiable = new AnonymousNotifiable;

        foreach ($routes as $channel => $route) {
            $notifiable->route($channel, array_key_exists($channel, AlertRoutes::WEBHOOKS) ? AlertRoutes::CONFIGURED : $route);
        }

        return $notifiable;
    }

    private function composer(Options $options): AlertComposer
    {
        $locale = $options->nullableString('locale');
        $locale = $locale === '' ? null : $locale;

        return new AlertComposer(
            $this->stringConfig('app.name', 'Laravel'),
            $this->stringConfig('app.timezone', 'UTC'),
            fn (): array => $this->messages($locale),
            $this->stringConfig('app.url', ''),
            fn (string $message, int $count, string $key): string => $this->plural($message, $count, $key, $locale),
        );
    }

    /**
     * The form of the message $key for $count by Laravel's plural rules,
     * as trans_choice() picks it (three forms in Russian, six in Arabic,
     * one in Japanese; the fallback locale's rules for a message only it
     * has); English's for Core's own English, which no locale has.
     */
    private function plural(string $message, int $count, string $key, ?string $locale): string
    {
        $name = 'shieldon::notifications.'.$key;
        $line = $this->translator->choice($name, $count, [], $locale);

        return $line !== $name ? $line : (new MessageSelector)->choose($message, $count, 'en');
    }

    /**
     * The package's translations of AlertComposer::MESSAGES in $locale;
     * a key with no translation stays English.
     *
     * @return array<string, string>
     */
    private function messages(?string $locale): array
    {
        $messages = [];

        foreach (array_keys(AlertComposer::MESSAGES) as $key) {
            $name = 'shieldon::notifications.'.$key;
            $line = $this->translator->get($name, [], $locale);

            if (is_string($line) && $line !== $name) {
                $messages[$key] = $line;
            }
        }

        return $messages;
    }

    /**
     * @return class-string<FirewallAlert>
     */
    private static function notificationClass(Options $options): string
    {
        $class = $options->string('notification', FirewallAlert::class);

        if (! is_a($class, FirewallAlert::class, true)) {
            throw new InvalidConfig(sprintf('shieldon.notifications.notification must be %s or a subclass of it.', FirewallAlert::class));
        }

        return $class;
    }

    private function stringConfig(string $key, string $default): string
    {
        $value = $this->config->get($key);

        return is_string($value) && $value !== '' ? $value : $default;
    }
}
