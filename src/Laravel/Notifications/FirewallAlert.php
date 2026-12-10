<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Notifications;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Tells administrators that the firewall banned an address.
 *
 * It goes to the routes of shieldon.notifications: "mail" and "slack" (an
 * incoming webhook) are built in. For another channel, extend this class
 * with the channel's to<Channel>() method and set it as
 * shieldon.notifications.notification; subject(), intro() and details()
 * hold the text, already translated.
 */
class FirewallAlert extends Notification implements ShouldQueue
{
    public const BAN_ESCALATED = 'ban_escalated';

    public const TEMPORARY_BAN = 'temporary_ban';

    public const MANUAL_BAN = 'manual_ban';

    /**
     * No delay. Laravel 12 reads it from every queued notification; the
     * Queueable trait would declare it, with behaviour this class needs none of.
     *
     * @var \DateTimeInterface|\DateInterval|int|null
     */
    public $delay = null;

    /**
     * @param  string  $kind  One of the constants above.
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
     * The channels of the notifiable's routes; "slack" is the incoming
     * webhook channel.
     *
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        $channels = $notifiable instanceof AnonymousNotifiable ? array_keys($notifiable->routes) : ['mail'];

        return array_map(
            static fn (int|string $channel): string => $channel === 'slack' ? SlackWebhookChannel::class : (string) $channel,
            $channels,
        );
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)->subject($this->subject)->line($this->intro);

        foreach ($this->details as $label => $value) {
            $message->line($label.': '.$value);
        }

        return $message;
    }

    /**
     * The payload of a Slack incoming webhook.
     *
     * @return array{text: string}
     */
    public function toSlackWebhook(object $notifiable): array
    {
        $lines = ['*'.self::slack($this->subject).'*', self::slack($this->intro)];

        foreach ($this->details as $label => $value) {
            $lines[] = self::slack($label).': '.self::slack($value);
        }

        return ['text' => implode("\n", $lines)];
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

    /**
     * Slack reads <, > and & as markup.
     */
    private static function slack(string $text): string
    {
        return str_replace(['&', '<', '>'], ['&amp;', '&lt;', '&gt;'], $text);
    }
}
