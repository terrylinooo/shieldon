<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Closure;
use InvalidArgumentException;
use SensitiveParameter;
use Shieldon\Core\Alerts\Secret;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Enums\AwsWafScope;
use Shieldon\Core\Enums\IpFamily;

/**
 * Two AWS WAF IP sets, one per address version (an IP set holds one),
 * each referenced by a Block rule of the web ACL, through the WAFV2 API
 * (https://docs.aws.amazon.com/waf/latest/APIReference/):
 *
 * - Read: GetIPSet, which returns the addresses and a LockToken.
 * - Change: UpdateIPSet, which replaces the whole address list and the
 *   description, and needs the LockToken of the last read; a stale token
 *   is refused with WAFOptimisticLockException
 *   (https://docs.aws.amazon.com/waf/latest/APIReference/API_UpdateIPSet.html).
 *   apply() therefore reads the set again, applies the batch to what it
 *   holds now (so a hand edit made meanwhile is kept, for the next run to
 *   judge), keeps its description, and sends the update with the fresh
 *   token; it reads and tries again on WAFOptimisticLockException, and
 *   waits and tries again on ThrottlingException, up to MAX_ATTEMPTS.
 *
 * Fixed quotas (https://docs.aws.amazon.com/waf/latest/developerguide/limits.html):
 * 10,000 addresses in CIDR notation per IP set; one call to an Update
 * action and five to a Get action per second per account and Region.
 * Every address is sent in CIDR notation ("192.0.2.44/32"); every range
 * but /0 is accepted.
 *
 * Requests are JSON 1.1 to https://wafv2.{region}.amazonaws.com/ (the
 * commercial and GovCloud Regions; China and isolated Regions are refused) with
 * X-Amz-Target "AWSWAF_20190729.{action}", signed with Signature Version
 * 4 for the service "wafv2" (AwsSigV4). The IAM identity needs
 * wafv2:GetIPSet and wafv2:UpdateIPSet on the two IP sets only. The
 * secret key and the session token are kept in Secrets and redacted from
 * every error.
 */
final readonly class AwsWafIpSets implements EdgeBlocklist
{
    public const PROVIDER = 'AWS WAF';

    public const TARGET_PREFIX = 'AWSWAF_20190729';

    /**
     * Addresses an IP set holds at most.
     */
    public const MAX_ADDRESSES = 10_000;

    /**
     * Tries of one update, the first included.
     */
    public const MAX_ATTEMPTS = 3;

    private AwsSigV4 $signer;

    private Secret $secretAccessKey;

    private ?Secret $sessionToken;

    /** @var array<string, array{Name: string, Id: string}> Keyed by IpFamily value. */
    private array $sets;

    /** @var Closure(int): void */
    private Closure $pause;

    /**
     * Give one IP set or both; bans of a version without a set are left
     * out as unsupported.
     *
     * @param  string  $region  The web ACL's Region; us-east-1 for CloudFront.
     * @param  int  $batchSize  Entries added or removed per update, 1 to 10,000.
     * @param  int  $retryMillis  The wait before a throttled update is tried again, times the attempt.
     * @param  (Closure(int): void)|null  $pause  Waits the given milliseconds; usleep() by default.
     *
     * @throws InvalidEdgeSetting when a credential, the region, a set's name or id, or a number is malformed; the message never quotes a secret.
     */
    public function __construct(
        private EdgeHttp $http,
        string $accessKeyId,
        #[SensitiveParameter] string $secretAccessKey,
        private string $region,
        private AwsWafScope $scope = AwsWafScope::Regional,
        ?string $ipv4SetName = null,
        ?string $ipv4SetId = null,
        ?string $ipv6SetName = null,
        ?string $ipv6SetId = null,
        #[SensitiveParameter] ?string $sessionToken = null,
        private Clock $clock = new SystemClock,
        private int $batchSize = self::MAX_ADDRESSES,
        private int $retryMillis = 1000,
        ?Closure $pause = null,
    ) {
        $this->signer = new AwsSigV4($accessKeyId, $secretAccessKey, $region, 'wafv2', $sessionToken);

        // The endpoint is wafv2.{region}.amazonaws.com, which serves the
        // commercial and GovCloud Regions
        // (https://docs.aws.amazon.com/general/latest/gr/waf.html); China
        // (amazonaws.com.cn) and the isolated Regions use other domains.
        if (str_starts_with($region, 'cn-') || preg_match('/-iso[a-z]?-/', $region) === 1) {
            throw new InvalidEdgeSetting('AWS WAF is reached in the commercial and GovCloud Regions only; China and isolated Regions are not supported.', 'aws_region');
        }

        if ($scope === AwsWafScope::CloudFront && $region !== 'us-east-1') {
            throw new InvalidEdgeSetting('AWS WAF IP sets for CloudFront are reached in the Region us-east-1.', 'aws_region');
        }

        $sets = [];

        foreach ([IpFamily::V4->value => [$ipv4SetName, $ipv4SetId], IpFamily::V6->value => [$ipv6SetName, $ipv6SetId]] as $family => [$name, $id]) {
            if ($name === null && $id === null) {
                continue;
            }

            if ($name === null || preg_match('/^[\w\-]{1,128}\z/', $name) !== 1) {
                throw new InvalidEdgeSetting(sprintf('The AWS WAF %s IP set name must be 1 to 128 letters, digits, hyphens and underscores.', $family), sprintf('aws_%s_set_name', $family));
            }

            if ($id === null || preg_match('/^[0-9a-f]{8}-(?:[0-9a-f]{4}-){3}[0-9a-f]{12}\z/', $id) !== 1) {
                throw new InvalidEdgeSetting(sprintf('The AWS WAF %s IP set id must be a lower-case UUID.', $family), sprintf('aws_%s_set_id', $family));
            }

            $sets[$family] = ['Name' => $name, 'Id' => $id];
        }

        if ($sets === []) {
            throw new InvalidEdgeSetting('AWS WAF needs an IPv4 or an IPv6 IP set, or both.', 'aws_ipv4_set_name');
        }

        if ($batchSize < 1 || $batchSize > self::MAX_ADDRESSES || $retryMillis < 0) {
            throw new InvalidEdgeSetting('The AWS WAF batch size must be 1 to 10000 and the retry wait at least 0.', 'aws_batch_size');
        }

        $this->sets = $sets;
        $this->secretAccessKey = new Secret($secretAccessKey);
        $this->sessionToken = $sessionToken === null ? null : new Secret($sessionToken);
        $this->pause = $pause ?? static function (int $millis): void {
            usleep($millis * 1000);
        };
    }

    public function provider(): string
    {
        return self::PROVIDER;
    }

    public function batchSize(): int
    {
        return $this->batchSize;
    }

    public function normalize(EdgeEntry $entry): ?EdgeEntry
    {
        return isset($this->sets[$entry->family->value]) && $entry->range()->prefix() > 0 ? $entry : null;
    }

    public function read(): EdgeSet
    {
        $entries = [];
        $versions = [];
        $duplicates = [];

        foreach ($this->sets as $family => $set) {
            [$held, $token, , $repeated] = $this->get($family, $set);
            array_push($entries, ...array_values($held));
            $versions[$family] = $token;

            foreach ($repeated as $address) {
                $duplicates[] = $family.' '.$address;
            }
        }

        return new EdgeSet($entries, versions: $versions, duplicates: $duplicates);
    }

    public function apply(EdgeSet $current, array $add, array $remove): EdgeSet
    {
        $touched = [];

        foreach ([...$add, ...$remove] as $entry) {
            $touched[$entry->family->value] = true;
        }

        foreach ($current->duplicates() as $id) {
            $touched[explode(' ', $id, 2)[0]] = true;
        }

        $versions = [];

        foreach ($this->sets as $family => $set) {
            if (isset($touched[$family])) {
                $versions[$family] = $this->update($family, $set, $add, $remove);
            }
        }

        return $current->with($add, $remove, $versions);
    }

    /**
     * Apply the entries of $family in $add and $remove to what its set
     * holds now, and return the set's new lock token.
     *
     * @param  array{Name: string, Id: string}  $set
     * @param  list<EdgeEntry>  $add
     * @param  list<EdgeEntry>  $remove
     *
     * @throws EdgeSyncFailed
     */
    private function update(string $family, array $set, array $add, array $remove): string
    {
        for ($attempt = 1; ; $attempt++) {
            [$held, $token, $description] = $this->get($family, $set);

            foreach ($remove as $entry) {
                unset($held[$entry->cidr]);
            }

            foreach ($add as $entry) {
                if ($entry->family->value === $family) {
                    $held[$entry->cidr] = $entry;
                }
            }

            if (count($held) > self::MAX_ADDRESSES) {
                throw EdgeSyncFailed::tooMany(self::PROVIDER, count($held), self::MAX_ADDRESSES, 'lower max_entries.');
            }

            $body = $set + ['Scope' => $this->scope->value, 'Addresses' => array_keys($held), 'LockToken' => $token];

            if ($description !== null) {
                $body['Description'] = $description;
            }

            $response = $this->send('UpdateIPSet', $body);
            $json = $response->json();

            if ($response->isSuccessful()) {
                $next = $json['NextLockToken'] ?? null;

                if (! is_string($next) || $next === '') {
                    throw EdgeSyncFailed::unexpected(self::PROVIDER, 'no lock token after the update');
                }

                return $next;
            }

            $type = self::errorType($response);

            if ($attempt < self::MAX_ATTEMPTS && $type === 'WAFOptimisticLockException') {
                continue;
            }

            if ($attempt < self::MAX_ATTEMPTS && $type === 'ThrottlingException') {
                ($this->pause)($this->retryMillis * $attempt);

                continue;
            }

            throw $this->refused($response);
        }
    }

    /**
     * What the set of $family holds: its entries keyed by CIDR, its lock
     * token, its description, and the addresses that repeat an entry or
     * are not of $family.
     *
     * @param  array{Name: string, Id: string}  $set
     * @return array{array<string, EdgeEntry>, string, ?string, list<string>}
     *
     * @throws EdgeSyncFailed
     */
    private function get(string $family, array $set): array
    {
        $response = $this->send('GetIPSet', $set + ['Scope' => $this->scope->value]);
        $json = $response->json();

        if (! $response->isSuccessful() || $json === null) {
            throw $this->refused($response);
        }

        $token = $json['LockToken'] ?? null;
        $version = EdgeJson::dig($json, 'IPSet', 'IPAddressVersion');
        $addresses = EdgeJson::strings(EdgeJson::dig($json, 'IPSet', 'Addresses') ?? []);
        $description = EdgeJson::dig($json, 'IPSet', 'Description');

        if (! is_string($token) || $token === '' || $addresses === null) {
            throw EdgeSyncFailed::unexpected(self::PROVIDER, 'an IP set without addresses or lock token');
        }

        if ($version !== ($family === IpFamily::V4->value ? 'IPV4' : 'IPV6')) {
            throw EdgeSyncFailed::unexpected(self::PROVIDER, sprintf('the %s IP set is not an %s set; give each address version its own set', $family, $family === IpFamily::V4->value ? 'IPV4' : 'IPV6'));
        }

        $held = [];
        $repeated = [];

        foreach ($addresses as $address) {
            try {
                $entry = new EdgeEntry($address);
            } catch (InvalidArgumentException) {
                throw EdgeSyncFailed::unexpected(self::PROVIDER, 'an address that cannot be read');
            }

            // An IPv4-mapped item ("::ffff:192.0.2.1/128") in the IPv6 set
            // reads as IPv4; it is not the IPv4 ban, so it goes like a
            // repeat, left out of the next update.
            if ($entry->family->value !== $family || isset($held[$entry->cidr])) {
                $repeated[] = $address;

                continue;
            }

            $held[$entry->cidr] = $entry;
        }

        return [$held, $token, is_string($description) && $description !== '' ? $description : null, $repeated];
    }

    /**
     * Send one signed WAFV2 action.
     *
     * @param  array<string, mixed>  $body
     *
     * @throws EdgeSyncFailed when AWS cannot be reached.
     */
    private function send(string $action, array $body): EdgeResponse
    {
        $url = 'https://wafv2.'.$this->region.'.amazonaws.com/';
        $payload = EdgeJson::encode($body);
        $headers = $this->signer->sign('POST', $url, [
            'Content-Type' => 'application/x-amz-json-1.1',
            'X-Amz-Target' => self::TARGET_PREFIX.'.'.$action,
        ], $payload, $this->clock->now());

        return $this->http->send(self::PROVIDER, 'POST', $url, $headers, $payload);
    }

    /**
     * The error AWS answered with, its secrets redacted: "WAFNonexistentItemException: ...".
     */
    private function refused(EdgeResponse $response): EdgeSyncFailed
    {
        $json = $response->json() ?? [];
        $message = $json['message'] ?? $json['Message'] ?? null;
        $type = self::errorType($response);
        $detail = trim($type.(is_string($message) && $message !== '' ? ': '.$message : ''), ': ');

        $secrets = [$this->secretAccessKey->reveal()];

        if ($this->sessionToken !== null) {
            $secrets[] = $this->sessionToken->reveal();
        }

        return EdgeSyncFailed::refused(self::PROVIDER, $response->status, $detail, $secrets);
    }

    /**
     * The error's short name ("WAFOptimisticLockException"), from the
     * body's __type or the X-Amzn-ErrorType header, without the
     * namespace before "#" or the details after ":".
     */
    private static function errorType(EdgeResponse $response): string
    {
        $type = ($response->json() ?? [])['__type'] ?? $response->header('x-amzn-errortype') ?? '';

        if (! is_string($type)) {
            return '';
        }

        $type = substr($type, (int) strrpos('#'.$type, '#'));

        return (string) preg_replace('/[^A-Za-z0-9]/', '', explode(':', $type, 2)[0]);
    }
}
