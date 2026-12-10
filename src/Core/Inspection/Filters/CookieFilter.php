<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Filters;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Resettable;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;

/**
 * Challenges clients that do not run JavaScript.
 *
 * Pages include script() (Laravel: <x-shieldon::cookie-script />), which
 * sets a cookie in the browser. Requests without that cookie are counted
 * per client; more than $limit of them within $window seconds are
 * challenged. A first visit has no cookie yet, which is why there is a limit.
 *
 * The cookie is written by JavaScript, so it cannot be HttpOnly; it carries
 * no secret. It is SameSite=Lax, and Secure on HTTPS pages.
 */
final readonly class CookieFilter implements Resettable, Stage
{
    private const TOKEN = '/^[A-Za-z0-9_-]{1,64}\z/';

    private Window $window;

    /**
     * @throws InvalidArgumentException when the name or value is not a plain token or a number is below one.
     */
    public function __construct(
        CounterStore $counters,
        Clock $clock,
        private string $name = 'ssjd',
        private string $value = '1',
        private int $limit = 5,
        int $window = 3600,
        private int $ipv6Prefix = 64,
    ) {
        IpAddress::assertIpv6Prefix($ipv6Prefix);

        if (preg_match(self::TOKEN, $name) !== 1 || preg_match(self::TOKEN, $value) !== 1) {
            throw new InvalidArgumentException('The cookie name and value may only contain letters, digits, "_" and "-" (at most 64).');
        }

        if ($limit < 1) {
            throw new InvalidArgumentException(sprintf('The cookie limit must be at least 1, %d given.', $limit));
        }

        $this->window = new Window($counters, $clock, $window);
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        if ($visitor->cookie($this->name) === $this->value) {
            return null;
        }

        [$hits, $retryAfter] = $this->window->hit('cookie', IpAddress::clientKey($visitor->ip, $this->ipv6Prefix));

        if ($hits <= $this->limit) {
            return null;
        }

        return Verdict::challenge(Reason::MissingJsCookie, null, [
            'limit' => $this->limit,
            'period' => $this->window->seconds,
            'retry_after' => $retryAfter,
        ]);
    }

    public function reset(Visitor $visitor): void
    {
        $this->window->forget('cookie', IpAddress::clientKey($visitor->ip, $this->ipv6Prefix));
    }

    /**
     * The <script> element that sets the cookie for 30 days.
     *
     * @param  string|null  $nonce  A Content-Security-Policy nonce, if the page uses one.
     */
    public function script(?string $nonce = null): string
    {
        $nonceAttribute = $nonce === null || $nonce === ''
            ? ''
            : ' nonce="'.htmlspecialchars($nonce, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8').'"';

        // The name and value are validated tokens, safe inside a JS string.
        return sprintf(
            '<script%s>document.cookie="%s=%s; path=/; max-age=2592000; SameSite=Lax"+(location.protocol==="https:"?"; Secure":"");</script>',
            $nonceAttribute,
            $this->name,
            $this->value,
        );
    }
}
