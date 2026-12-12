<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Filters;

use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\DescribedStage;
use Shieldon\Core\Inspection\Resettable;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;

/**
 * Challenges clients that do not run JavaScript.
 *
 * How it works:
 *
 * 1. Every HTML page prints script() (Laravel: <x-shieldon::cookie-script />
 *    in the layout's <head>). A browser runs it and stores the cookie
 *    $name=$value for 30 days. The server never sets this cookie itself.
 * 2. Every later request from that browser to the same host carries the
 *    cookie, AJAX/fetch from the page included, and passes this filter.
 * 3. A request without it is counted per client (an IPv4 address or an
 *    IPv6 prefix). Up to $limit of them within $window seconds pass: a
 *    first visit has no cookie yet. The next one is challenged (the
 *    CAPTCHA; JSON clients get a 403 with "action": "challenge").
 *
 * So a client that never loads a page with the script (curl, a mobile app,
 * a webhook, another server, a front-end on another host) is challenged
 * after $limit requests. Keep such routes out of the middleware, or leave
 * this filter off.
 *
 * The cookie is written by JavaScript, so it cannot be HttpOnly; it carries
 * no secret, and a bot that sets it by hand passes: the filter only weeds
 * out clients that run no script at all. It is SameSite=Lax, Secure on
 * HTTPS pages, and set for the current host only (no Domain attribute).
 */
final readonly class CookieFilter implements DescribedStage, Resettable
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

    public static function describe(): StageDescription
    {
        return new StageDescription(
            id: 'cookie',
            name: 'JavaScript cookie',
            description: 'Challenges clients that keep requesting pages without the cookie a script sets in the browser: clients that run no JavaScript. Needs <x-shieldon::cookie-script /> in your layout, or every visitor is challenged after a few requests; keep routes for scripts and apps out of the middleware. One counter write per request without the cookie.',
            kind: StageKind::Filter,
            verdicts: [Action::Challenge],
            cost: StageCost::Counters,
            settings: ['filters.cookie.'],
        );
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
     * The <script> element that sets the cookie for 30 days. Print it on
     * every page the filter protects, before the page's own scripts, so the
     * cookie is there for the page's first AJAX request. A front-end that
     * is not rendered by PHP sets the same cookie itself:
     * document.cookie = "<name>=<value>; path=/; max-age=2592000; SameSite=Lax".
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
