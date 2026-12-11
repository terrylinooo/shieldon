<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * Which client address a Front Door WAF rule compares
 * (https://learn.microsoft.com/en-us/azure/web-application-firewall/afds/waf-front-door-configure-ip-restriction):
 * SocketAddr, the address that connected to Front Door, or RemoteAddr,
 * the original client address, usually from X-Forwarded-For, which the
 * client can write. Application Gateway rules have RemoteAddr only, the
 * address of the connection.
 */
enum AzureMatchVariable: string
{
    case SocketAddr = 'SocketAddr';

    case RemoteAddr = 'RemoteAddr';
}
