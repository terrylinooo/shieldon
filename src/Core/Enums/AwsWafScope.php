<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * Where an AWS WAF IP set lives: with the regional resources (an
 * Application Load Balancer, an API Gateway, ...) or with CloudFront,
 * whose IP sets are always reached in us-east-1
 * (https://docs.aws.amazon.com/waf/latest/APIReference/API_GetIPSet.html).
 */
enum AwsWafScope: string
{
    case Regional = 'REGIONAL';

    case CloudFront = 'CLOUDFRONT';
}
