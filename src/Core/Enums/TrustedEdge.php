<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

use InvalidArgumentException;

/**
 * An edge network the site sits behind, for reading the real client IP
 * (VisitorFactory::forEdge()): its published ranges (EdgeRanges) are the
 * trusted proxies, and its header carries the client's address.
 *
 * - Cloudflare sends CF-Connecting-IP
 *   (https://developers.cloudflare.com/fundamentals/reference/http-headers/).
 * - Amazon CloudFront appends the viewer to X-Forwarded-For; an
 *   Application Load Balancer behind it appends CloudFront's address, so
 *   add the load balancer's subnet to the proxies
 *   (https://docs.aws.amazon.com/AmazonCloudFront/latest/DeveloperGuide/RequestAndResponseBehaviorCustomOrigin.html).
 * - Google's external Application Load Balancer appends
 *   "client, load balancer" to X-Forwarded-For, so one entry after the
 *   client is skipped
 *   (https://docs.cloud.google.com/load-balancing/docs/https).
 * - Azure Front Door sends X-Azure-SocketIP, the address that connected
 *   to it, which its SocketAddr WAF rules compare too; X-Azure-ClientIP
 *   can be written by the client
 *   (https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol).
 */
enum TrustedEdge: string
{
    case Cloudflare = 'cloudflare';
    case Aws = 'aws';
    case Google = 'google';
    case Azure = 'azure';

    /**
     * The edge named $name, case-insensitive; "gcp" is Google.
     *
     * @throws InvalidArgumentException for any other name.
     */
    public static function fromName(string $name): self
    {
        $name = strtolower(trim($name));

        return self::tryFrom($name === 'gcp' ? 'google' : $name)
            ?? throw new InvalidArgumentException(sprintf(
                'The trusted proxy preset must be cloudflare, aws, google (or gcp) or azure, "%s" given.', $name,
            ));
    }

    /**
     * The header that carries the client's address.
     */
    public function header(): string
    {
        return match ($this) {
            self::Cloudflare => 'CF-Connecting-IP',
            self::Azure => 'X-Azure-SocketIP',
            self::Aws, self::Google => 'X-Forwarded-For',
        };
    }

    /**
     * Entries the edge appends to X-Forwarded-For after the client's
     * address: Google's load balancer adds its own.
     */
    public function trailingHops(): int
    {
        return $this === self::Google ? 1 : 0;
    }

    /**
     * The network's name, for messages.
     */
    public function label(): string
    {
        return match ($this) {
            self::Cloudflare => 'Cloudflare',
            self::Aws => 'Amazon CloudFront',
            self::Google => 'Google Cloud Load Balancing',
            self::Azure => 'Azure Front Door',
        };
    }
}
