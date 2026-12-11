<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use InvalidArgumentException;
use SensitiveParameter;
use Shieldon\Core\Contracts\AlertSender;

/**
 * Sends alerts to a Telegram chat through a bot, as plain text.
 *
 * Create the bot with @BotFather, add it to the chat (or start a private
 * chat with it), and give its token and the chat's id.
 */
final readonly class TelegramBotSender implements AlertSender
{
    /**
     * Telegram refuses longer messages.
     */
    public const MAX_LENGTH = 4096;

    /**
     * @param  string  $token  The bot token, "123456:ABC..."; keep it in your configuration, it is a secret.
     * @param  string  $chatId  The chat's numeric id ("-100..." for groups and channels) or a public channel's "@name".
     *
     * @throws InvalidArgumentException when the token or the chat id is malformed; the message leaves the token out.
     */
    public function __construct(
        private WebhookClient $http,
        #[SensitiveParameter] private string $token,
        private string $chatId,
    ) {
        if (preg_match('/^\d+:[A-Za-z0-9_-]+$/D', $token) !== 1) {
            throw new InvalidArgumentException('The Telegram bot token must look like "123456:ABC-DEF...".');
        }

        if (preg_match('/^(-?\d+|@[A-Za-z][A-Za-z0-9_]{3,})$/D', $chatId) !== 1) {
            throw new InvalidArgumentException('The Telegram chat id must be a number or a public channel\'s "@name".');
        }
    }

    public function send(Alert $alert): void
    {
        $this->http->post('Telegram', 'https://api.telegram.org/bot'.$this->token.'/sendMessage', $this->payload($alert));
    }

    /**
     * The sendMessage JSON body.
     *
     * @return array{chat_id: string, text: string, disable_web_page_preview: bool}
     */
    public function payload(Alert $alert): array
    {
        return [
            'chat_id' => $this->chatId,
            'text' => Truncate::to($alert->text(), self::MAX_LENGTH),
            'disable_web_page_preview' => true,
        ];
    }
}
