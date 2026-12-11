<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Closure;
use InvalidArgumentException;
use Shieldon\Core\Clock\SystemClock;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Enums\IpFamily;

/**
 * Google Cloud Armor: two Network Security address groups (one IPv4, one
 * IPv6; a group holds one version, fixed when it is created), each used
 * by one deny rule of a global backend security policy,
 * `evaluateAddressGroup('shieldon-bans-v4', origin.ip)`
 * (https://docs.cloud.google.com/armor/docs/address-groups-using). A
 * security policy rule holds only ten ranges itself
 * (https://docs.cloud.google.com/armor/quotas), so the bans go to the
 * groups. Through the Network Security API
 * (https://docs.cloud.google.com/firewall/docs/reference/network-security/rest/v1/projects.locations.addressGroups):
 *
 * - Read: GET .../addressGroups/{group}, whose items are the addresses.
 * - Change: POST .../addressGroups/{group}:removeItems and :addItems with
 *   {"items": [...]}; each answers with a long-running operation, polled
 *   at GET /v1/{operation name} until it is done, before the next.
 *
 * Limits (https://docs.cloud.google.com/armor/quotas): a group holds up
 * to its capacity, set at creation, at most 150,000 IPv4 or 50,000 IPv6
 * ranges; one call changes at most 50,000 IPv4 or 20,000 IPv6 ranges, so
 * the batch size is at most 20,000. Address groups need Cloud Armor
 * Enterprise (https://docs.cloud.google.com/armor/docs/address-groups-overview).
 *
 * Signs in as a service account (GoogleServiceAccount) with the
 * cloud-platform scope; the account needs networksecurity.addressGroups.get,
 * networksecurity.addressGroups.update and networksecurity.operations.get.
 */
final readonly class GoogleAddressGroups implements EdgeBlocklist
{
    public const PROVIDER = 'Google Cloud Armor';

    public const API = 'https://networksecurity.googleapis.com/v1/';

    /**
     * The most ranges one addItems or removeItems call changes: the IPv6
     * limit, the lower of the two.
     */
    public const MAX_BATCH = 20_000;

    public string $projectId;

    /** @var array<string, string> Group names keyed by IpFamily value. */
    private array $groups;

    /** @var Closure(int): void */
    private Closure $pause;

    /**
     * Give one group or both; bans of a version without a group are left
     * out as unsupported.
     *
     * @param  string|null  $projectId  The groups' project; the key's project_id by default.
     * @param  string  $location  The groups' location: "global" for Cloud Armor.
     * @param  int  $batchSize  Entries added or removed per call, 1 to 20,000.
     * @param  int  $pollMillis  The wait between two polls of an operation.
     * @param  int  $maxPolls  Polls before the operation is reported as still running.
     * @param  (Closure(int): void)|null  $pause  Waits the given milliseconds; usleep() by default.
     *
     * @throws InvalidEdgeSetting when the project, the location, a group or a number is malformed.
     */
    public function __construct(
        private EdgeHttp $http,
        private GoogleServiceAccount $account,
        ?string $ipv4Group = null,
        ?string $ipv6Group = null,
        ?string $projectId = null,
        private string $location = 'global',
        private Clock $clock = new SystemClock,
        private int $batchSize = 1000,
        private int $pollMillis = 1000,
        private int $maxPolls = 120,
        ?Closure $pause = null,
    ) {
        $projectId ??= $account->projectId;

        if ($projectId === null || preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]\z/', $projectId) !== 1) {
            throw new InvalidEdgeSetting('The Google Cloud project id must be 6 to 30 lower-case letters, digits and hyphens.', 'google_project_id');
        }

        if (preg_match('/^[a-z0-9-]{1,63}\z/', $location) !== 1) {
            throw new InvalidEdgeSetting('The Google Cloud location must look like "global".', 'google_location');
        }

        $groups = [];

        foreach ([IpFamily::V4->value => $ipv4Group, IpFamily::V6->value => $ipv6Group] as $family => $group) {
            if ($group === null) {
                continue;
            }

            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,62}\z/', $group) !== 1) {
                throw new InvalidEdgeSetting(sprintf('The Google Cloud %s address group must be a name of 1 to 63 letters, digits, hyphens and underscores.', $family), sprintf('google_%s_group', $family));
            }

            $groups[$family] = $group;
        }

        if ($groups === []) {
            throw new InvalidEdgeSetting('Google Cloud Armor needs an IPv4 or an IPv6 address group, or both.', 'google_ipv4_group');
        }

        if ($batchSize < 1 || $batchSize > self::MAX_BATCH || $pollMillis < 0 || $maxPolls < 1) {
            throw new InvalidEdgeSetting('The Google Cloud Armor batch size must be 1 to 20000, the poll interval at least 0 and the polls at least 1.', 'google_batch_size');
        }

        $this->projectId = $projectId;
        $this->groups = $groups;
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
        return isset($this->groups[$entry->family->value]) ? $entry : null;
    }

    public function read(): EdgeSet
    {
        $entries = [];
        $refs = [];
        $duplicates = [];

        foreach ($this->groups as $family => $group) {
            $json = $this->call('GET', $this->groupPath($group));
            $type = $json['type'] ?? null;
            $items = EdgeJson::strings($json['items'] ?? []);

            if (! is_string($type) || strtolower($type) !== $family) {
                throw EdgeSyncFailed::unexpected(self::PROVIDER, sprintf('the %s address group "%s" is not of type %s; give each address version its own group', $family, $group, strtoupper($family)));
            }

            if ($items === null) {
                throw EdgeSyncFailed::unexpected(self::PROVIDER, 'the address group items are not a list');
            }

            foreach ($items as $item) {
                try {
                    $entry = new EdgeEntry($item);
                } catch (InvalidArgumentException) {
                    throw EdgeSyncFailed::unexpected(self::PROVIDER, 'an item that cannot be read');
                }

                // An IPv4-mapped item ("::ffff:192.0.2.1") in the IPv6 group
                // reads as IPv4; it is not the IPv4 ban, so it is removed
                // from this group like a repeat.
                if ($entry->family->value !== $family || isset($refs[$entry->cidr])) {
                    $duplicates[] = $family.' '.$item;

                    continue;
                }

                $entries[] = $entry;
                $refs[$entry->cidr] = $item;
            }
        }

        return new EdgeSet($entries, $refs, duplicates: $duplicates);
    }

    public function apply(EdgeSet $current, array $add, array $remove): EdgeSet
    {
        foreach ($this->groups as $family => $group) {
            $removing = [];

            foreach ($current->duplicates() as $id) {
                [$of, $item] = explode(' ', $id, 2) + [1 => ''];

                if ($of === $family) {
                    $removing[] = $item;
                }
            }

            foreach ($remove as $entry) {
                if ($entry->family->value === $family) {
                    $removing[] = $current->ref($entry) ?? $entry->notation();
                }
            }

            $adding = array_values(array_map(
                static fn (EdgeEntry $entry): string => $entry->notation(),
                array_filter($add, static fn (EdgeEntry $entry): bool => $entry->family->value === $family),
            ));

            if ($removing !== []) {
                $this->wait($this->call('POST', $this->groupPath($group).':removeItems', ['items' => $removing]));
            }

            if ($adding !== []) {
                $this->wait($this->call('POST', $this->groupPath($group).':addItems', ['items' => $adding]));
            }
        }

        return $current->with($add, $remove);
    }

    private function groupPath(string $group): string
    {
        return 'projects/'.$this->projectId.'/locations/'.$this->location.'/addressGroups/'.$group;
    }

    /**
     * Poll the operation an answer started until it is done.
     *
     * @param  array<array-key, mixed>  $operation
     *
     * @throws EdgeSyncFailed when it failed, is still running after the last poll, or the answer is not understood.
     */
    private function wait(array $operation): void
    {
        $name = $operation['name'] ?? null;

        if (! is_string($name) || preg_match('#^projects/[a-z0-9-]+/locations/[a-z0-9-]+/operations/[A-Za-z0-9._-]{1,128}\z#', $name) !== 1) {
            throw EdgeSyncFailed::unexpected(self::PROVIDER, 'no operation name for the change');
        }

        for ($poll = 0; ; $poll++) {
            if (($operation['done'] ?? false) === true) {
                $error = $operation['error'] ?? null;

                if (is_array($error)) {
                    $message = $error['message'] ?? null;

                    throw EdgeSyncFailed::operationFailed(self::PROVIDER, is_string($message) ? $message : '');
                }

                return;
            }

            if ($poll >= $this->maxPolls) {
                throw EdgeSyncFailed::stillPending(self::PROVIDER, intdiv($this->pollMillis * $this->maxPolls, 1000));
            }

            ($this->pause)($this->pollMillis);
            $operation = $this->call('GET', $name);
        }
    }

    /**
     * Send one API request and return its JSON answer.
     *
     * @param  array<string, mixed>|null  $body
     * @return array<array-key, mixed>
     *
     * @throws EdgeSyncFailed when Google cannot be reached, refuses the sign-in or the request.
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $token = $this->account->accessToken($this->http, $this->clock);
        $headers = ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json'];
        $payload = '';

        if ($body !== null) {
            $payload = EdgeJson::encode($body);
            $headers['Content-Type'] = 'application/json';
        }

        $response = $this->http->send(self::PROVIDER, $method, self::API.$path, $headers, $payload);
        $json = $response->json();

        if (! $response->isSuccessful() || $json === null) {
            $status = EdgeJson::dig($json ?? [], 'error', 'status');
            $message = EdgeJson::dig($json ?? [], 'error', 'message');
            $detail = trim((is_string($status) ? $status : '').(is_string($message) ? ': '.$message : ''), ': ');

            throw EdgeSyncFailed::refused(self::PROVIDER, $response->status, $detail, [$token]);
        }

        return $json;
    }
}
