<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Notifications;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use SensitiveParameter;
use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Alerts\AlertChannels;
use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\AlertLog;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Core\Contracts\WebhookPoster;
use Throwable;

/**
 * The routes of shieldon.notifications, and the Slack, Discord and
 * Telegram ones turned into Core's senders.
 *
 * The webhook routes are mapped to the flat settings of
 * AlertChannels::fromSettings(), so which setting makes which channel is
 * decided once, in Core, and the senders, their payloads and their
 * escaping are Core's.
 *
 * A route's secret (a webhook URL, a bot token) never travels with a
 * queued notification: the listener routes the webhook channels to
 * CONFIGURED, and the channel reads the secret from the configuration when
 * it sends. A database or Redis queue therefore never stores it, not even
 * in failed_jobs.
 */
final readonly class AlertRoutes
{
    /**
     * The routes Shieldon sends to itself, and their notification channels.
     */
    public const WEBHOOKS = [
        'slack' => SlackWebhookChannel::class,
        'discord' => DiscordWebhookChannel::class,
        'telegram' => TelegramBotChannel::class,
    ];

    /**
     * The route of a webhook channel in a queued notification: "read it
     * from this configuration key when sending".
     */
    public const CONFIGURED = 'shieldon.notifications.routes';

    /**
     * Where each setting of AlertChannels::fromSettings() comes from, to
     * name it in messages: InvalidAlertSetting::$key is the Core name.
     */
    public const CONFIG_KEYS = [
        'slack_webhook_url' => 'shieldon.notifications.routes.slack',
        'discord_webhook_url' => 'shieldon.notifications.routes.discord',
        'telegram_bot_token' => 'shieldon.notifications.routes.telegram.token',
        'telegram_chat_id' => 'shieldon.notifications.routes.telegram.chat_id',
        'telegram_api_base' => 'shieldon.notifications.routes.telegram.api_base',
    ];

    public function __construct(private WebhookPoster $poster, private Config $config) {}

    /**
     * The routes that are set, by channel: an empty string, null, an empty
     * list or a Telegram route whose token and chat id are both empty (as
     * unset environment variables give) leaves its channel out.
     *
     * @param  array<array-key, mixed>  $routes
     * @return array<string, mixed>
     */
    public static function configured(#[SensitiveParameter] array $routes): array
    {
        $set = [];

        foreach ($routes as $channel => $route) {
            // The API server alone makes no Telegram channel.
            $significant = $channel === 'telegram' && is_array($route) ? array_diff_key($route, ['api_base' => true]) : $route;

            if (is_string($channel) && ! self::blank($significant)) {
                $set[$channel] = $route;
            }
        }

        return $set;
    }

    /**
     * The webhook routes among $routes as AlertChannels::fromSettings()
     * reads them; other routes (mail, ...) are ignored.
     *
     * @param  array<array-key, mixed>  $routes
     * @return array<string, string|null>
     *
     * @throws InvalidAlertSetting when a webhook route has the wrong type; the message quotes no value.
     */
    public static function settings(#[SensitiveParameter] array $routes): array
    {
        $settings = [];

        if (array_key_exists('slack', $routes)) {
            $settings['slack_webhook_url'] = self::string($routes['slack'], 'slack_webhook_url');
        }

        if (array_key_exists('discord', $routes)) {
            $settings['discord_webhook_url'] = self::string($routes['discord'], 'discord_webhook_url');
        }

        if (array_key_exists('telegram', $routes) && $routes['telegram'] !== null) {
            $telegram = $routes['telegram'];

            if (! is_array($telegram)) {
                throw new InvalidAlertSetting('shieldon.notifications.routes.telegram must be an array with "token" and "chat_id".');
            }

            $settings['telegram_bot_token'] = self::string($telegram['token'] ?? null, 'telegram_bot_token');
            // A numeric chat id may be written as a number in the config.
            $chat = $telegram['chat_id'] ?? null;
            $settings['telegram_chat_id'] = self::string(is_int($chat) ? (string) $chat : $chat, 'telegram_chat_id');
            $settings['telegram_api_base'] = self::string($telegram['api_base'] ?? null, 'telegram_api_base');
        }

        return $settings;
    }

    /**
     * The Slack, Discord and Telegram channels of $routes. A route that is
     * malformed is left out and goes to $report, as with
     * AlertChannels::build().
     *
     * @param  array<array-key, mixed>  $routes
     * @param  Closure(Throwable, string): void  $report
     */
    public function channels(#[SensitiveParameter] array $routes, Closure $report): AlertChannels
    {
        $settings = [];

        // One route at a time, so a route of the wrong type costs only its own channel.
        foreach (array_intersect_key($routes, self::WEBHOOKS) as $channel => $route) {
            try {
                $settings += self::settings([$channel => $route]);
            } catch (InvalidAlertSetting $e) {
                $report($e, (string) $channel);
            }
        }

        return AlertChannels::fromSettings($this->poster, $settings, $report);
    }

    /**
     * Send $alert through the webhook channel $channel, to $route, or to
     * the configured route when $route is CONFIGURED.
     *
     * @param  key-of<self::WEBHOOKS>  $channel
     *
     * @throws InvalidAlertSetting when the route is missing or malformed.
     * @throws Throwable what the sender threw, an AlertFailed for the built-in ones, so the queue retries it.
     */
    public function send(string $channel, #[SensitiveParameter] mixed $route, Alert $alert): void
    {
        if ($route === self::CONFIGURED) {
            $route = $this->config->get(self::CONFIGURED.'.'.$channel);
        }

        $failure = null;
        $channels = $this->channels([$channel => $route], static function (Throwable $e) use (&$failure): void {
            $failure = $e;
        });

        if ($failure !== null) {
            throw $failure;
        }

        if ($channels->isEmpty()) {
            throw new InvalidAlertSetting(sprintf('The %s route of shieldon.notifications is not set.', $channel));
        }

        foreach ($channels->send($alert) as $failed) {
            if ($failed !== null) {
                throw $failed;
            }
        }
    }

    /**
     * What $e says, safe to show and log (AlertLog::describe()), with the
     * configuration key of the setting at fault when it names one.
     *
     * Only a service's error (AlertFailed) carries text from outside;
     * $quote, when given, is applied to it alone. A setting's message and
     * the configuration key added here are Shieldon's own words.
     *
     * @param  (Closure(string): string)|null  $quote
     */
    public static function describe(Throwable $e, ?Closure $quote = null): string
    {
        $message = AlertLog::describe($e);

        if ($quote !== null && $e instanceof AlertFailed) {
            return $quote($message);
        }

        $key = $e instanceof InvalidAlertSetting && $e->key !== null ? (self::CONFIG_KEYS[$e->key] ?? null) : null;

        return $key === null || str_contains($message, $key) ? $message : sprintf('%s (%s)', $message, $key);
    }

    private static function string(mixed $value, string $key): ?string
    {
        if ($value !== null && ! is_string($value)) {
            throw new InvalidAlertSetting(sprintf('%s must be a string.', self::CONFIG_KEYS[$key]), $key);
        }

        return $value;
    }

    private static function blank(mixed $value): bool
    {
        if (is_array($value)) {
            foreach ($value as $item) {
                if (! self::blank($item)) {
                    return false;
                }
            }

            return true;
        }

        return $value === null || (is_string($value) && trim($value) === '');
    }
}
