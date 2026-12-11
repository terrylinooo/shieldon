<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use SensitiveParameter;
use Shieldon\Core\Alerts\AlertFailed;

/**
 * Posts a JSON body to a chat service's webhook or bot API, for the
 * Slack, Discord and Telegram alert senders.
 *
 * Core ships Psr18WebhookPoster for any PSR-18 client; a framework layer
 * may post through its own HTTP client and reuse the senders as they are.
 * An implementation bounds the request with a short timeout (the request
 * that caused the alert waits for it) and never lets the URL, which holds
 * the secret, into what it throws: build failures with AlertFailed's
 * factories, which leave it out.
 */
interface WebhookPoster
{
    /**
     * @param  string  $channel  The service, for error messages, such as "Slack"; AlertChannels adds the channel's own name ("ops") when it reports.
     * @param  string  $url  The webhook or bot API URL; a secret.
     * @param  array<string, mixed>  $payload  Encoded as JSON.
     *
     * @throws AlertFailed when the request cannot be built or sent, or the answer is not 2xx.
     */
    public function post(string $channel, #[SensitiveParameter] string $url, array $payload): void;
}
