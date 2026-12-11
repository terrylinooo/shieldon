<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use RuntimeException;
use SensitiveParameter;
use Shieldon\Core\Alerts\Truncate;

/**
 * An edge firewall could not be reached, refused a change, or answered
 * in a way the driver does not understand.
 *
 * The message names the provider and, when there is one, the HTTP status
 * and the provider's own explanation, with the credentials the driver
 * passed redacted. It never holds the client's own exception, which may
 * quote a URL or a header, so it is safe to log and to show.
 */
final class EdgeSyncFailed extends RuntimeException
{
    /**
     * The longest explanation kept from the provider's answer.
     */
    public const MAX_DETAIL = 300;

    /**
     * @param  string  $provider  The service ("Cloudflare").
     */
    private function __construct(public readonly string $provider, string $message)
    {
        parent::__construct($message);
    }

    public static function invalidRequest(string $provider): self
    {
        return new self($provider, sprintf('%s: the request could not be built; check the settings.', $provider));
    }

    /**
     * @param  string  $cause  What went wrong, in a few words free of secrets ("network error"); empty if unknown.
     */
    public static function unreachable(string $provider, string $cause = ''): self
    {
        return new self($provider, sprintf('%s could not be reached%s.', $provider, $cause === '' ? '' : ' ('.$cause.')'));
    }

    /**
     * The provider refused the request, with HTTP $status and, in
     * $detail, its own explanation. Every non-empty string in $secrets
     * (the API token, say) is redacted from it.
     *
     * @param  list<string>  $secrets
     */
    public static function refused(string $provider, int $status, string $detail = '', #[SensitiveParameter] array $secrets = []): self
    {
        $detail = self::clean($detail, $secrets);

        return new self($provider, sprintf('%s answered with HTTP %d%s', $provider, $status, $detail === '' ? '.' : ': '.$detail));
    }

    /**
     * The provider's sign-in (an OAuth token endpoint) refused the
     * credentials, with HTTP $status and, in $detail, its explanation,
     * every non-empty string in $secrets redacted.
     *
     * @param  list<string>  $secrets
     */
    public static function signInRefused(string $provider, int $status, string $detail = '', #[SensitiveParameter] array $secrets = []): self
    {
        $detail = self::clean($detail, $secrets);

        return new self($provider, sprintf('%s could not sign in (HTTP %d)%s', $provider, $status, $detail === '' ? '.' : ': '.$detail));
    }

    /**
     * More entries than the provider's list can hold: $count wanted, at most $capacity.
     */
    public static function tooMany(string $provider, int $count, int $capacity, string $hint): self
    {
        return new self($provider, sprintf('%s can hold %d entries here and %d are wanted; %s', $provider, $capacity, $count, $hint));
    }

    /**
     * The answer is not what the provider's API documents: $what says how.
     */
    public static function unexpected(string $provider, string $what): self
    {
        return new self($provider, sprintf('%s gave an unexpected answer: %s.', $provider, $what));
    }

    /**
     * A change the provider accepted failed while it was being applied.
     *
     * @param  list<string>  $secrets
     */
    public static function operationFailed(string $provider, string $detail = '', #[SensitiveParameter] array $secrets = []): self
    {
        $detail = self::clean($detail, $secrets);

        return new self($provider, sprintf('%s could not apply the change%s', $provider, $detail === '' ? '.' : ': '.$detail));
    }

    /**
     * A change the provider accepted was still being applied after $seconds.
     */
    public static function stillPending(string $provider, int $seconds): self
    {
        return new self($provider, sprintf('%s was still applying the change after about %d seconds; the next run picks up where it stands.', $provider, $seconds));
    }

    /**
     * @param  list<string>  $secrets
     */
    private static function clean(string $text, #[SensitiveParameter] array $secrets): string
    {
        $text = trim((string) preg_replace('/[\x00-\x1F\x7F]+/', ' ', $text));
        $secrets = array_values(array_filter($secrets, static fn (string $secret): bool => $secret !== ''));
        usort($secrets, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return Truncate::to(str_replace($secrets, '[redacted]', $text), self::MAX_DETAIL);
    }
}
