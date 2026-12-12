<?php

declare(strict_types=1);

namespace Shieldon\Core\Honeypot;

use Closure;
use DateTimeImmutable;
use InvalidArgumentException;
use Random\Randomizer;
use RuntimeException;

/**
 * Makes decoy URLs that look like the endpoints a scanner hopes to find
 * in a site's scripts: payments, orders, users, wallets, invoices.
 *
 * Each keyword ("paypal", "invoice") has templates of real-looking
 * paths; a keyword without any gets general ones built around it. Every
 * template holds a random id or hexadecimal token, and the prefix and
 * API version are picked at random too, so each site's set is its own
 * and a scanner cannot keep a list of Shieldon's decoys to skip:
 *
 *     /api/v2/payments/apple-pay/validate-merchant/7f3a9c2e
 *     /checkout/paypal/capture/b81d04f6a2
 *     /internal/invoices/export/3e9a1c77
 *     /api/users/482107/payment-methods
 *
 * The paths are in lower case, and $allowed refuses any path the app
 * already uses (its routes, the panel), which is then made again.
 */
final readonly class TrapGenerator
{
    public const MAX_COUNT = 100;

    /**
     * The keywords used when none are given.
     */
    public const KEYWORDS = [
        'payment', 'order', 'user', 'apple-pay', 'paypal', 'google-pay', 'invoice', 'checkout',
        'refund', 'wallet', 'billing', 'card', 'subscription', 'payout', 'account', 'admin',
    ];

    /**
     * Templates by keyword. "{p}" is an API prefix ("/api/v2", "/v1",
     * "/internal/api"...), "{hex}" a token of 6 to 10 hexadecimal digits,
     * "{id}" a number of 5 to 7 digits and "{k}" the keyword itself.
     * Each holds "{hex}" or "{id}", so no two sites share a path.
     */
    private const TEMPLATES = [
        'payment' => ['{p}/payments/{hex}/capture', '{p}/payments/intents/{hex}/confirm', '{p}/payment-methods/{id}/verify', '{p}/payments/{id}/refunds'],
        'order' => ['{p}/orders/{id}/refund', '{p}/orders/{hex}/fulfillment', '{p}/orders/export/{hex}', '{p}/orders/{id}/cancel'],
        'user' => ['{p}/users/{id}/payment-methods', '{p}/users/{id}/sessions/revoke', '{p}/users/{hex}/impersonate', '{p}/users/{id}/api-tokens'],
        'apple-pay' => ['{p}/payments/apple-pay/validate-merchant/{hex}', '/checkout/apple-pay/session/{hex}', '{p}/wallets/apple-pay/{id}/merchant-session'],
        'paypal' => ['/checkout/paypal/capture/{hex}', '{p}/paypal/orders/{hex}/authorize', '{p}/payments/paypal/webhook/{hex}', '/paypal/ipn/{hex}'],
        'google-pay' => ['{p}/payments/google-pay/{hex}/token', '/checkout/google-pay/payment-data/{hex}', '{p}/wallets/google-pay/{id}/session'],
        'invoice' => ['/internal/invoices/export/{hex}', '{p}/invoices/{id}/pdf', '{p}/invoices/{hex}/mark-paid', '{p}/billing/invoices/{id}/void'],
        'checkout' => ['/checkout/{hex}/complete', '{p}/checkout/sessions/{hex}', '{p}/cart/{hex}/checkout'],
        'refund' => ['{p}/refunds/{id}/approve', '/internal/refunds/{hex}/process', '{p}/orders/{id}/refunds/{hex}'],
        'wallet' => ['{p}/wallet/{id}/withdraw', '{p}/wallets/{hex}/balance', '{p}/wallet/transfer/{hex}'],
        'billing' => ['{p}/billing/{hex}/portal', '{p}/billing/accounts/{id}/charge', '/internal/billing/reconcile/{hex}'],
        'card' => ['{p}/cards/{id}/tokenize', '{p}/cards/{hex}/reveal', '{p}/payment-cards/{id}/cvc-check'],
        'subscription' => ['{p}/subscriptions/{id}/cancel', '{p}/subscriptions/{hex}/upgrade', '{p}/subscriptions/{id}/invoices/{hex}'],
        'payout' => ['{p}/payouts/{hex}/release', '/internal/payouts/{id}/batch', '{p}/payouts/{id}/bank-account'],
        'account' => ['{p}/accounts/{id}/close', '{p}/account/{hex}/recovery-codes', '{p}/accounts/{id}/transfer-ownership'],
        'admin' => ['/internal/admin/users/{id}/export', '/_internal/admin/{hex}/audit', '{p}/admin/feature-flags/{hex}', '/internal/staff/{hex}/impersonate'],
    ];

    /** For a keyword without templates of its own. */
    private const GENERAL = ['{p}/{k}/{id}/export', '{p}/{k}/{hex}/sync', '/internal/{k}/{id}/{hex}', '{p}/{k}/{hex}/confirm'];

    private const PREFIXES = ['/api', '/api/{v}', '/api/{v}', '/api/{v}', '/{v}', '/rest/{v}', '/internal/api', '/api/internal'];

    private const VERSIONS = ['v1', 'v1', 'v2', 'v2', 'v3'];

    /**
     * Segments of a path that say nothing about what it does, left out
     * of its name.
     */
    private const PLAIN = ['api', 'rest', 'internal', '_internal', 'v1', 'v2', 'v3'];

    private const HEX = '0123456789abcdef';

    /** How many paths may be refused per trap before giving up. */
    private const TRIES = 50;

    public function __construct(private Randomizer $random = new Randomizer) {}

    /**
     * @param  list<string>  $keywords  Lower case letters, digits and "-"; empty for KEYWORDS.
     * @param  (Closure(string): bool)|null  $allowed  Whether a path may be used; null allows every path.
     *
     * @throws InvalidArgumentException when the count is not between 1 and MAX_COUNT or a keyword does not fit.
     * @throws RuntimeException when $allowed refuses too many paths in a row.
     */
    public function generate(int $count, array $keywords = [], ?Closure $allowed = null, ?DateTimeImmutable $now = null): TrapSet
    {
        if ($count < 1 || $count > self::MAX_COUNT) {
            throw new InvalidArgumentException(sprintf('Make between 1 and %d traps, %d asked.', self::MAX_COUNT, $count));
        }

        $keywords = array_values(array_unique($keywords === [] ? self::KEYWORDS : $keywords));

        foreach ($keywords as $keyword) {
            if (preg_match(Trap::FAMILY, $keyword) !== 1) {
                throw new InvalidArgumentException(sprintf('"%s" is not a keyword: use lower case letters, digits and "-", 32 at most.', $keyword));
            }
        }

        // Spread over the keywords, in a random order, so a short set does
        // not always start with the same ones.
        $keywords = $this->random->shuffleArray($keywords);
        $traps = [];
        $refused = 0;

        while (count($traps) < $count) {
            $keyword = $keywords[count($traps) % count($keywords)];
            [$path, $name] = $this->path($keyword);

            if (isset($traps[$path]) || ($allowed !== null && ! $allowed($path))) {
                if (++$refused > self::TRIES * $count) {
                    throw new RuntimeException(sprintf('Gave up after %d paths were taken or refused; make fewer traps or give other keywords.', $refused));
                }

                continue;
            }

            $traps[$path] = new Trap($path, $keyword, $name);
        }

        return new TrapSet(array_values($traps), $now ?? new DateTimeImmutable);
    }

    /**
     * A path for $keyword and its name.
     *
     * @return array{string, string}
     */
    private function path(string $keyword): array
    {
        $templates = self::TEMPLATES[$keyword] ?? self::GENERAL;
        $template = str_replace('{k}', $keyword, $templates[$this->random->getInt(0, count($templates) - 1)]);
        $prefix = self::PREFIXES[$this->random->getInt(0, count(self::PREFIXES) - 1)];

        $path = (string) preg_replace_callback('/\{(p|v|hex|id)\}/', fn (array $match): string => match ($match[1]) {
            'p' => str_replace('{v}', $this->version(), $prefix),
            'v' => $this->version(),
            'hex' => $this->hex($this->random->getInt(6, 10)),
            default => (string) $this->random->getInt(10_000, 9_999_999),
        }, $template);

        return [$path, self::nameOf($template)];
    }

    /**
     * A camelCase JavaScript name made of what a template says the path
     * does: "{p}/payments/apple-pay/validate-merchant/{hex}" is
     * "paymentsApplePayValidateMerchant". The prefix, ids and tokens are
     * left out, so two traps may share a name; the build tells them
     * apart.
     */
    private static function nameOf(string $template): string
    {
        $words = [];

        foreach (explode('/', $template) as $segment) {
            if ($segment === '' || str_starts_with($segment, '{') || in_array($segment, self::PLAIN, true)) {
                continue;
            }

            foreach (preg_split('/[^a-z0-9]+/', $segment, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
                $words[] = $words === [] ? $word : ucfirst($word);
            }
        }

        $name = implode('', $words);

        return $name === '' || ctype_digit($name[0]) ? 'endpoint'.ucfirst($name) : $name;
    }

    private function hex(int $length): string
    {
        $hex = '';

        for ($i = 0; $i < $length; $i++) {
            $hex .= self::HEX[$this->random->getInt(0, 15)];
        }

        return $hex;
    }

    private function version(): string
    {
        return self::VERSIONS[$this->random->getInt(0, count(self::VERSIONS) - 1)];
    }
}
