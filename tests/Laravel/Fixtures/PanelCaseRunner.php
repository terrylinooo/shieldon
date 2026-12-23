<?php

declare(strict_types=1);

namespace Shieldon\Tests\Laravel\Fixtures;

use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Shieldon\Core\Auth\Totp;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;
use Shieldon\Tests\Laravel\TestCase;
use stdClass;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Runs the panel's golden cases (contracts/panel/cases) against the
 * Laravel panel, as the contract's README tells a port to run them:
 * the seed loaded, the clock frozen at its "now", CSRF checked, the
 * edge provider faked, the actor signed in through the API, then each
 * step sent and what came back observed.
 *
 * JSON is read with objects kept apart from lists (stdClass), so that
 * {} and [] stay what the server sent when a case is written.
 */
final class PanelCaseRunner
{
    /** The panel's path the cases' paths are under. */
    public const PANEL = '/shieldon';

    /** Where every request of a case goes, and the app's own URL: absolute URLs in the answers start with it. */
    public const ORIGIN = 'http://localhost';

    /** The headers a case expects, when the answer has them. */
    public const HEADERS = ['content-type', 'location', 'cache-control', 'x-robots-tag', 'x-content-type-options', 'x-frame-options', 'content-security-policy', 'retry-after', 'x-ratelimit-limit', 'x-ratelimit-remaining'];

    /** A placeholder in an expected value: what it stands for is checked, not the value. */
    public const PLACEHOLDER = '/^<(any|ecosystem)(?::([a-z|]+))?>$/';

    private const TYPES = ['string', 'integer', 'number', 'boolean', 'object', 'array', 'null'];

    private ?string $csrf = null;

    /** @var array<string, mixed> */
    private array $captures = [];

    public FakeCloudflare $cloudflare;

    /**
     * @param  array<string, mixed>  $seed
     */
    public function __construct(private TestCase $test, private array $seed)
    {
        $this->cloudflare = new FakeCloudflare;
    }

    /**
     * The environment every case runs in, with the seed loaded: CSRF on
     * (it is off while unit tests run, but in production), the edge
     * provider's API and the published edge ranges faked, nothing else
     * on the network.
     */
    public function prepare(): void
    {
        app()->detectEnvironment(static fn (): string => 'production');
        config()->set('app.url', self::ORIGIN);
        config()->set('hashing.bcrypt.rounds', 4);

        $this->cloudflare->pendingPolls = 0;
        app()->instance(EdgeHttp::class, $this->cloudflare);

        // Cloudflare publishes the seed's list; AWS (null in the seed) is down.
        $published = $this->seed['edge']['published_ranges'];
        Http::preventStrayRequests();
        Http::fake([
            'https://api.cloudflare.com/client/v4/ips' => Http::response([
                'result' => [...$published['cloudflare'], 'etag' => 'seed'],
                'success' => true,
                'errors' => [],
                'messages' => [],
            ]),
            'https://ip-ranges.amazonaws.com/ip-ranges.json' => $published['aws'] === null
                ? Http::response('Service Unavailable', 503)
                : Http::response($published['aws']),
        ]);

        PanelSeed::load($this->seed);

        // Loading the seed may sync the edge (a stored ban or setting asks
        // for one): the provider holds what the seed says, from here on.
        $this->cloudflare->items = [];
        $this->cloudflare->requests = [];
        $this->cloudflare->seed($this->seed['edge']['cloudflare']['items']);
    }

    /**
     * Runs $case: the session's first request, the actor's sign-in, then
     * every step, $each called with each answer observed.
     *
     * @param  array<string, mixed>  $case
     * @param  Closure(int, array<string, mixed>, array<string, mixed>, int): void  $each  The step's index, the step, the observation and the repetition (from 0).
     */
    public function run(array $case, Closure $each): void
    {
        $this->observe($this->send(['method' => 'GET', 'path' => '/api/auth/session']));
        $this->signIn($case['actor']);

        foreach ($case['steps'] as $index => $step) {
            if (isset($step['advance'])) {
                Carbon::setTestNow(Carbon::now()->addSeconds($step['advance']));
            }

            for ($i = 0; $i < ($step['repeat'] ?? 1); $i++) {
                $observed = $this->observe($this->send($step['request']));

                foreach ($step['capture'] ?? [] as $name => $path) {
                    $this->captures[$name] = self::at($observed['body'] ?? null, $path);
                }

                $each($index, $step, $observed, $i);
            }
        }
    }

    /**
     * Signs the actor in as a person would, at the seed's "now", or 20
     * minutes before it for an actor out of sudo mode; the clock is at
     * "now" afterwards.
     *
     * @param  array{user: string|null, sudo?: bool}  $actor
     */
    private function signIn(array $actor): void
    {
        $now = PanelSeed::time($this->seed['now']);

        if ($actor['user'] === null) {
            return;
        }

        $user = $this->user($actor['user']);

        if (($actor['sudo'] ?? true) === false) {
            Carbon::setTestNow(Carbon::instance($now->modify('-20 minutes')));
        }

        $session = $this->observe($this->send(['method' => 'POST', 'path' => '/api/auth/login', 'body' => (object) ['username' => $user['username'], 'password' => $user['password']]]));

        if (($session['body']->state ?? null) === 'two_factor') {
            $session = $this->observe($this->send(['method' => 'POST', 'path' => '/api/auth/two-factor', 'body' => (object) ['code' => Totp::code($user['two_factor']['secret'], Carbon::now()->getTimestamp())]]));
        }

        if ($session['status'] !== 200 || ! in_array($session['body']->state ?? null, ['signed_in', 'two_factor_setup'], true)) {
            throw new RuntimeException(sprintf('%s could not sign in: %s', $actor['user'], json_encode($session['body'])));
        }

        Carbon::setTestNow(Carbon::instance($now));
    }

    /**
     * @return array<string, mixed>
     */
    public function user(string $username): array
    {
        foreach ($this->seed['users'] as $user) {
            if ($user['username'] === $username) {
                return $user;
            }
        }

        throw new RuntimeException(sprintf('The seed has no user "%s".', $username));
    }

    /**
     * Sends a case's request: the default headers by the path, the CSRF
     * token for anything but GET, placeholders filled in.
     *
     * @param  array<string, mixed>  $request
     */
    private function send(array $request): TestResponse
    {
        $method = strtoupper($request['method']);
        $api = str_starts_with($request['path'], '/api/');
        $headers = [
            'Accept' => $api ? 'application/json' : 'text/html,application/xhtml+xml',
            ...($api ? ['X-Requested-With' => 'XMLHttpRequest'] : []),
            'User-Agent' => $this->seed['client']['user_agent'],
        ];

        if ($method !== 'GET' && ($request['csrf'] ?? true) && $this->csrf !== null) {
            $headers['X-CSRF-TOKEN'] = $this->csrf;
        }

        $content = null;
        $files = [];

        if (array_key_exists('body', $request)) {
            $content = json_encode($this->fill($request['body']), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            $headers['Content-Type'] = 'application/json';
        }

        foreach ((array) ($request['multipart'] ?? []) as $field => $file) {
            $files[$field] = UploadedFile::fake()->createWithContent($file->filename, (string) base64_decode($file->base64, true));
        }

        foreach ((array) ($request['headers'] ?? []) as $name => $value) {
            $headers[$name] = $value;
        }

        $server = ['REMOTE_ADDR' => $this->seed['client']['ip']];

        foreach ($headers as $name => $value) {
            $key = strtoupper(str_replace('-', '_', $name));
            $server[$key === 'CONTENT_TYPE' ? $key : 'HTTP_'.$key] = $value;
        }

        $query = (array) ($request['query'] ?? []);
        $uri = self::ORIGIN.self::PANEL.($request['path'] === '/' ? '' : $request['path']).($query === [] ? '' : '?'.http_build_query($query));

        return $this->test->call($method, $uri, [], [], $files, $server, $content);
    }

    /**
     * A request value with its placeholders filled in: "<capture:name>"
     * is a value captured from an earlier answer, "<totp:name>" the
     * current code of the TOTP secret captured under that name.
     */
    private function fill(mixed $value): mixed
    {
        if (is_string($value) && preg_match('/^<(capture|totp):([A-Za-z0-9_]+)>$/', $value, $found) === 1) {
            $captured = $this->captures[$found[2]] ?? throw new RuntimeException(sprintf('Nothing was captured as "%s".', $found[2]));

            return $found[1] === 'capture' ? $captured : Totp::code((string) $captured, Carbon::now()->getTimestamp());
        }

        if ($value instanceof stdClass) {
            $filled = new stdClass;

            foreach (get_object_vars($value) as $key => $item) {
                $filled->{$key} = $this->fill($item);
            }

            return $filled;
        }

        return is_array($value) ? array_map($this->fill(...), $value) : $value;
    }

    /**
     * What a case compares of an answer: the status, the headers of
     * HEADERS it has, and the body: JSON as "body", an HTML shell's
     * bootstrap as "html", an image as "bytes", nothing as "empty".
     *
     * @return array<string, mixed>
     */
    public function observe(TestResponse $response): array
    {
        $base = $response->baseResponse;
        $content = $base instanceof StreamedResponse ? $response->streamedContent() : (string) $base->getContent();
        $headers = [];

        foreach (self::HEADERS as $name) {
            // Every policy counts: a browser enforces each one it receives.
            $value = $name === 'content-security-policy' && $base->headers->has($name)
                ? implode(', ', $base->headers->all($name))
                : $base->headers->get($name);

            if ($value !== null && ($name !== 'content-type' || ($content !== '' && ! $base->isRedirection()))) {
                $headers[$name] = self::header($name, $value);
            }
        }

        // The rate limit is part of the contract on a 429 only; the
        // shell's and the logo's caching only on them.
        if ($base->getStatusCode() !== 429) {
            unset($headers['x-ratelimit-limit'], $headers['x-ratelimit-remaining']);
        }

        $type = $headers['content-type'] ?? null;

        if (! in_array($type, ['text/html', 'image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/svg+xml'], true) || $base->getStatusCode() !== 200) {
            unset($headers['cache-control'], $headers['x-robots-tag'], $headers['x-content-type-options']);
        }

        $observed = ['status' => $base->getStatusCode(), 'headers' => $headers];

        if ($content === '') {
            $observed['empty'] = true;
        } elseif ($type === 'application/json') {
            $observed['body'] = json_decode($content, false, 512, JSON_THROW_ON_ERROR);
        } elseif ($type === 'text/html' && preg_match('~<script type="application/json" id="shieldon-panel-config"[^>]*>(.*?)</script>~s', $content, $found) === 1) {
            $observed['html'] = (object) ['bootstrap' => json_decode($found[1], false, 512, JSON_THROW_ON_ERROR)];
        } elseif (is_string($type) && str_starts_with($type, 'image/')) {
            $observed['bytes'] = (object) ['sha256' => hash('sha256', $content), 'length' => strlen($content)];
        }

        $token = $observed['body']->csrf_token ?? $observed['html']->bootstrap->csrfToken ?? null;

        if (is_string($token)) {
            $this->csrf = $token;
        }

        return $observed;
    }

    /**
     * A header as a case compares it: a media type without parameters,
     * a location without the scheme and host, Cache-Control's directives
     * lower-cased and sorted (they compare as a set), the
     * Content-Security-Policy headers' policies sorted (a set as well).
     */
    public static function header(string $name, string $value): string
    {
        return match ($name) {
            'content-type' => strtolower(trim(explode(';', $value)[0])),
            'location' => (string) preg_replace('~^[a-z]+://[^/]+~i', '', $value),
            'cache-control' => self::directives($value),
            'content-security-policy' => self::policies($value),
            default => $value,
        };
    }

    /**
     * Content-Security-Policy's policies, one per header or separated by
     * commas, in the one order a case holds them: trimmed, sorted, joined
     * by ", ".
     */
    public static function policies(string $value): string
    {
        $policies = array_values(array_filter(array_map(trim(...), explode(',', $value)), static fn (string $policy): bool => $policy !== ''));
        sort($policies, SORT_STRING);

        return implode(', ', $policies);
    }

    /**
     * Cache-Control's directives in the one order a case holds them:
     * lower-case, trimmed, sorted, joined by ", ".
     */
    public static function directives(string $value): string
    {
        $directives = array_values(array_filter(array_map(static fn (string $directive): string => strtolower(trim($directive)), explode(',', $value)), static fn (string $directive): bool => $directive !== ''));
        sort($directives, SORT_STRING);

        return implode(', ', $directives);
    }

    /**
     * The value at a dot path ("data.secret"; a list index is a number).
     */
    public static function at(mixed $value, string $path): mixed
    {
        foreach ($path === '' ? [] : explode('.', $path) as $part) {
            $value = match (true) {
                $value instanceof stdClass => $value->{$part} ?? null,
                is_array($value) => $value[(int) $part] ?? null,
                default => null,
            };
        }

        return $value;
    }

    /**
     * $value with every value at $path ("*" for any key or index)
     * replaced by $placeholder.
     */
    public static function replace(mixed $value, string $path, string $placeholder): mixed
    {
        return self::replaceAt($value, $path === '' ? [] : explode('.', $path), $placeholder);
    }

    /**
     * @param  list<string>  $parts
     */
    private static function replaceAt(mixed $value, array $parts, string $placeholder): mixed
    {
        if ($parts === []) {
            return $placeholder;
        }

        $part = array_shift($parts);

        if ($value instanceof stdClass) {
            $copy = clone $value;

            foreach (get_object_vars($copy) as $key => $item) {
                if ($part === '*' || (string) $key === $part) {
                    $copy->{$key} = self::replaceAt($item, $parts, $placeholder);
                }
            }

            return $copy;
        }

        if (is_array($value)) {
            foreach ($value as $index => $item) {
                if ($part === '*' || (string) $index === $part) {
                    $value[$index] = self::replaceAt($item, $parts, $placeholder);
                }
            }
        }

        return $value;
    }

    /**
     * What differs between an expected value and the one observed, by
     * path; nothing when they match. A placeholder matches any value of
     * the types it names ("<any:string|null>"), or any value at all
     * ("<any>", "<ecosystem>"). Objects match with the same keys in any
     * order, lists item by item.
     *
     * @return list<string>
     */
    public static function differences(mixed $expected, mixed $actual, string $at = '$'): array
    {
        if (is_string($expected) && preg_match(self::PLACEHOLDER, $expected, $found) === 1) {
            if (! isset($found[2])) {
                return [];
            }

            $types = explode('|', $found[2]);

            foreach ($types as $type) {
                if (! in_array($type, self::TYPES, true)) {
                    return [sprintf('%s: %s names an unknown type "%s"', $at, $expected, $type)];
                }
            }

            return in_array(self::type($actual), $types, true) || (self::type($actual) === 'integer' && in_array('number', $types, true))
                ? []
                : [sprintf('%s: %s expected, %s given', $at, $expected, self::type($actual))];
        }

        if ($expected instanceof stdClass && $actual instanceof stdClass) {
            $want = get_object_vars($expected);
            $got = get_object_vars($actual);
            $differences = [];

            foreach (array_diff_key($want, $got) as $key => $item) {
                $differences[] = sprintf('%s.%s: missing', $at, $key);
            }

            foreach (array_diff_key($got, $want) as $key => $item) {
                $differences[] = sprintf('%s.%s: not expected', $at, $key);
            }

            foreach (array_intersect_key($want, $got) as $key => $item) {
                array_push($differences, ...self::differences($item, $got[$key], $at.'.'.$key));
            }

            return $differences;
        }

        if (is_array($expected) && is_array($actual)) {
            if (count($expected) !== count($actual)) {
                return [sprintf('%s: %d items expected, %d given', $at, count($expected), count($actual))];
            }

            $differences = [];

            foreach ($expected as $index => $item) {
                array_push($differences, ...self::differences($item, $actual[$index], $at.'.'.$index));
            }

            return $differences;
        }

        return $expected === $actual ? [] : [sprintf('%s: %s expected, %s given', $at, self::show($expected), self::show($actual))];
    }

    private static function type(mixed $value): string
    {
        return match (true) {
            $value instanceof stdClass => 'object',
            is_array($value) => 'array',
            is_int($value) => 'integer',
            is_float($value) => 'number',
            is_bool($value) => 'boolean',
            is_string($value) => 'string',
            default => 'null',
        };
    }

    private static function show(mixed $value): string
    {
        return (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
    }

    /**
     * A case read from its file (objects as stdClass) in the form run()
     * takes: the actor, the steps and their requests as arrays, the
     * bodies as they were read.
     *
     * @return array{actor: array{user: string|null, sudo?: bool}, steps: list<array<string, mixed>>}
     */
    public static function frame(stdClass $case): array
    {
        /** @var array{user: string|null, sudo?: bool} $actor */
        $actor = (array) $case->actor;
        $steps = [];

        foreach ($case->steps as $step) {
            $steps[] = [...(array) $step, 'request' => (array) $step->request];
        }

        return ['actor' => $actor, 'steps' => $steps];
    }

    /**
     * $value with every field its schema marks x-shieldon-ecosystem
     * replaced by "<ecosystem>": what a port fills with its own values.
     * Of an anyOf, the first schema the value fits is followed.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $document  The document the $refs point into.
     */
    public static function ecosystem(mixed $value, array $schema, array $document, JsonSchemaSubset $check): mixed
    {
        while (isset($schema['$ref'])) {
            $schema = self::pointer($document, $schema['$ref']);
        }

        if (($schema['x-shieldon-ecosystem'] ?? false) === true) {
            return '<ecosystem>';
        }

        if (isset($schema['anyOf'])) {
            $plain = json_decode((string) json_encode($value), true);

            foreach ($schema['anyOf'] as $option) {
                if ($check->errors($plain, $option) === []) {
                    return self::ecosystem($value, $option, $document, $check);
                }
            }

            return $value;
        }

        if ($value instanceof stdClass) {
            $copy = clone $value;

            foreach (get_object_vars($copy) as $key => $item) {
                $child = $schema['properties'][$key] ?? (is_array($schema['additionalProperties'] ?? null) ? $schema['additionalProperties'] : null);

                if ($child !== null) {
                    $copy->{$key} = self::ecosystem($item, $child, $document, $check);
                }
            }

            return $copy;
        }

        if (is_array($value) && isset($schema['items'])) {
            return array_map(fn (mixed $item): mixed => self::ecosystem($item, $schema['items'], $document, $check), $value);
        }

        return $value;
    }

    /**
     * What a JSON pointer ("#/components/schemas/Rule") points to.
     *
     * @param  array<string, mixed>  $document
     * @return array<string, mixed>
     */
    public static function pointer(array $document, string $pointer): array
    {
        $node = $document;

        foreach (array_slice(explode('/', $pointer), 1) as $part) {
            $node = $node[str_replace(['~1', '~0'], ['/', '~'], $part)] ?? throw new RuntimeException(sprintf('%s points to nothing.', $pointer));
        }

        return is_array($node) ? $node : throw new RuntimeException(sprintf('%s is not a schema.', $pointer));
    }
}
