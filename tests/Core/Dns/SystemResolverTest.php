<?php

declare(strict_types=1);

use Shieldon\Core\Dns\SystemResolver;

it('returns nothing for input that is not an address or hostname, without a lookup', function () {
    $resolver = new SystemResolver;

    expect($resolver->hostname('not-an-ip'))->toBeNull()
        ->and($resolver->hostname(''))->toBeNull()
        ->and($resolver->hostname('192.0.2.1/24'))->toBeNull()
        ->and($resolver->addresses(''))->toBe([])
        ->and($resolver->addresses('192.0.2.1'))->toBe([])
        ->and($resolver->addresses('2001:db8::1'))->toBe([])
        ->and($resolver->addresses('bad host name'))->toBe([])
        ->and($resolver->addresses('-leading-dash.example.com'))->toBe([]);
});

it('normalizes the hostname a PTR lookup finds', function () {
    $asked = [];
    $resolver = new SystemResolver(reverse: function (string $ip) use (&$asked): string {
        $asked[] = $ip;

        return 'Crawl-66-249-66-1.GoogleBot.com.';
    });

    expect($resolver->hostname('66.249.66.1'))->toBe('crawl-66-249-66-1.googlebot.com')
        ->and($resolver->hostname('::FFFF:66.249.66.1'))->toBe('crawl-66-249-66-1.googlebot.com')
        ->and($resolver->hostname('2001:DB8:0::1'))->toBe('crawl-66-249-66-1.googlebot.com')
        ->and($asked)->toBe(['66.249.66.1', '66.249.66.1', '2001:db8::1']);
});

it('finds no hostname when the PTR lookup fails, echoes the address or answers garbage', function (string|false $answer) {
    $resolver = new SystemResolver(reverse: fn (string $ip): string|false => $answer === 'echo' ? $ip : $answer);

    expect($resolver->hostname('192.0.2.1'))->toBeNull();
})->with([
    'failed' => [false],
    'no PTR record' => ['echo'],
    'an address' => ['198.51.100.7'],
    'not a hostname' => ['bad host name'],
    'empty' => [''],
]);

it('keeps the valid, distinct addresses of the A and AAAA records', function () {
    $asked = [];
    $resolver = new SystemResolver(forward: function (string $hostname) use (&$asked): array {
        $asked[] = $hostname;

        return [
            ['host' => 'host.example.com', 'type' => 'A', 'ip' => '192.0.2.1'],
            ['host' => 'host.example.com', 'type' => 'A', 'ip' => '192.0.2.1'],
            ['host' => 'host.example.com', 'type' => 'AAAA', 'ipv6' => '2001:db8::1'],
            ['host' => 'host.example.com', 'type' => 'A', 'ip' => 'not-an-ip'],
            ['host' => 'host.example.com', 'type' => 'CNAME', 'target' => 'other.example.com'],
            'not a record',
        ];
    });

    expect($resolver->addresses('Host.Example.COM.'))->toBe(['192.0.2.1', '2001:db8::1'])
        ->and($asked)->toBe(['host.example.com']);
});

it('finds no addresses when the forward lookup fails', function () {
    $resolver = new SystemResolver(forward: fn (string $hostname): false => false);

    expect($resolver->addresses('host.example.com'))->toBe([]);
});

it('keeps lookup warnings away from an error handler that throws, and restores it', function () {
    $warn = function (): false {
        trigger_error('DNS server failed', E_USER_WARNING);

        return false;
    };
    $resolver = new SystemResolver(reverse: $warn, forward: $warn);

    set_error_handler(static fn (int $level, string $message): never => throw new ErrorException($message, 0, $level));

    try {
        expect($resolver->hostname('192.0.2.1'))->toBeNull()
            ->and($resolver->addresses('host.example.com'))->toBe([])
            ->and(fn () => trigger_error('after the lookup', E_USER_WARNING))->toThrow(ErrorException::class, 'after the lookup');
    } finally {
        restore_error_handler();
    }
});
