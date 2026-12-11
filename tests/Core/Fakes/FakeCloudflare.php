<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Edge\EdgeResponse;

/**
 * The parts of Cloudflare's Lists API that CloudflareIpList uses, kept in
 * memory, with answers shaped as the API reference documents them
 * (https://developers.cloudflare.com/api/resources/rules/subresources/lists/).
 *
 * Items keep their order of arrival; the cursor is the offset of the next
 * page. Each bulk operation answers "pending" $pendingPolls times, then
 * "completed", or "failed" with $failWith.
 */
final class FakeCloudflare implements EdgeHttp
{
    public const TOKEN = 'cf-token-AbC123_secret-value-xyz0987654321';

    public const ACCOUNT = '0123456789abcdef0123456789abcdef';

    public const LIST = 'fedcba9876543210fedcba9876543210';

    /** @var array<string, array{id: string, ip: string, comment?: string}> Keyed by id. */
    public array $items = [];

    /** @var list<array{method: string, url: string, headers: array<string, string>, body: string}> */
    public array $requests = [];

    public int $pendingPolls = 1;

    public ?string $failWith = null;

    /** @var array<string, int> Polls left before an operation completes. */
    private array $operations = [];

    private int $nextOperation = 1;

    /**
     * @param  list<string>  $ips
     */
    public function seed(array $ips): void
    {
        foreach ($ips as $ip) {
            $this->items[md5($ip)] = ['id' => md5($ip), 'ip' => $ip, 'comment' => 'added by hand'];
        }
    }

    /**
     * @return list<string>
     */
    public function ips(): array
    {
        return array_values(array_map(static fn (array $item): string => $item['ip'], $this->items));
    }

    /**
     * @return list<string> "METHOD path" of every request.
     */
    public function calls(): array
    {
        return array_map(static fn (array $request): string => $request['method'].' '.substr((string) parse_url($request['url'], PHP_URL_PATH), strlen('/client/v4')), $this->requests);
    }

    public function send(string $provider, string $method, string $url, array $headers = [], string $body = ''): EdgeResponse
    {
        $this->requests[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $body];

        if (($headers['Authorization'] ?? '') !== 'Bearer '.self::TOKEN) {
            return self::error(403, 10000, 'Authentication error');
        }

        $path = (string) parse_url($url, PHP_URL_PATH);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $list = '/client/v4/accounts/'.self::ACCOUNT.'/rules/lists/'.self::LIST.'/items';
        $operations = '/client/v4/accounts/'.self::ACCOUNT.'/rules/lists/bulk_operations/';

        return match (true) {
            $path === $list && $method === 'GET' => $this->page($query),
            $path === $list && $method === 'POST' => $this->append($body),
            $path === $list && $method === 'DELETE' => $this->delete($body),
            str_starts_with($path, $operations) && $method === 'GET' => $this->operation(substr($path, strlen($operations))),
            default => self::error(404, 7003, 'No route for the URI'),
        };
    }

    /**
     * @param  array<array-key, mixed>  $query
     */
    private function page(array $query): EdgeResponse
    {
        $perPage = (int) ($query['per_page'] ?? 25);
        $offset = (int) ($query['cursor'] ?? 0);
        $items = array_slice(array_values($this->items), $offset, $perPage);
        $next = $offset + $perPage;

        return self::ok(
            array_map(static fn (array $item): array => $item + ['created_on' => '2026-12-01T00:00:00Z', 'modified_on' => '2026-12-01T00:00:00Z'], $items),
            $next < count($this->items) ? ['cursors' => ['before' => (string) $offset, 'after' => (string) $next]] : ['cursors' => ['before' => (string) $offset]],
        );
    }

    private function append(string $body): EdgeResponse
    {
        foreach ((array) json_decode($body, true) as $item) {
            $this->items[md5($item['ip'])] = ['id' => md5($item['ip']), 'ip' => $item['ip'], 'comment' => $item['comment'] ?? ''];
        }

        return $this->started();
    }

    private function delete(string $body): EdgeResponse
    {
        foreach ((array) (json_decode($body, true)['items'] ?? []) as $item) {
            unset($this->items[$item['id']]);
        }

        return $this->started();
    }

    private function started(): EdgeResponse
    {
        $id = sprintf('%032x', $this->nextOperation++);
        $this->operations[$id] = $this->pendingPolls;

        return self::ok(['operation_id' => $id]);
    }

    private function operation(string $id): EdgeResponse
    {
        if (! isset($this->operations[$id])) {
            return self::error(404, 10001, 'operation not found');
        }

        if ($this->operations[$id] > 0) {
            $this->operations[$id]--;

            return self::ok(['id' => $id, 'status' => 'pending']);
        }

        return $this->failWith === null
            ? self::ok(['id' => $id, 'status' => 'completed', 'completed' => '2026-12-01T00:00:01Z'])
            : self::ok(['id' => $id, 'status' => 'failed', 'error' => $this->failWith, 'completed' => '2026-12-01T00:00:01Z']);
    }

    /**
     * @param  array<array-key, mixed>  $result
     * @param  array<string, mixed>|null  $info
     */
    public static function ok(array $result, ?array $info = null): EdgeResponse
    {
        $body = ['result' => $result, 'success' => true, 'errors' => [], 'messages' => []];

        if ($info !== null) {
            $body['result_info'] = $info;
        }

        return new EdgeResponse(200, (string) json_encode($body), ['content-type' => 'application/json']);
    }

    public static function error(int $status, int $code, string $message): EdgeResponse
    {
        return new EdgeResponse($status, (string) json_encode([
            'result' => null,
            'success' => false,
            'errors' => [['code' => $code, 'message' => $message]],
            'messages' => [],
        ]));
    }
}
