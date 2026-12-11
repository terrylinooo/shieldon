<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * Which Azure WAF policy the edge driver keeps its rules in: a Front
 * Door policy (Microsoft.Network/FrontDoorWebApplicationFirewallPolicies)
 * or an Application Gateway policy
 * (Microsoft.Network/ApplicationGatewayWebApplicationFirewallPolicies).
 */
enum AzureWafPolicyType: string
{
    case FrontDoor = 'front_door';

    case ApplicationGateway = 'application_gateway';
}
