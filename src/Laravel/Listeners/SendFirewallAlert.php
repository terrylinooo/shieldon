<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Listeners;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Notifications\Dispatcher as Notifications;
use Illuminate\Contracts\Translation\Translator;
use Illuminate\Notifications\AnonymousNotifiable;
use InvalidArgumentException;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Laravel\Notifications\FirewallAlert;
use Shieldon\Laravel\Settings\SettingsLoader;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * Sends a FirewallAlert to the routes in shieldon.notifications when one
 * of its events happens: a ban escalated, a temporary ban, a manual ban.
 *
 * The listener runs where the event happens and only queues the
 * notification; mail and webhooks are sent by a queue worker. The text is
 * written here, in the configured locale, so a visitor's locale never
 * leaks into an administrator's notification.
 *
 * The listener is synchronous so it can pick the notification's connection
 * and queue from the configuration. It runs inside the firewall, so a
 * failure here (a wrong notification class, a queue that is down) is
 * reported to the exception handler instead of thrown: the visitor still
 * gets the block page, the ban is still stored. The events to notify
 * about are read when a ban happens, not when the listener is built, so a
 * long-running worker sees a change.
 */
final readonly class SendFirewallAlert
{
    public function __construct(
        private Config $config,
        private SettingsLoader $settings,
        private Notifications $notifications,
        private Translator $translator,
        private ExceptionHandler $exceptions,
    ) {}

    public function handle(IpBanned|BanEscalated $event): void
    {
        try {
            $this->notify($event);
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }
    }

    private function notify(IpBanned|BanEscalated $event): void
    {
        $kind = match (true) {
            $event instanceof BanEscalated => FirewallAlert::BAN_ESCALATED,
            $event->manual => FirewallAlert::MANUAL_BAN,
            default => FirewallAlert::TEMPORARY_BAN,
        };

        $options = Options::from($this->config, 'notifications');
        $routes = $this->routes($options);

        if ($routes === [] || ! in_array($kind, $this->events(), true)) {
            return;
        }

        $notifiable = new AnonymousNotifiable;

        foreach ($routes as $channel => $route) {
            $notifiable->route($channel, $route);
        }

        $this->notifications->send($notifiable, $this->alert($options, $kind, $event));
    }

    private function alert(Options $options, string $kind, IpBanned|BanEscalated $event): FirewallAlert
    {
        $class = $options->string('notification', FirewallAlert::class);

        if (! is_a($class, FirewallAlert::class, true)) {
            throw new InvalidArgumentException(sprintf('shieldon.notifications.notification must be %s or a subclass of it.', FirewallAlert::class));
        }

        $locale = $options->nullableString('locale');
        $locale = $locale === null || $locale === '' ? null : $locale;
        $text = fn (string $key, array $replace = []): string => $this->text($key, $replace, $locale);

        if ($event instanceof BanEscalated) {
            $ip = $event->visitor->ip;
            $details = [
                $text('reason') => $event->reason->value,
                $text('attempts') => (string) $event->attempts,
                $text('expires') => $text('never'),
                $text('time') => $this->time($event->occurredAt),
            ];
        } else {
            $ip = $event->rule->ip;
            $details = [
                $text('reason') => $event->rule->reason->value,
                $text('expires') => $event->rule->expiresAt === null ? $text('never') : $this->time($event->rule->expiresAt),
                $text('time') => $this->time($event->rule->createdAt),
            ];
        }

        $app = $this->config->get('app.name');
        $app = is_string($app) && $app !== '' ? $app : 'Laravel';
        [$connection, $queue] = QueueOptions::from($options);

        return new $class(
            kind: $kind,
            ip: $ip,
            subject: $text('subject.'.$kind, ['app' => $app, 'ip' => $ip]),
            intro: $text('intro.'.$kind, ['ip' => $ip]),
            details: [$text('ip') => $ip] + $details + [$text('site') => $this->site($app)],
            connection: $connection,
            queue: $queue,
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function routes(Options $options): array
    {
        $routes = [];

        foreach ($options->section('routes')->all() as $channel => $route) {
            if (is_string($channel) && $route !== null && $route !== '' && $route !== []) {
                $routes[$channel] = $route;
            }
        }

        return $routes;
    }

    /**
     * shieldon.notifications.events, which may be changed at run time.
     *
     * @return list<string>
     */
    private function events(): array
    {
        return $this->settings->load()->strings('notifications.events');
    }

    private function site(string $app): string
    {
        $url = $this->config->get('app.url');

        return is_string($url) && $url !== '' ? sprintf('%s (%s)', $app, $url) : $app;
    }

    private function time(DateTimeImmutable $time): string
    {
        $zone = $this->config->get('app.timezone');

        return $time->setTimezone(new DateTimeZone(is_string($zone) && $zone !== '' ? $zone : 'UTC'))->format('Y-m-d H:i:s T');
    }

    /**
     * @param  array<string, string>  $replace
     */
    private function text(string $key, array $replace, ?string $locale): string
    {
        $text = $this->translator->get('shieldon::notifications.'.$key, $replace, $locale);

        return is_string($text) ? $text : $key;
    }
}
