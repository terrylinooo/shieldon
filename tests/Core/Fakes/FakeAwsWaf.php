<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Closure;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\EdgeResponse;

/**
 * The GetIPSet and UpdateIPSet actions of AWS WAF (WAFV2), kept in
 * memory, with requests and answers shaped as the API reference
 * documents them (https://docs.aws.amazon.com/waf/latest/APIReference/API_GetIPSet.html,
 * .../API_UpdateIPSet.html): JSON 1.1 bodies, the action in
 * X-Amz-Target, errors as {"__type", "message"} with HTTP 400.
 *
 * UpdateIPSet checks the lock token and, as AWS does, replaces the
 * description too, clearing it when none is sent. $beforeUpdate runs
 * before each update is judged, to stand for another client's change;
 * $throttle answers that many updates with ThrottlingException.
 */
final class FakeAwsWaf implements EdgeHttp
{
    public const KEY = 'AKIAIOSFODNN7EXAMPLE';

    public const SECRET = 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY';

    public const V4_ID = 'a1b2c3d4-5678-90ab-cdef-000000000004';

    public const V6_ID = 'a1b2c3d4-5678-90ab-cdef-000000000006';

    /** @var array<string, array{Name: string, Id: string, IPAddressVersion: string, Addresses: list<string>, Description?: string, LockToken: string}> Keyed by id. */
    public array $sets = [];

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    public array $requests = [];

    public ?Closure $beforeUpdate = null;

    public int $throttle = 0;

    private int $tokens = 0;

    public function __construct(public string $scope = 'REGIONAL', public string $region = 'us-east-1')
    {
        $this->sets[self::V4_ID] = ['Name' => 'shieldon-v4', 'Id' => self::V4_ID, 'IPAddressVersion' => 'IPV4', 'Addresses' => [], 'Description' => 'Shieldon bans', 'LockToken' => $this->token()];
        $this->sets[self::V6_ID] = ['Name' => 'shieldon-v6', 'Id' => self::V6_ID, 'IPAddressVersion' => 'IPV6', 'Addresses' => [], 'LockToken' => $this->token()];
    }

    /**
     * @return list<string> The X-Amz-Target of every request.
     */
    public function actions(): array
    {
        return array_map(static fn (array $r): string => $r['headers']['X-Amz-Target'] ?? '', $this->requests);
    }

    public function send(string $provider, string $method, string $url, array $headers = [], string $body = ''): EdgeResponse
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        if ($method !== 'POST' || $url !== 'https://wafv2.'.$this->region.'.amazonaws.com/' || ($headers['Content-Type'] ?? '') !== 'application/x-amz-json-1.1') {
            return self::error(404, 'UnknownOperationException', '');
        }

        $credential = 'AWS4-HMAC-SHA256 Credential='.self::KEY.'/'.substr($headers['X-Amz-Date'] ?? '', 0, 8).'/'.$this->region.'/wafv2/aws4_request, ';

        if (! str_starts_with($headers['Authorization'] ?? '', $credential)) {
            return self::error(400, 'IncompleteSignatureException', 'The request signature does not conform to AWS standards.');
        }

        $input = (array) json_decode($body, true);
        $set = $this->sets[$input['Id'] ?? ''] ?? null;

        if ($set === null || ($input['Name'] ?? null) !== $set['Name'] || ($input['Scope'] ?? null) !== $this->scope) {
            return self::error(400, 'WAFNonexistentItemException', 'AWS WAF couldn’t perform the operation because your resource doesn’t exist.');
        }

        return match ($headers['X-Amz-Target'] ?? '') {
            'AWSWAF_20190729.GetIPSet' => $this->get($set),
            'AWSWAF_20190729.UpdateIPSet' => $this->update($set['Id'], $input),
            default => self::error(400, 'UnknownOperationException', ''),
        };
    }

    /**
     * @param  array<string, mixed>  $set
     */
    private function get(array $set): EdgeResponse
    {
        $token = $set['LockToken'];
        unset($set['LockToken']);
        $set['ARN'] = 'arn:aws:wafv2:'.$this->region.':123456789012:regional/ipset/'.$set['Name'].'/'.$set['Id'];

        return new EdgeResponse(200, (string) json_encode(['IPSet' => $set, 'LockToken' => $token]), ['content-type' => 'application/x-amz-json-1.1']);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function update(string $id, array $input): EdgeResponse
    {
        if ($this->beforeUpdate !== null) {
            ($this->beforeUpdate)($this);
        }

        if ($this->throttle > 0) {
            $this->throttle--;

            return self::error(400, 'ThrottlingException', 'Rate exceeded');
        }

        if (($input['LockToken'] ?? null) !== $this->sets[$id]['LockToken']) {
            return self::error(400, 'WAFOptimisticLockException', 'AWS WAF couldn’t save your changes because someone changed the resource after you started to edit it. Reapply your changes.');
        }

        $this->sets[$id]['Addresses'] = $input['Addresses'];
        unset($this->sets[$id]['Description']);

        if (isset($input['Description'])) {
            $this->sets[$id]['Description'] = $input['Description'];
        }

        $this->sets[$id]['LockToken'] = $this->token();

        return new EdgeResponse(200, (string) json_encode(['NextLockToken' => $this->sets[$id]['LockToken']]));
    }

    public function token(): string
    {
        $n = ++$this->tokens;

        return sprintf('%08x-0000-4000-8000-%012x', $n, $n);
    }

    public static function error(int $status, string $type, string $message): EdgeResponse
    {
        return new EdgeResponse($status, (string) json_encode(['__type' => 'com.amazonaws.wafv2#'.$type, 'message' => $message]), ['x-amzn-errortype' => $type.':http://internal.amazon.com/coral/com.amazonaws.wafv2/']);
    }
}
