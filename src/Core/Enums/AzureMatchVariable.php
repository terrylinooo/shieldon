<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * Which client address a Front Door WAF rule compares
 * (https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction):
 * SocketAddr, the address that connected to Front Door (passed on as
 * X-Azure-SocketIP and appended as the rightmost X-Forwarded-For entry),
 * or RemoteAddr, the original client address (X-Azure-ClientIP, taken
 * from X-Forwarded-For), which the client can write
 * (https://learn.microsoft.com/en-us/azure/frontdoor/front-door-http-headers-protocol).
 * It must agree with the header Shieldon reads the client IP from.
 * Application Gateway rules have RemoteAddr only, the address of the
 * connection.
 */
enum AzureMatchVariable: string
{
    case SocketAddr = 'SocketAddr';

    case RemoteAddr = 'RemoteAddr';
}
