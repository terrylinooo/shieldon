<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use OpenSSLAsymmetricKey;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\EdgeResponse;

/**
 * Google's OAuth token endpoint for service accounts and the parts of
 * the Network Security API that GoogleAddressGroups uses, in memory,
 * shaped as the documentation shows them
 * (https://developers.google.com/identity/protocols/oauth2/service-account#httprest,
 * https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups).
 *
 * The token endpoint checks the JWT's signature with the account's
 * public key and its claims. Items keep their order; each operation
 * answers "not done" $pendingPolls times, then done, with $failWith as
 * its error.
 */
final class FakeGoogleCloud implements EdgeHttp
{
    public const EMAIL = 'shieldon@acme-prod.iam.gserviceaccount.com';

    public const PROJECT = 'acme-prod';

    public const TOKEN = 'ya29.c.b0Aaekm1-access-token';

    /** @var array<string, array{type: string, items: list<string>, capacity: int}> Keyed by group name. */
    public array $groups = [
        'shieldon-v4' => ['type' => 'IPV4', 'items' => [], 'capacity' => 10_000],
        'shieldon-v6' => ['type' => 'IPV6', 'items' => [], 'capacity' => 10_000],
    ];

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    public array $requests = [];

    /** @var list<array<string, mixed>> The claims of every JWT exchanged. */
    public array $assertions = [];

    public int $pendingPolls = 1;

    public ?string $failWith = null;

    public int $expiresIn = 3599;

    /** @var array<string, int> */
    private array $operations = [];

    private static ?OpenSSLAsymmetricKey $key = null;

    /**
     * The service account's JSON key, with a private key made once per run.
     */
    public static function serviceAccountKey(?string $project = self::PROJECT): string
    {
        $pem = '';
        openssl_pkey_export(self::key(), $pem);

        return (string) json_encode(array_filter([
            'type' => 'service_account',
            'project_id' => $project,
            'private_key_id' => 'abc123',
            'private_key' => $pem,
            'client_email' => self::EMAIL,
            'client_id' => '1234567890',
            'token_uri' => 'https://evil.example/token',
        ]));
    }

    /**
     * @return list<string> "METHOD path" of every request but the sign-ins.
     */
    public function calls(): array
    {
        return array_values(array_map(
            static fn (array $r): string => $r['method'].' '.substr((string) parse_url($r['url'], PHP_URL_PATH), strlen('/v1/')),
            array_filter($this->requests, static fn (array $r): bool => str_starts_with($r['url'], 'https://networksecurity.googleapis.com/')),
        ));
    }

    public function signIns(): int
    {
        return count($this->assertions);
    }

    public function send(string $provider, string $method, string $url, array $headers = [], string $body = ''): EdgeResponse
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        if ($url === 'https://oauth2.googleapis.com/token') {
            return $this->token($body);
        }

        if (($headers['Authorization'] ?? '') !== 'Bearer '.self::TOKEN) {
            return self::error(401, 'UNAUTHENTICATED', 'Request had invalid authentication credentials.');
        }

        $path = substr((string) parse_url($url, PHP_URL_PATH), strlen('/v1/'));
        $prefix = 'projects/'.self::PROJECT.'/locations/global/';

        if (preg_match('#^'.$prefix.'addressGroups/([^/:]+)(:\w+)?$#', $path, $m) === 1) {
            if (! isset($this->groups[$m[1]])) {
                return self::error(404, 'NOT_FOUND', 'Resource \''.$path.'\' was not found');
            }

            return match ([$method, $m[2] ?? '']) {
                ['GET', ''] => $this->group($m[1]),
                ['POST', ':addItems'] => $this->change($m[1], $body, true),
                ['POST', ':removeItems'] => $this->change($m[1], $body, false),
                default => self::error(404, 'NOT_FOUND', 'no such method'),
            };
        }

        if ($method === 'GET' && preg_match('#^'.$prefix.'operations/(.+)$#', $path, $m) === 1) {
            return $this->operation($path);
        }

        return self::error(404, 'NOT_FOUND', 'no such path');
    }

    private function token(string $body): EdgeResponse
    {
        parse_str($body, $form);
        $jwt = explode('.', (string) ($form['assertion'] ?? ''));

        if (($form['grant_type'] ?? null) !== 'urn:ietf:params:oauth:grant-type:jwt-bearer' || count($jwt) !== 3) {
            return new EdgeResponse(400, '{"error": "invalid_grant", "error_description": "Invalid grant"}');
        }

        $decode = static fn (string $part): string => (string) base64_decode(strtr($part, '-_', '+/'), true);
        $details = openssl_pkey_get_details(self::key());
        $valid = openssl_verify($jwt[0].'.'.$jwt[1], $decode($jwt[2]), is_array($details) ? $details['key'] : '', OPENSSL_ALGO_SHA256) === 1;
        $header = (array) json_decode($decode($jwt[0]), true);
        $claims = (array) json_decode($decode($jwt[1]), true);

        if (! $valid || $header !== ['alg' => 'RS256', 'typ' => 'JWT']) {
            return new EdgeResponse(400, '{"error": "invalid_grant", "error_description": "Invalid JWT Signature."}');
        }

        $this->assertions[] = $claims;

        return new EdgeResponse(200, (string) json_encode(['access_token' => self::TOKEN, 'expires_in' => $this->expiresIn, 'token_type' => 'Bearer']));
    }

    private function group(string $name): EdgeResponse
    {
        $group = $this->groups[$name];
        $json = [
            'name' => 'projects/'.self::PROJECT.'/locations/global/addressGroups/'.$name,
            'createTime' => '2026-12-01T00:00:00.000000Z',
            'updateTime' => '2026-12-01T00:00:00.000000Z',
            'type' => $group['type'],
            'capacity' => $group['capacity'],
            'purpose' => ['CLOUD_ARMOR'],
            'selfLink' => 'https://networksecurity.googleapis.com/v1/projects/'.self::PROJECT.'/locations/global/addressGroups/'.$name,
        ];

        if ($group['items'] !== []) {
            $json['items'] = $group['items'];
        }

        return new EdgeResponse(200, (string) json_encode($json));
    }

    private function change(string $name, string $body, bool $add): EdgeResponse
    {
        $items = (array) (json_decode($body, true)['items'] ?? []);

        foreach ($items as $item) {
            if ($add) {
                $this->groups[$name]['items'][] = $item;
            } else {
                $this->groups[$name]['items'] = array_values(array_diff($this->groups[$name]['items'], [$item]));
            }
        }

        $operation = 'projects/'.self::PROJECT.'/locations/global/operations/operation-'.(count($this->operations) + 1);
        $this->operations[$operation] = $this->pendingPolls;

        return $this->operationAnswer($operation);
    }

    private function operation(string $name): EdgeResponse
    {
        if (! isset($this->operations[$name])) {
            return self::error(404, 'NOT_FOUND', 'operation not found');
        }

        $this->operations[$name]--;

        return $this->operationAnswer($name);
    }

    private function operationAnswer(string $name): EdgeResponse
    {
        $json = [
            'name' => $name,
            'metadata' => ['@type' => 'type.googleapis.com/google.cloud.common.OperationMetadata', 'verb' => 'update'],
        ];

        if ($this->operations[$name] <= 0) {
            $json['done'] = true;
            $json += $this->failWith === null
                ? ['response' => ['@type' => 'type.googleapis.com/google.cloud.networksecurity.v1.AddressGroup']]
                : ['error' => ['code' => 9, 'message' => $this->failWith]];
        }

        return new EdgeResponse(200, (string) json_encode($json));
    }

    public static function error(int $status, string $code, string $message): EdgeResponse
    {
        return new EdgeResponse($status, (string) json_encode(['error' => ['code' => $status, 'message' => $message, 'status' => $code]]));
    }

    private static function key(): OpenSSLAsymmetricKey
    {
        return self::$key ??= openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]) ?: throw new \RuntimeException('openssl could not make a key');
    }
}
