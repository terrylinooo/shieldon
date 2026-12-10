<?php

declare(strict_types=1);

use Shieldon\Core\Net\Hostname;

it('matches a domain and its subdomains only', function (string $hostname, string $domain, bool $expected) {
    expect(Hostname::isWithin($hostname, $domain))->toBe($expected);
})->with([
    'subdomain' => ['crawl-66-249-66-1.googlebot.com', 'googlebot.com', true],
    'leading dot in domain' => ['crawl.googlebot.com', '.googlebot.com', true],
    'the domain itself' => ['googlebot.com', 'googlebot.com', true],
    'case and trailing dot' => ['Crawl.GoogleBot.COM.', 'googlebot.com', true],
    'look-alike suffix' => ['evilgooglebot.com', 'googlebot.com', false],
    'domain as a label inside' => ['googlebot.com.evil.example', 'googlebot.com', false],
    'empty hostname' => ['', 'googlebot.com', false],
    'empty domain' => ['googlebot.com', '.', false],
]);
