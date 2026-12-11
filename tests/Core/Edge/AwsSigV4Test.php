<?php

declare(strict_types=1);

use Shieldon\Core\Edge\AwsSigV4;
use Shieldon\Core\Edge\InvalidEdgeSetting;

/*
 * The Signature Version 4 test suite AWS publishes, as kept in
 * https://github.com/awslabs/aws-c-auth/tree/main/tests/aws-signing-test-suite/v4
 * (get-vanilla, post-vanilla, get-vanilla-query-order-key-case,
 * post-header-key-sort, get-vanilla-with-session-token and
 * post-x-www-form-urlencoded): the credentials, Region, service and time
 * of every case, its request, and the canonical request and signature it
 * expects.
 */

const SIGV4_KEY = 'AKIDEXAMPLE';
const SIGV4_SECRET = 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY';
const SIGV4_TIME = '2015-08-30T12:36:00Z';

function sigv4(?string $token = null): AwsSigV4
{
    return new AwsSigV4(SIGV4_KEY, SIGV4_SECRET, 'us-east-1', 'service', $token);
}

it('signs the AWS test suite requests', function (string $method, string $url, array $headers, string $body, ?string $token, string $canonical, string $signedHeaders, string $signature) {
    $signed = sigv4($token)->sign($method, $url, $headers, $body, new DateTimeImmutable(SIGV4_TIME));

    expect(AwsSigV4::canonicalRequest($method, $url, array_diff_key($signed, ['Authorization' => true]), $body))->toBe([$canonical, $signedHeaders])
        ->and($signed['X-Amz-Date'])->toBe('20150830T123600Z')
        ->and($signed['Authorization'])->toBe(sprintf(
            'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/service/aws4_request, SignedHeaders=%s, Signature=%s',
            $signedHeaders,
            $signature,
        ));
})->with([
    'get-vanilla' => [
        'GET', 'https://example.amazonaws.com/', [], '', null,
        "GET\n/\n\nhost:example.amazonaws.com\nx-amz-date:20150830T123600Z\n\nhost;x-amz-date\ne3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
        'host;x-amz-date',
        '5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31',
    ],
    'post-vanilla' => [
        'POST', 'https://example.amazonaws.com/', [], '', null,
        "POST\n/\n\nhost:example.amazonaws.com\nx-amz-date:20150830T123600Z\n\nhost;x-amz-date\ne3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
        'host;x-amz-date',
        '5da7c1a2acd57cee7505fc6676e4e544621c30862966e37dddb68e92efbe5d6b',
    ],
    'get-vanilla-query-order-key-case' => [
        'GET', 'https://example.amazonaws.com/?Param2=value2&Param1=value1', [], '', null,
        "GET\n/\nParam1=value1&Param2=value2\nhost:example.amazonaws.com\nx-amz-date:20150830T123600Z\n\nhost;x-amz-date\ne3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
        'host;x-amz-date',
        'b97d918cfa904a5beff61c982a1b6f458b799221646efd99d3219ec94cdf2500',
    ],
    'post-header-key-sort' => [
        'POST', 'https://example.amazonaws.com/', ['My-Header1' => 'value1'], '', null,
        "POST\n/\n\nhost:example.amazonaws.com\nmy-header1:value1\nx-amz-date:20150830T123600Z\n\nhost;my-header1;x-amz-date\ne3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
        'host;my-header1;x-amz-date',
        'c5410059b04c1ee005303aed430f6e6645f61f4dc9e1461ec8f8916fdf18852c',
    ],
    'get-vanilla-with-session-token' => [
        'GET', 'https://example.amazonaws.com/', [], '', '6e86291e8372ff2a2260956d9b8aae1d763fbf315fa00fa31553b73ebf194267',
        "GET\n/\n\nhost:example.amazonaws.com\nx-amz-date:20150830T123600Z\nx-amz-security-token:6e86291e8372ff2a2260956d9b8aae1d763fbf315fa00fa31553b73ebf194267\n\nhost;x-amz-date;x-amz-security-token\ne3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855",
        'host;x-amz-date;x-amz-security-token',
        '07ec1639c89043aa0e3e2de82b96708f198cceab042d4a97044c66dd9f74e7f8',
    ],
    // The suite signs the body's hash as a header in this case.
    'post-x-www-form-urlencoded' => [
        'POST', 'https://example.amazonaws.com/', [
            'Content-Type' => 'application/x-www-form-urlencoded',
            'Content-Length' => '13',
            'X-Amz-Content-Sha256' => '9095672bbd1f56dfc5b65f3e153adc8731a4a654192329106275f4c7b24d0b6e',
        ], 'Param1=value1', null,
        "POST\n/\n\ncontent-length:13\ncontent-type:application/x-www-form-urlencoded\nhost:example.amazonaws.com\nx-amz-content-sha256:9095672bbd1f56dfc5b65f3e153adc8731a4a654192329106275f4c7b24d0b6e\nx-amz-date:20150830T123600Z\n\ncontent-length;content-type;host;x-amz-content-sha256;x-amz-date\n9095672bbd1f56dfc5b65f3e153adc8731a4a654192329106275f4c7b24d0b6e",
        'content-length;content-type;host;x-amz-content-sha256;x-amz-date',
        'd3875051da38690788ef43de4db0d8f280229d82040bfac253562e56c3f20e0b',
    ],
]);

it('signs in UTC whatever the time zone of the clock', function () {
    $taipei = new DateTimeImmutable('2015-08-30 20:36:00', new DateTimeZone('Asia/Taipei'));

    expect(sigv4()->sign('GET', 'https://example.amazonaws.com/', [], '', $taipei)['Authorization'])
        ->toEndWith('Signature=5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31');
});

it('builds the canonical form of paths, queries, ports and header values', function () {
    [$canonical] = AwsSigV4::canonicalRequest('get', 'https://Example.com:8443/a b/%20c?b=2&a=x y&a=1&flag', ['X-Spaced' => '  one   two  '], '');

    expect(explode("\n", $canonical))->toBe([
        'GET',
        '/a%20b/%2520c',
        'a=1&a=x%20y&b=2&flag=',
        'host:example.com:8443',
        'x-spaced:one two',
        '',
        'host;x-spaced',
        'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855',
    ]);

    [$bare] = AwsSigV4::canonicalRequest('GET', 'http:///example.com', [], '');

    expect(explode("\n", $bare))->toBe(['GET', '/', '', '', '', 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855']);
});

it('refuses malformed credentials without quoting a secret', function (array $args, ?string $key) {
    try {
        new AwsSigV4(...$args);
    } catch (InvalidEdgeSetting $e) {
        expect($e->key)->toBe($key)->and($e->getMessage())->not->toContain('se cret');

        return;
    }

    throw new LogicException('Not refused.');
})->with([
    'access key' => [['AKID-1', SIGV4_SECRET, 'us-east-1', 'wafv2'], 'aws_access_key_id'],
    'secret with a space' => [[SIGV4_KEY, 'se cret', 'us-east-1', 'wafv2'], 'aws_secret_access_key'],
    'session token with a space' => [[SIGV4_KEY, SIGV4_SECRET, 'us-east-1', 'wafv2', 'se cret'], 'aws_session_token'],
    'region' => [[SIGV4_KEY, SIGV4_SECRET, 'US East', 'wafv2'], 'aws_region'],
    'service' => [[SIGV4_KEY, SIGV4_SECRET, 'us-east-1', 'WAF v2'], null],
]);

it('keeps the secret key and session token out of var_dump() and serialize()', function () {
    $signer = sigv4('session-token-value');

    ob_start();
    var_dump($signer);
    $dump = (string) ob_get_clean();

    expect($dump)->not->toContain(SIGV4_SECRET)->not->toContain('session-token-value')->toContain('[redacted]')
        ->and(fn () => serialize($signer))->toThrow(LogicException::class);
});
