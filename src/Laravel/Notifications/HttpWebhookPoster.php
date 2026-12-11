<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Notifications;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use ReflectionClass;
use SensitiveParameter;
use Shieldon\Core\Alerts\AlertFailed;
use Shieldon\Core\Alerts\Psr18WebhookPoster;
use Shieldon\Core\Contracts\WebhookPoster;
use Throwable;

/**
 * A WebhookPoster on Laravel's HTTP client, so Core's Slack, Discord and
 * Telegram senders post through it and Http::fake() works in tests.
 *
 * Redirects are not followed: a webhook never redirects, and following one
 * would post the alert to another host. Whatever goes wrong becomes an
 * AlertFailed without the URL in it. The client's own exceptions are
 * dropped, because they quote the URL they failed to reach (a connection
 * error, or a stray request under Http::preventStrayRequests()), and the
 * URL holds the webhook's secret or the bot token.
 */
final readonly class HttpWebhookPoster implements WebhookPoster
{
    /**
     * @param  int  $timeout  Seconds to wait for the service; a queue worker waits as long.
     */
    public function __construct(private Factory $http, private int $timeout = 5) {}

    public function post(string $channel, #[SensitiveParameter] string $url, array $payload): void
    {
        // Encoded as Psr18WebhookPoster does, so both send the same bytes,
        // and text that is not valid UTF-8 cannot fail the alert.
        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);

        if ($body === false) {
            throw AlertFailed::invalidRequest($channel);
        }

        try {
            $response = $this->http
                ->acceptJson()
                ->withBody($body, 'application/json')
                ->timeout($this->timeout)
                ->withoutRedirecting()
                ->post($url);
        } catch (Throwable $e) {
            throw AlertFailed::unreachable($channel, self::cause($e));
        }

        if (! $response->successful()) {
            throw AlertFailed::status($channel, $response->status(), substr($response->body(), 0, Psr18WebhookPoster::MAX_ERROR_BODY), $url);
        }
    }

    /**
     * What went wrong, without the client's message, which quotes the URL.
     */
    private static function cause(Throwable $e): string
    {
        $class = new ReflectionClass($e);

        return match (true) {
            $e instanceof ConnectionException => 'network error',
            $class->isAnonymous() => '',
            default => $class->getShortName(),
        };
    }
}
