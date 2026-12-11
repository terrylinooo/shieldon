<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

use Closure;
use DateTimeZone;
use InvalidArgumentException;
use SensitiveParameter;
use Shieldon\Core\Alerts\Secret;
use Shieldon\Core\Contracts\EdgeBlocklist;
use Shieldon\Core\Contracts\EdgeHttp;

/**
 * A Cloudflare account-level IP list, blocked by one WAF custom rule
 * (`ip.src in $shieldon_bans`, action Block), through the Lists API:
 * https://developers.cloudflare.com/waf/tools/lists/lists-api/endpoints/
 *
 * - Read: GET .../rules/lists/{list_id}/items, at most PER_PAGE items a
 *   page (the documented maximum), following result_info.cursors.after.
 * - Add: POST .../items with [{"ip", "comment"}]; remove: DELETE .../items
 *   with {"items": [{"id"}]}. Both are bulk operations that Cloudflare
 *   applies asynchronously and that answer with an operation_id, polled at
 *   GET .../rules/lists/bulk_operations/{operation_id} until "completed"
 *   or "failed". Cloudflare allows one pending bulk operation per account,
 *   so each is waited for before the next is sent.
 *
 * Cloudflare documents no limit of items per request, only 1,000,000 item
 * changes and 30,000 item-changing requests per 12 hours
 * (https://developers.cloudflare.com/waf/tools/lists/lists-api/), so the
 * batch size is this driver's own choice; keep it large.
 * An IP list takes IPv4 ranges from /8 to /32 and IPv6 ranges from /12 to
 * /128 (https://developers.cloudflare.com/waf/tools/lists/custom-lists/);
 * normalize() refuses wider ones.
 *
 * The API token needs the "Account Filter Lists Edit" permission and
 * nothing else. It is kept in a Secret, sent only in the Authorization
 * header, and redacted from every error.
 */
final readonly class CloudflareIpList implements EdgeBlocklist
{
    public const API = 'https://api.cloudflare.com/client/v4';

    public const PROVIDER = 'Cloudflare';

    /**
     * The most items Cloudflare returns in one page (per_page, 1 to 500).
     */
    public const PER_PAGE = 500;

    /**
     * Pages read before giving up: more than the 500,000 items an
     * Enterprise account may keep across all its lists.
     */
    public const MAX_PAGES = 1001;

    private Secret $token;

    /** @var Closure(int): void */
    private Closure $pause;

    /**
     * @param  string  $accountId  The account's id, 32 hexadecimal characters.
     * @param  string  $listId  The list's id, 32 hexadecimal characters.
     * @param  int  $batchSize  Items added or removed per bulk operation, 1 to 10,000.
     * @param  int  $pollMillis  The wait between two polls of a bulk operation.
     * @param  int  $maxPolls  Polls before the operation is reported as still pending.
     * @param  (Closure(int): void)|null  $pause  Waits the given milliseconds; usleep() by default.
     *
     * @throws InvalidEdgeSetting when an id, the token or a number is malformed; the message never quotes the token.
     */
    public function __construct(
        private EdgeHttp $http,
        private string $accountId,
        private string $listId,
        #[SensitiveParameter] string $apiToken,
        private int $batchSize = 1000,
        private int $pollMillis = 1000,
        private int $maxPolls = 120,
        ?Closure $pause = null,
    ) {
        if (preg_match('/^[0-9a-f]{32}\z/', $accountId) !== 1) {
            throw new InvalidEdgeSetting('The Cloudflare account id must be 32 hexadecimal characters.', 'cloudflare_account_id');
        }

        if (preg_match('/^[0-9a-f]{32}\z/', $listId) !== 1) {
            throw new InvalidEdgeSetting('The Cloudflare list id must be 32 hexadecimal characters.', 'cloudflare_list_id');
        }

        if (preg_match('/^[\x21-\x7E]+\z/', $apiToken) !== 1) {
            throw new InvalidEdgeSetting('The Cloudflare API token must be printable ASCII without spaces.', 'cloudflare_api_token');
        }

        if ($batchSize < 1 || $batchSize > 10_000 || $pollMillis < 0 || $maxPolls < 1) {
            throw new InvalidEdgeSetting('The Cloudflare batch size must be 1 to 10000, the poll interval at least 0 and the polls at least 1.', 'cloudflare_batch_size');
        }

        $this->token = new Secret($apiToken);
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
        $prefix = $entry->range()->prefix();

        return $prefix >= ($entry->range()->isIpv4() ? 8 : 12) ? $entry : null;
    }

    public function read(): EdgeSet
    {
        $entries = [];
        $refs = [];
        $duplicates = [];
        $cursor = null;
        $seen = [];

        for ($page = 0; $page < self::MAX_PAGES; $page++) {
            $query = 'per_page='.self::PER_PAGE.($cursor === null ? '' : '&cursor='.rawurlencode($cursor));
            $json = $this->call('GET', $this->listPath().'/items?'.$query);
            $items = $json['result'] ?? null;

            if (! is_array($items)) {
                throw EdgeSyncFailed::unexpected(self::PROVIDER, 'the list items are missing');
            }

            foreach ($items as $item) {
                [$entry, $id] = self::item($item);

                // Cloudflare keeps "192.0.2.1" and "::ffff:192.0.2.1" as
                // two items; the first is the entry, the rest are removed.
                if (isset($refs[$entry->cidr])) {
                    $duplicates[] = $id;

                    continue;
                }

                $entries[] = $entry;
                $refs[$entry->cidr] = $id;
            }

            $after = self::dig($json, 'result_info', 'cursors', 'after');

            if (! is_string($after) || $after === '') {
                return new EdgeSet($entries, $refs, duplicates: $duplicates);
            }

            if (isset($seen[$after])) {
                throw EdgeSyncFailed::unexpected(self::PROVIDER, 'the same page of the list twice');
            }

            $seen[$after] = true;
            $cursor = $after;
        }

        throw EdgeSyncFailed::unexpected(self::PROVIDER, sprintf('more than %d pages of list items', self::MAX_PAGES));
    }

    public function apply(EdgeSet $current, array $add, array $remove): EdgeSet
    {
        $ids = array_map(static fn (string $id): array => ['id' => $id], $current->duplicates());

        foreach ($remove as $entry) {
            $id = $current->ref($entry);

            if ($id !== null) {
                $ids[] = ['id' => $id];
            }
        }

        if ($ids !== []) {
            $this->wait($this->call('DELETE', $this->listPath().'/items', ['items' => $ids]));
        }

        if ($add !== []) {
            $items = array_map(static fn (EdgeEntry $entry): array => [
                'ip' => $entry->notation(),
                'comment' => self::comment($entry),
            ], $add);

            $this->wait($this->call('POST', $this->listPath().'/items', $items));
        }

        return $current->with($add, $remove);
    }

    /**
     * What the item says in the dashboard: "Shieldon: manual_ban since 2026-12-01T08:00:00Z".
     */
    public static function comment(EdgeEntry $entry): string
    {
        $comment = 'Shieldon';

        if ($entry->reason !== null) {
            $comment .= ': '.$entry->reason->value;
        }

        if ($entry->since !== null) {
            $comment .= ' since '.$entry->since->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d\TH:i:s\Z');
        }

        return $comment;
    }

    private function listPath(): string
    {
        return '/accounts/'.$this->accountId.'/rules/lists/'.$this->listId;
    }

    /**
     * Poll the bulk operation an answer started until it completes.
     *
     * @param  array<array-key, mixed>  $json
     *
     * @throws EdgeSyncFailed when it failed, is still pending after the last poll, or the answer is not understood.
     */
    private function wait(array $json): void
    {
        $id = self::dig($json, 'result', 'operation_id');

        if (! is_string($id) || preg_match('/^[A-Za-z0-9-]{1,64}\z/', $id) !== 1) {
            throw EdgeSyncFailed::unexpected(self::PROVIDER, 'no operation id for the change');
        }

        for ($poll = 1; ; $poll++) {
            $json = $this->call('GET', '/accounts/'.$this->accountId.'/rules/lists/bulk_operations/'.$id);
            $status = self::dig($json, 'result', 'status');

            if ($status === 'completed') {
                return;
            }

            if ($status === 'failed') {
                $error = self::dig($json, 'result', 'error');

                throw EdgeSyncFailed::operationFailed(self::PROVIDER, is_string($error) ? $error : '', [$this->token->reveal()]);
            }

            if ($status !== 'pending' && $status !== 'running') {
                throw EdgeSyncFailed::unexpected(self::PROVIDER, 'an unknown state of the change');
            }

            if ($poll >= $this->maxPolls) {
                throw EdgeSyncFailed::stillPending(self::PROVIDER, intdiv($this->pollMillis * $this->maxPolls, 1000));
            }

            ($this->pause)($this->pollMillis);
        }
    }

    /**
     * Send one API request and return its JSON answer.
     *
     * @param  array<array-key, mixed>|null  $body
     * @return array<array-key, mixed>
     *
     * @throws EdgeSyncFailed when Cloudflare cannot be reached or does not answer with success.
     */
    private function call(string $method, string $path, ?array $body = null): array
    {
        $headers = ['Authorization' => 'Bearer '.$this->token->reveal(), 'Accept' => 'application/json'];

        $payload = '';

        if ($body !== null) {
            $payload = json_encode($body, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
            $headers['Content-Type'] = 'application/json';
        }

        $response = $this->http->send(self::PROVIDER, $method, self::API.$path, $headers, $payload);
        $json = $response->json();

        if (! $response->isSuccessful() || $json === null || ($json['success'] ?? null) !== true) {
            throw EdgeSyncFailed::refused(self::PROVIDER, $response->status, self::errors($json), [$this->token->reveal()]);
        }

        return $json;
    }

    /**
     * Cloudflare's explanation: "10000 Authentication error; ...".
     *
     * @param  array<array-key, mixed>|null  $json
     */
    private static function errors(?array $json): string
    {
        $errors = [];

        foreach (is_array($json['errors'] ?? null) ? $json['errors'] : [] as $error) {
            if (is_array($error) && is_string($error['message'] ?? null)) {
                $errors[] = (is_int($error['code'] ?? null) ? $error['code'].' ' : '').$error['message'];
            }
        }

        return implode('; ', $errors);
    }

    /**
     * The entry and Cloudflare's id of a list item.
     *
     * @return array{EdgeEntry, string}
     *
     * @throws EdgeSyncFailed when $item is not an IP list item.
     */
    private static function item(mixed $item): array
    {
        $id = is_array($item) ? ($item['id'] ?? null) : null;
        $ip = is_array($item) ? ($item['ip'] ?? null) : null;

        if (! is_string($id) || ! is_string($ip)) {
            throw EdgeSyncFailed::unexpected(self::PROVIDER, 'an item without an IP address; the list must be an IP list of its own');
        }

        try {
            return [new EdgeEntry($ip), $id];
        } catch (InvalidArgumentException) {
            throw EdgeSyncFailed::unexpected(self::PROVIDER, 'an item whose IP address cannot be read');
        }
    }

    /**
     * The value at $keys in a decoded answer, or null.
     *
     * @param  array<array-key, mixed>  $json
     */
    private static function dig(array $json, string ...$keys): mixed
    {
        $value = $json;

        foreach ($keys as $key) {
            if (! is_array($value) || ! array_key_exists($key, $value)) {
                return null;
            }

            $value = $value[$key];
        }

        return $value;
    }
}
