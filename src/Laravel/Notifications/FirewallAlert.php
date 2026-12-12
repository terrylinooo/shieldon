<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Notifications;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Alerts\SlackWebhookSender;
use Shieldon\Core\Enums\AlertKind;

/**
 * Tells administrators that the firewall banned an address, sums up the
 * alerts the throttle held back, tells them an API key's write waits for
 * their approval, or tests the routes.
 *
 * It goes to the routes of shieldon.notifications: "mail", "slack" (an
 * incoming webhook), "discord" (a webhook) and "telegram" (a bot) are
 * built in; the last three post Core's payloads, written from toAlert().
 * For another channel, extend this class with the channel's to<Channel>()
 * method and set it as shieldon.notifications.notification; $subject,
 * $intro and $details hold the text, already translated.
 */
class FirewallAlert extends Notification implements ShouldQueue
{
    /**
     * The kind of a test alert (shieldon:alert-test).
     */
    public const TEST = 'test';

    /**
     * The start of a summary's kind: "summary.temporary_ban".
     */
    public const SUMMARY = 'summary.';

    /**
     * No delay. Laravel 12 reads it from every queued notification; the
     * Queueable trait would declare it, with behaviour this class needs none of.
     *
     * @var \DateTimeInterface|\DateInterval|int|null
     */
    public $delay = null;

    /**
     * @param  string  $kind  An AlertKind value for a ban ("ban_escalated"), SUMMARY and one for a summary of held back alerts, AlertNotifier::APPROVAL_REQUESTED ("approval_requested") for a write waiting for approval, TEST for a test.
     * @param  string  $ip  The address it is about: banned, or one a write waiting for approval would ban or unban; empty for a summary, a test or an edge sync.
     * @param  array<string, string>  $details  Labels and values, in order.
     * @param  string|null  $connection  The queue connection; null for the default.
     * @param  string|null  $queue  The queue; null for the default.
     */
    final public function __construct(
        public readonly string $kind,
        public readonly string $ip,
        public readonly string $subject,
        public readonly string $intro,
        public readonly array $details,
        public ?string $connection = null,
        public ?string $queue = null,
    ) {}

    /**
     * A notification of Core's $alert.
     *
     * @param  string  $kind  As for the constructor; the alert's AlertKind value by default.
     */
    public static function fromAlert(Alert $alert, ?string $kind = null, ?string $connection = null, ?string $queue = null): static
    {
        return new static(
            $kind ?? $alert->kind->value ?? self::TEST,
            $alert->ip ?? '',
            $alert->subject,
            $alert->intro,
            $alert->details,
            $connection,
            $queue,
        );
    }

    /**
     * The channels of the notifiable's routes; "slack", "discord" and
     * "telegram" are Shieldon's own webhook channels.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = $notifiable instanceof AnonymousNotifiable ? array_keys($notifiable->routes) : ['mail'];

        return array_map(
            static fn (int|string $channel): string => AlertRoutes::WEBHOOKS[$channel] ?? (string) $channel,
            $channels,
        );
    }

    /**
     * The alert as Core's senders take it: the Slack, Discord and Telegram
     * channels post what Core writes from it. Override it to change what
     * they get.
     */
    public function toAlert(): Alert
    {
        $kind = str_starts_with($this->kind, self::SUMMARY) ? substr($this->kind, strlen(self::SUMMARY)) : $this->kind;

        // A test or custom alert has no AlertKind; the payloads do not depend on it.
        return new Alert(AlertKind::tryFrom($kind), $this->subject, $this->intro, $this->details, $this->ip === '' ? null : $this->ip);
    }

    public function toMail(object $notifiable): MailMessage
    {
        // The lines may hold words from outside (an agent's note, a key's
        // name): escaped as Laravel's secured Markdown does, so they cannot
        // make a link. Blade escapes the HTML.
        $escape = static fn (string $line): string => strtr($line, ['\\' => '\\\\', '[' => '\\[']);
        $message = (new MailMessage)->subject($this->subject)->line($escape($this->intro));

        foreach ($this->details as $label => $value) {
            $message->line($escape($label.': '.$value));
        }

        return $message;
    }

    /**
     * The payload the "slack" channel posts, as Core's SlackWebhookSender
     * writes it. Final, because the channel writes it from toAlert():
     * override that instead.
     *
     * @return array{text: string, blocks?: list<array{type: string, text: array{type: string, text: string, emoji: bool}}>, unfurl_links: bool, unfurl_media: bool}
     */
    final public function toSlackWebhook(object $notifiable): array
    {
        return SlackWebhookSender::payload($this->toAlert());
    }

    /**
     * For the database and broadcast channels.
     *
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => $this->kind,
            'ip' => $this->ip,
            'subject' => $this->subject,
            'intro' => $this->intro,
            'details' => $this->details,
        ];
    }
}
