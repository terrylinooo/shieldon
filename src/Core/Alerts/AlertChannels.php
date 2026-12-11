<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Closure;
use SensitiveParameter;
use Shieldon\Core\Contracts\AlertSender;
use Shieldon\Core\Contracts\WebhookPoster;
use Throwable;

/**
 * The channels an alert goes to, by name. A channel that fails does not
 * keep the alert from the others.
 *
 * A name may be any string but an empty one, one that starts with "@"
 * or a number: SendBanAlerts reports its own failures as "@throttle" and
 * "@writer", so a channel must never be mistaken for them, and PHP keys
 * a numeric name such as "123" by the integer, which a list's keys are
 * too. Names are therefore always the string keys of what send() returns.
 */
final readonly class AlertChannels
{
    /** @var array<string, AlertSender> */
    private array $senders;

    /**
     * @param  array<string, AlertSender>  $senders  Keyed by a name of your choice, such as "slack".
     *
     * @throws InvalidAlertSetting when a name is empty, a number or starts with "@".
     */
    public function __construct(array $senders)
    {
        foreach (array_keys($senders) as $name) {
            self::assertName($name);
        }

        $this->senders = $senders;
    }

    /**
     * The built-in channels, from settings as they come from a
     * configuration file or the environment:
     *
     * - "slack_webhook_url": the "slack" channel;
     * - "discord_webhook_url": the "discord" channel;
     * - "telegram_bot_token" and "telegram_chat_id", both needed, with
     *   "telegram_api_base" for your own Bot API server: the "telegram"
     *   channel.
     *
     * A channel whose settings are empty or missing is left out, quietly;
     * one that is set but malformed, or a Telegram channel with only one
     * of its two settings, is left out and reported as build() does.
     * Other keys are ignored.
     *
     * @param  array<string, string|null>  $settings
     * @param  (Closure(Throwable, string): void)|null  $report
     */
    public static function fromSettings(WebhookPoster $poster, #[SensitiveParameter] array $settings, ?Closure $report = null): self
    {
        $setting = static function (string $key) use ($settings): string {
            $value = $settings[$key] ?? null;

            return is_string($value) ? trim($value) : '';
        };

        $slack = $setting('slack_webhook_url');
        $discord = $setting('discord_webhook_url');
        $token = $setting('telegram_bot_token');
        $chatId = $setting('telegram_chat_id');
        $apiBase = $setting('telegram_api_base');
        $factories = [];

        if ($slack !== '') {
            $factories['slack'] = static fn (): AlertSender => new SlackWebhookSender($poster, $slack);
        }

        if ($discord !== '') {
            $factories['discord'] = static fn (): AlertSender => new DiscordWebhookSender($poster, $discord);
        }

        if ($token !== '' || $chatId !== '') {
            $factories['telegram'] = static fn (): AlertSender => $token === '' || $chatId === ''
                ? throw new InvalidAlertSetting('The Telegram channel needs both telegram_bot_token and telegram_chat_id.', $token === '' ? 'telegram_bot_token' : 'telegram_chat_id')
                : new TelegramBotSender($poster, $token, $chatId, $apiBase === '' ? TelegramBotSender::API : $apiBase);
        }

        return self::build($factories, $report);
    }

    /**
     * The channels whose senders could be built, leaving out the others.
     *
     * The senders' constructors refuse a malformed URL, token or chat id.
     * Built here, such a setting, or a reserved name, costs its own
     * channel, not the request: what was thrown goes to $report with the
     * channel's name, or to PHP's error log without it, and the other
     * channels are kept.
     *
     * @param  array<string, Closure(): AlertSender>  $factories  Keyed by the channel's name.
     * @param  (Closure(Throwable, string): void)|null  $report
     */
    public static function build(array $factories, ?Closure $report = null): self
    {
        $senders = [];

        foreach ($factories as $key => $factory) {
            $name = (string) $key;

            try {
                self::assertName($key);
                $senders[$name] = $factory();
            } catch (Throwable $e) {
                AlertLog::report($report, $e, $name, sprintf('set up the alert channel "%s"', $name));
            }
        }

        return new self($senders);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->senders);
    }

    public function isEmpty(): bool
    {
        return $this->senders === [];
    }

    /**
     * Send $alert through every channel and say how each went: null when
     * it was delivered, otherwise what was thrown (AlertFailed for the
     * built-in senders).
     *
     * @return array<string, Throwable|null> Keyed by the channel's name.
     */
    public function send(Alert $alert): array
    {
        $results = [];

        foreach ($this->senders as $name => $sender) {
            try {
                $sender->send($alert);
                $results[$name] = null;
            } catch (Throwable $e) {
                $results[$name] = $e;
            }
        }

        return $results;
    }

    /**
     * @throws InvalidAlertSetting when $name is empty, a number (PHP keys a numeric string by the integer) or reserved.
     */
    private static function assertName(int|string $name): void
    {
        if (is_int($name) || $name === '' || str_starts_with($name, '@')) {
            throw new InvalidAlertSetting('An alert channel\'s name must not be empty, a number or start with "@", which SendBanAlerts keeps for its own reports.');
        }
    }
}
