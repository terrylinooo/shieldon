<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use LogicException;
use SensitiveParameter;
use Shieldon\Core\Contracts\AlertSender;
use Shieldon\Core\Contracts\WebhookPoster;

/**
 * Sends alerts to a Telegram chat through a bot, as plain text.
 *
 * Create the bot with @BotFather, add it to the chat (or start a private
 * chat with it), and give its token and the chat's id.
 *
 * Unlike Discord, Telegram has no switch to keep a message from pinging:
 * an "@username" in the text (in your site's name or your own messages;
 * the rest is IP addresses, times and Core's words) notifies that member
 * of the chat. Leave "@" out of them if that matters to you.
 */
final readonly class TelegramBotSender implements AlertSender
{
    /**
     * Telegram refuses longer messages, counted in UTF-16 code units.
     */
    public const MAX_LENGTH = 4096;

    public const API = 'https://api.telegram.org';

    private string $apiBase;

    /**
     * @param  string  $token  The bot token, "123456:ABC..."; keep it in your configuration, it is a secret.
     * @param  string  $chatId  The chat's numeric id ("-100..." for groups and channels) or a public channel's "@name".
     * @param  string  $apiBase  The Bot API server: Telegram's, or your own (telegram-bot-api) or a proxy, over https.
     *
     * @throws InvalidAlertSetting when the token, the chat id or the API URL is malformed; the message leaves the token out.
     */
    public function __construct(
        private WebhookPoster $poster,
        #[SensitiveParameter] private string $token,
        private string $chatId,
        string $apiBase = self::API,
    ) {
        if (preg_match('/^\d+:[A-Za-z0-9_-]+$/D', $token) !== 1) {
            throw new InvalidAlertSetting('The Telegram bot token must look like "123456:ABC-DEF...".', 'telegram_bot_token');
        }

        // Usernames have at least five characters.
        if (preg_match('/^(-?\d+|@[A-Za-z][A-Za-z0-9_]{4,})$/D', $chatId) !== 1) {
            throw new InvalidAlertSetting('The Telegram chat id must be a number or a public channel\'s "@name".', 'telegram_chat_id');
        }

        WebhookUrl::assertHttps('The Telegram Bot API URL', 'telegram_api_base', $apiBase);
        $this->apiBase = rtrim($apiBase, '/');
    }

    public function send(Alert $alert): void
    {
        $this->poster->post('Telegram', $this->apiBase.'/bot'.$this->token.'/sendMessage', self::payload($alert, $this->chatId));
    }

    /**
     * The sendMessage JSON body, for the chat $chatId.
     *
     * Previews are turned off with link_preview_options (Bot API 7.0 and
     * later). The older disable_web_page_preview is not sent alongside it:
     * a server that predates 7.0 ignores the field it does not know and
     * shows previews, which is harmless, while sending both depends on how
     * each server treats the deprecated one.
     *
     * @return array{chat_id: string, text: string, link_preview_options: array{is_disabled: bool}}
     */
    public static function payload(Alert $alert, string $chatId): array
    {
        return [
            'chat_id' => $chatId,
            'text' => Truncate::to($alert->text(), self::MAX_LENGTH, utf16: true),
            'link_preview_options' => ['is_disabled' => true],
        ];
    }

    /**
     * Refused, since the serialized sender would hold its bot token in
     * clear, for a cache or a debugging tool to keep. Build it again from
     * the configuration instead. var_export() and an (array) cast cannot be
     * refused; keep the sender out of them.
     *
     * @return array<string, mixed>
     *
     * @throws LogicException always.
     */
    public function __serialize(): array
    {
        throw new LogicException('The Telegram sender holds a secret and is not serialized.');
    }

    /**
     * What var_dump() and print_r() show, without the secret token.
     *
     * @return array<string, mixed>
     */
    public function __debugInfo(): array
    {
        return ['poster' => $this->poster, 'token' => '[redacted]', 'chatId' => $this->chatId, 'apiBase' => $this->apiBase];
    }
}
