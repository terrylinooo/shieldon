<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

use InvalidArgumentException;

/**
 * An immutable snapshot of the request the firewall inspects.
 *
 * Platform adapters build it: the Laravel layer from an Illuminate request,
 * a WordPress plugin from $_SERVER. The core never reads superglobals.
 */
final readonly class Visitor
{
    /**
     * @var array<string, string> Header values keyed by lower-cased name.
     */
    public array $headers;

    /**
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public string $ip,
        public string $userAgent = '',
        array $headers = [],
        public ?string $sessionId = null,
        public string $method = 'GET',
        public string $path = '/',
    ) {
        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            throw new InvalidArgumentException(sprintf('"%s" is not a valid IP address.', $ip));
        }

        $this->headers = array_change_key_case($headers, CASE_LOWER);
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
