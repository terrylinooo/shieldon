<?php

declare(strict_types=1);

use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Components\Condition;
use Shieldon\Core\Contracts\EdgeHttp;
use Shieldon\Core\Contracts\EdgeStateRepository;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Edge\EdgeSyncResult;
use Shieldon\Core\Enums\AccessAction;
use Shieldon\Core\Enums\AccessResource;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\ComponentAction;
use Shieldon\Core\Enums\ComponentMatch;
use Shieldon\Core\Enums\ConditionField;
use Shieldon\Core\Enums\ConditionOperator;
use Shieldon\Core\Enums\EdgeExclusion;
use Shieldon\Core\Enums\FindingSeverity;
use Shieldon\Core\Enums\OrderProblem;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\Role;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Enums\SettingType;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Enums\StageSource;
use Shieldon\Core\Enums\TrialOutcome;
use Shieldon\Core\Enums\TrustedEdge;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\ApiStatus;
use Shieldon\Laravel\Enums\ApprovalStatus;
use Shieldon\Laravel\Enums\AuditActorType;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Enums\BanRefusal;
use Shieldon\Laravel\Enums\HealthStatus;
use Shieldon\Laravel\Enums\Locale;
use Shieldon\Laravel\Enums\McpStatus;
use Shieldon\Laravel\Enums\McpTool;
use Shieldon\Laravel\Enums\PanelAuthMode;
use Shieldon\Laravel\Enums\StorageStatus;
use Shieldon\Laravel\Http\Middleware\AuthorizePanel;
use Shieldon\Laravel\Http\Middleware\RequireConfirmation;
use Shieldon\Laravel\Http\Middleware\RequirePermission;
use Shieldon\Laravel\Http\Panel\AuditController;
use Shieldon\Laravel\Http\Panel\LogController;
use Shieldon\Tests\Core\Fakes\FakeCloudflare;
use Shieldon\Tests\Core\Fakes\LogoFiles;
use Shieldon\Tests\Laravel\Fixtures\JsonSchemaSubset;

/*
 * contracts/panel/openapi.json, the Panel API every port of the panel
 * serves: it documents each route registerPanel() registers, as the
 * routes are, and holds itself to the schema check its examples use.
 */

const PANEL_CONTRACT = __DIR__.'/../../contracts/panel/openapi.json';

/**
 * @return array<string, mixed>
 */
function panelContract(): array
{
    /** @var array<string, mixed> $document */
    $document = json_decode((string) file_get_contents(PANEL_CONTRACT), true, flags: JSON_THROW_ON_ERROR);

    return $document;
}

/**
 * Each operation of the document, by "METHOD /path".
 *
 * @param  array<string, mixed>  $document
 * @return array<string, array<string, mixed>>
 */
function contractOperations(array $document): array
{
    $operations = [];

    foreach ($document['paths'] as $path => $item) {
        foreach ($item as $method => $operation) {
            $operations[strtoupper($method).' '.$path] = $operation;
        }
    }

    return $operations;
}

/**
 * What each registered panel route needs, by "METHOD /path" under the
 * panel's path; an optional parameter ("{page?}") is the path with it
 * and the path without it. HEAD goes with GET.
 *
 * @return array<string, array{auth: string, permission: string|list<string>|null, sudo: bool, throttle: array{limit: int, minutes: int, bucket: string}|null, wheres: array<string, string>}>
 */
function panelRouteNeeds(): array
{
    $needs = [];

    foreach (Route::getRoutes()->getRoutes() as $route) {
        if (! str_starts_with((string) $route->getName(), 'shieldon.panel.')) {
            continue;
        }

        $middleware = $route->gatherMiddleware();
        $permissions = [];
        $throttle = null;

        foreach ($middleware as $name) {
            if (str_starts_with($name, RequirePermission::class.':')) {
                $permissions[] = substr($name, strlen(RequirePermission::class) + 1);
            }

            // The prefix names the counter: the routes that share one share it.
            if (str_starts_with($name, ThrottleRequests::class.':')) {
                [$limit, $minutes, $prefix] = [...explode(',', substr($name, strlen(ThrottleRequests::class) + 1)), ''];
                expect($prefix)->toStartWith('shieldon-', $name);
                $throttle = ['limit' => (int) $limit, 'minutes' => (int) $minutes, 'bucket' => substr($prefix, strlen('shieldon-'))];
            }
        }

        $need = [
            'auth' => match (true) {
                in_array(AuthorizePanel::class, $middleware, true) => 'signed_in',
                in_array(AuthorizePanel::class.':'.AuthorizePanel::SETUP, $middleware, true) => 'setup',
                default => 'guest',
            },
            'permission' => match (count($permissions)) {
                0 => null,
                1 => $permissions[0],
                default => $permissions,
            },
            'sudo' => in_array(RequireConfirmation::class, $middleware, true),
            'throttle' => $throttle,
            'wheres' => $route->wheres,
        ];

        $uri = substr($route->uri(), strlen('shieldon'));
        $paths = preg_match('~/\{(\w+)\?\}~', $uri, $optional) === 1
            ? [str_replace($optional[0], '', $uri), str_replace($optional[0], '/{'.$optional[1].'}', $uri)]
            : [$uri];

        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            foreach ($paths as $path) {
                $needs[$method.' '.($path === '' ? '/' : $path)] = $need;
            }
        }
    }

    ksort($needs);

    return $needs;
}

/**
 * Every node of $node with its JSON pointer.
 *
 * @param  array<array-key, mixed>  $node
 * @return Generator<string, array<array-key, mixed>>
 */
function contractNodes(array $node, string $at = '#'): Generator
{
    yield $at => $node;

    foreach ($node as $key => $value) {
        if (is_array($value)) {
            yield from contractNodes($value, $at.'/'.str_replace(['~', '/'], ['~0', '~1'], (string) $key));
        }
    }
}

/**
 * What a JSON pointer of the document points to; null for nothing.
 *
 * @param  array<string, mixed>  $document
 */
function contractAt(array $document, string $pointer): mixed
{
    $node = $document;

    foreach (array_slice(explode('/', $pointer), 1) as $part) {
        $part = str_replace(['~1', '~0'], ['/', '~'], $part);

        if (! is_array($node) || ! array_key_exists($part, $node)) {
            return null;
        }

        $node = $node[$part];
    }

    return $node;
}

/**
 * Every schema of the document, by JSON pointer: the components', the
 * parameters' and the bodies', and those inside them. Examples, enums and
 * defaults are values, not schemas.
 *
 * @param  array<array-key, mixed>  $node
 * @return Generator<string, array<array-key, mixed>>
 */
function contractSchemas(array $node, string $at = '#', bool $schema = false): Generator
{
    $pointer = static fn (string|int $key): string => $at.'/'.str_replace(['~', '/'], ['~0', '~1'], (string) $key);

    if ($schema) {
        yield $at => $node;

        foreach (['items', 'additionalProperties'] as $key) {
            if (isset($node[$key]) && is_array($node[$key])) {
                yield from contractSchemas($node[$key], $pointer($key), true);
            }
        }

        foreach (['properties', 'anyOf'] as $key) {
            foreach (is_array($node[$key] ?? null) ? $node[$key] : [] as $name => $child) {
                yield from contractSchemas($child, $pointer($key).'/'.str_replace(['~', '/'], ['~0', '~1'], (string) $name), true);
            }
        }

        return;
    }

    foreach ($node as $key => $value) {
        if (! is_array($value) || in_array($key, ['example', 'examples', 'enum', 'default'], true)) {
            continue;
        }

        $isSchema = $key === 'schema' || ($at === '#/components/schemas');

        yield from contractSchemas($value, $pointer($key), $isSchema);
    }
}

/**
 * Each media type of the document, the shared responses' and the
 * requests' included, by where it is.
 *
 * @param  array<string, mixed>  $document
 * @return array<string, array{media: array<string, mixed>, type: string, success: bool}>
 */
function contractMedia(array $document): array
{
    $found = [];
    $add = function (string $where, array $content, bool $success) use (&$found): void {
        foreach ($content as $type => $media) {
            $found[$where.' '.$type] = ['media' => $media, 'type' => $type, 'success' => $success];
        }
    };

    foreach ($document['components']['responses'] as $name => $response) {
        $add('responses.'.$name, $response['content'] ?? [], false);
    }

    foreach (contractOperations($document) as $where => $operation) {
        $add($where.' body', $operation['requestBody']['content'] ?? [], true);

        foreach ($operation['responses'] as $status => $response) {
            $add($where.' '.$status, $response['content'] ?? [], str_starts_with((string) $status, '2'));
        }
    }

    return $found;
}

describe('the routes', function () {
    it('are each documented as they are registered, and nothing else is', function () {
        $routes = panelRouteNeeds();
        $documented = [];

        foreach (contractOperations(panelContract()) as $key => $operation) {
            $documented[$key] = [
                'auth' => $operation['x-shieldon-auth'],
                'permission' => $operation['x-shieldon-permission'],
                'sudo' => $operation['x-shieldon-sudo'],
                'throttle' => $operation['x-shieldon-throttle'],
            ];
        }

        ksort($documented);
        $registered = array_map(static fn (array $need): array => array_diff_key($need, ['wheres' => true]), $routes);

        // Both ways: a route left out, or an operation no route serves, fails.
        expect(array_keys($documented))->toBe(array_keys($registered))
            ->and($documented)->toBe($registered)
            ->and($registered)->toHaveCount(67)
            ->and(collect(Route::getRoutes()->getRoutes())->filter(fn ($route) => str_starts_with((string) $route->getName(), 'shieldon.panel.')))->toHaveCount(66);
    });

    it('share a rate limit only where the routes share its counter', function () {
        $buckets = [];

        foreach (contractOperations(panelContract()) as $operation) {
            if ($operation['x-shieldon-throttle'] !== null) {
                ['bucket' => $bucket, 'limit' => $limit, 'minutes' => $minutes] = $operation['x-shieldon-throttle'];
                $buckets[$bucket][$operation['operationId']] = $limit.'/'.$minutes;
            }
        }

        foreach ($buckets as $bucket => $limits) {
            expect(array_unique($limits))->toHaveCount(1, $bucket)
                ->and($bucket)->toMatch('/^[a-z][a-z-]+$/');
        }

        expect(array_map('array_keys', array_filter($buckets, static fn (array $limits): bool => count($limits) > 1)))->toBe([
            'edge-blocklist' => ['addToEdgeBlocklist', 'removeFromEdgeBlocklist'],
            'edge-ranges' => ['addEdgeRanges', 'removeEdgeRanges', 'resetEdgeRanges'],
            'approvals' => ['approveApproval', 'rejectApproval'],
        ]);
    });

    it('take the path parameters the routes take, held to their constraints', function () {
        $routes = panelRouteNeeds();

        foreach (contractOperations(panelContract()) as $key => $operation) {
            preg_match_all('~\{(\w+)\}~', explode(' ', $key)[1], $names);
            $parameters = array_column(array_filter($operation['parameters'] ?? [], static fn (array $parameter): bool => $parameter['in'] === 'path'), null, 'name');

            expect(array_keys($parameters))->toEqualCanonicalizing($names[1], $key);

            foreach ($parameters as $name => $parameter) {
                $where = $routes[$key]['wheres'][$name];

                expect($parameter['required'])->toBeTrue($key)
                    ->and(isset($parameter['schema']['enum']) ? implode('|', $parameter['schema']['enum']) : $parameter['schema']['pattern'])
                    ->toBe(isset($parameter['schema']['enum']) ? $where : '^('.$where.')$', $key.' '.$name);
            }

            // A parameter that may hold a slash is a catch-all, and says so.
            $catchAll = array_filter($parameters, static fn (array $parameter): bool => str_contains($routes[$key]['wheres'][$parameter['name']], '/'));

            expect($operation['x-shieldon-path-catch-all'] ?? false)->toBe($catchAll !== [], $key);
        }
    });
});

describe('the operations', function () {
    it('keep the ids later stages name files by', function () {
        $ids = array_map(static fn (array $operation): string => $operation['operationId'], contractOperations(panelContract()));
        ksort($ids);
        $frozen = [
            'GET /login' => 'getLoginPage',
            'GET /api/auth/session' => 'getSession',
            'POST /api/auth/login' => 'login',
            'POST /api/auth/two-factor' => 'verifyTwoFactor',
            'POST /api/auth/logout' => 'logout',
            'POST /api/auth/confirm' => 'confirmPassword',
            'GET /api/account' => 'getAccount',
            'POST /api/account/two-factor' => 'beginTwoFactor',
            'DELETE /api/account/two-factor' => 'disableTwoFactor',
            'POST /api/account/two-factor/confirm' => 'confirmTwoFactor',
            'GET /api/dashboard' => 'getDashboard',
            'GET /api/rules' => 'listRules',
            'POST /api/rules' => 'createRule',
            'GET /api/rules/{ip}' => 'getRule',
            'PUT /api/rules/{ip}' => 'updateRule',
            'DELETE /api/rules/{ip}' => 'deleteRule',
            'GET /api/logs' => 'listLogs',
            'GET /api/audit' => 'listAudit',
            'GET /api/edge' => 'getEdge',
            'POST /api/edge/test/{provider}' => 'testEdgeProvider',
            'POST /api/edge/sync' => 'syncEdge',
            'GET /api/edge/blocklist/{provider}' => 'getEdgeBlocklist',
            'POST /api/edge/blocklist' => 'addToEdgeBlocklist',
            'POST /api/edge/blocklist/remove' => 'removeFromEdgeBlocklist',
            'GET /api/edge/ranges' => 'listEdgeRanges',
            'GET /api/edge/ranges/{edge}' => 'getEdgeRanges',
            'POST /api/edge/ranges/{edge}' => 'addEdgeRanges',
            'DELETE /api/edge/ranges/{edge}' => 'removeEdgeRanges',
            'GET /api/edge/ranges/{edge}/check' => 'checkEdgeRange',
            'POST /api/edge/ranges/{edge}/reset' => 'resetEdgeRanges',
            'POST /api/edge/ranges/{edge}/refresh' => 'refreshEdgeRanges',
            'GET /api/components' => 'getPipeline',
            'POST /api/components' => 'createComponent',
            'PUT /api/components/pipeline' => 'arrangePipeline',
            'DELETE /api/components/pipeline' => 'resetPipeline',
            'POST /api/components/pipeline/check' => 'checkPipeline',
            'POST /api/components/trial' => 'trialPipeline',
            'GET /api/components/probes' => 'getProbes',
            'POST /api/components/probes/test' => 'testProbe',
            'PUT /api/components/{id}' => 'updateComponent',
            'DELETE /api/components/{id}' => 'deleteComponent',
            'GET /api/settings' => 'getSettings',
            'PUT /api/settings' => 'updateSettings',
            'GET /api/system' => 'getSystem',
            'POST /api/system/network-checks' => 'runNetworkChecks',
            'POST /api/logo' => 'uploadLogo',
            'DELETE /api/logo' => 'deleteLogo',
            'PUT /api/account/password' => 'changePassword',
            'POST /api/account/two-factor/recovery-codes' => 'regenerateRecoveryCodes',
            'GET /api/api-keys' => 'listApiKeys',
            'POST /api/api-keys' => 'createApiKey',
            'DELETE /api/api-keys/{id}' => 'revokeApiKey',
            'GET /api/docs' => 'getApiDocs',
            'GET /api/docs/openapi.json' => 'getRestOpenApi',
            'GET /api/approvals' => 'listApprovals',
            'POST /api/approvals/{id}/approve' => 'approveApproval',
            'POST /api/approvals/{id}/reject' => 'rejectApproval',
            'GET /api/users' => 'listUsers',
            'POST /api/users' => 'createUser',
            'PUT /api/users/two-factor-policy' => 'updateTwoFactorPolicy',
            'PUT /api/users/{id}' => 'updateUser',
            'DELETE /api/users/{id}' => 'deleteUser',
            'PUT /api/users/{id}/password' => 'setUserPassword',
            'DELETE /api/users/{id}/two-factor' => 'resetUserTwoFactor',
            'GET /logo' => 'getLogo',
            'GET /' => 'getShellHome',
            'GET /{page}' => 'getShellPage',
        ];
        ksort($frozen);

        // Renaming one is a major change: change this list with the version.
        expect($ids)->toBe($frozen);
    });

    it('have unique ids a port can name a file by', function () {
        $ids = array_column(contractOperations(panelContract()), 'operationId');

        expect($ids)->toHaveCount(67)
            ->and(array_unique($ids))->toHaveCount(67);

        foreach ($ids as $id) {
            expect($id)->toMatch('/^[a-z][A-Za-z0-9]{2,63}$/');
        }
    });

    it('say who may call them, and answer what that implies', function () {
        $tags = array_column(panelContract()['tags'], 'name');

        foreach (contractOperations(panelContract()) as $key => $operation) {
            [$method] = explode(' ', $key);
            $statuses = array_map('strval', array_keys($operation['responses']));
            $changes = $operation['x-shieldon-state-changing'];

            expect($operation['tags'])->toHaveCount(1)
                ->and($tags)->toContain($operation['tags'][0])
                ->and($operation['summary'])->toBeString()->not->toBe('')
                ->and($operation['x-shieldon-auth'])->toBeIn(['guest', 'setup', 'signed_in'])
                ->and($operation['x-shieldon-sudo'])->toBeBool()
                ->and($changes)->toBeBool()
                ->and(array_filter($statuses, static fn (string $status): bool => str_starts_with($status, '2')))->not->toBe([], $key)
                // Only POST, PUT and DELETE change anything, and each carries the CSRF token.
                ->and($operation['security'])->toBe($method === 'GET' ? [['session' => []]] : [['session' => [], 'csrf' => []]], $key);

            if ($method === 'GET') {
                expect($changes)->toBeFalse($key);
            } else {
                expect($statuses)->toContain('419');
            }

            if ($operation['x-shieldon-permission'] !== null) {
                expect($statuses)->toContain('403');
            }

            if ($operation['x-shieldon-sudo']) {
                expect($statuses)->toContain('423');
            }

            if ($operation['x-shieldon-throttle'] !== null) {
                expect($statuses)->toContain('429');
            }

            if ($operation['x-shieldon-auth'] !== 'guest') {
                expect(array_intersect(['401', '302'], $statuses))->not->toBe([], $key);
            }
        }
    });
});

describe('the document', function () {
    it('is OpenAPI 3.1 JSON, pretty-printed as the REST API\'s is, with LF line ends', function () {
        $raw = (string) file_get_contents(PANEL_CONTRACT);
        $document = panelContract();

        expect($raw)->not->toContain("\r")
            ->and($raw)->toEndWith("}\n")
            ->and($raw)->toBe(json_encode(json_decode($raw), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n")
            ->and($document['openapi'])->toBe('3.1.0')
            ->and($document['info']['title'])->toBe('Shieldon Panel API')
            ->and($document['servers'][0]['variables']['panelPath']['default'])->toBe('shieldon');
    });

    it('stays out of the Composer package, and names its version in the changelog', function () {
        $attributes = (string) file_get_contents(__DIR__.'/../../.gitattributes');
        $changelog = (string) file_get_contents(dirname(PANEL_CONTRACT).'/CHANGELOG.md');

        expect($attributes)->toMatch('~^/contracts export-ignore$~m')
            ->and(preg_match('~^## (\S+)~m', $changelog, $latest))->toBe(1)
            ->and($latest[1])->toBe(panelContract()['info']['version'])
            ->and(panelContract()['info']['version'])->toMatch('/^\d+\.\d+\.\d+$/');
    });

    it('holds the log and audit filters to the times the server takes', function () {
        $document = panelContract();
        $check = new JsonSchemaSubset($document);

        foreach ([LogController::class => '/api/logs', AuditController::class => '/api/audit'] as $controller => $path) {
            $regex = (string) (new ReflectionClassConstant($controller, 'ISO_8601'))->getValue();
            $filters = array_filter($document['paths'][$path]['get']['parameters'], static fn (array $parameter): bool => in_array($parameter['name'], ['since', 'until'], true));

            expect($filters)->toHaveCount(2);

            foreach ($filters as $filter) {
                expect('/'.$filter['schema']['pattern'].'/')->toBe($regex, $path.' '.$filter['name']);

                foreach (['2026-12-01', '2026-12-01T08:30', '2026-12-01T08:30:00.123456Z', '2026-12-01T08:30:00+0800', '2026-12-01T08:30:00+08:00'] as $time) {
                    expect($check->errors($time, $filter['schema']))->toBe([], $time);
                }

                foreach (['tomorrow', '2026-12-01 08:30', '2026-12-01T08:30:00.1234567Z'] as $time) {
                    expect($check->errors($time, $filter['schema']))->toHaveCount(1, $time);
                }
            }
        }
    });

    it('points only at what it holds', function () {
        $document = panelContract();
        $refs = 0;

        foreach (contractNodes($document) as $at => $node) {
            if (isset($node['$ref']) && is_string($node['$ref'])) {
                $refs++;

                expect($node['$ref'])->toStartWith('#/components/', $at)
                    ->and(contractAt($document, $node['$ref']))->toBeArray($at.' → '.$node['$ref']);
            }
        }

        expect($refs)->toBeGreaterThan(100);
    });

    it('closes every object that names its properties, as the check reads it', function () {
        $objects = 0;

        foreach (contractSchemas(panelContract()) as $at => $schema) {
            if (isset($schema['properties'])) {
                $objects++;

                // A standard validator takes an object without it as open.
                expect($schema)->toHaveKey('additionalProperties', message: $at);
            }

            if (isset($schema['$ref'])) {
                expect(array_keys($schema))->toBe(['$ref'], $at);
            }
        }

        expect($objects)->toBeGreaterThan(100);
    });

    it('uses no schema keyword the check does not know, beside its own x- extensions', function () {
        $document = panelContract();
        $schemas = array_values($document['components']['schemas']);

        foreach (contractNodes($document) as $node) {
            foreach (['schema'] as $key) {
                if (isset($node[$key]) && is_array($node[$key]) && ! array_is_list($node[$key])) {
                    $schemas[] = $node[$key];
                }
            }
        }

        foreach ($schemas as $schema) {
            $unknown = array_filter(
                array_diff(JsonSchemaSubset::keywords($schema), JsonSchemaSubset::KEYWORDS),
                static fn (string $keyword): bool => ! str_starts_with($keyword, 'x-shieldon-'),
            );

            expect($unknown)->toBe([], json_encode($schema, JSON_UNESCAPED_SLASHES));
        }
    });

    it('gives every JSON body, shared error and request an example that fits its schema', function () {
        $document = panelContract();
        $check = new JsonSchemaSubset($document);
        $examples = 0;

        foreach (contractMedia($document) as $where => ['media' => $media, 'type' => $type, 'success' => $success]) {
            $values = [];

            foreach ($media['examples'] ?? [] as $name => $named) {
                expect($named['summary'])->toBeString()->not->toBe('', $where.':'.$name);
                $values[$where.':'.$name] = $named['value'];
            }

            if (array_key_exists('example', $media)) {
                $values[$where] = $media['example'];
            }

            // Only an image's body goes without one.
            if (! str_starts_with($type, 'image/') && $type !== 'multipart/form-data') {
                expect($values)->not->toBe([], $where);
            }

            foreach ($values as $at => $value) {
                $examples++;

                if ($success && $type === 'application/json') {
                    expect($value)->toBeArray($at)->not->toBe([], $at);
                }

                expect($check->errors($value, $media['schema']))->toBe([], $at);
            }
        }

        // The defaults of the parameters and the examples of the schemas too.
        foreach (contractNodes($document) as $at => $node) {
            if (isset($node['in'], $node['schema']['default'])) {
                expect($check->errors($node['schema']['default'], $node['schema']))->toBe([], $at);
            }
        }

        foreach ($document['components']['schemas'] as $name => $schema) {
            foreach ($schema['examples'] ?? [] as $example) {
                $examples++;

                expect($check->errors($example, $schema))->toBe([], $name);
            }
        }

        expect($examples)->toBeGreaterThan(90);
    });

    it('says what a port puts in each field that depends on its runtime', function () {
        $marked = [];

        foreach (contractNodes(panelContract()) as $at => $node) {
            if (array_key_exists('x-shieldon-ecosystem', $node)) {
                $marked[] = $at;

                expect($node['x-shieldon-ecosystem'])->toBeTrue($at)
                    ->and($node['description'] ?? '')->not->toBe('', $at);
            }
        }

        expect($marked)->toContain(
            '#/components/schemas/SystemRow/properties/value',
            '#/components/schemas/SystemRow/properties/command',
            '#/components/schemas/SystemInfo/properties/config_file',
            '#/components/schemas/PipelineStage/properties/class',
            '#/components/schemas/PipelineStage/properties/description',
            '#/components/schemas/ShellBootstrap/properties/appName',
            '#/components/securitySchemes/session',
            '#/components/schemas/McpInfo/properties/status',
            '#/components/schemas/ApiDocs/properties/api/properties/status',
            '#/components/schemas/ApiDocs/properties/mcp/properties/status',
        );
    });

    it('lists every word of the frontend about the PHP package, in the order of its English', function () {
        $english = (string) file_get_contents(__DIR__.'/../../resources/panel/src/i18n/en.ts');
        $readme = (string) file_get_contents(dirname(PANEL_CONTRACT).'/README.md');
        $readme = explode('## The shell bootstrap', explode("### The frontend's own words", $readme)[1])[0];

        preg_match_all("~^  '([^']+)':\\s+'((?:[^'\\\\]|\\\\.)*)',\$~m", $english, $entries, PREG_SET_ORDER);
        preg_match_all('~^\| `([a-zA-Z_.]+)` \| [^|]+ \| [^|]+ \|$~m', $readme, $listed);

        $keys = array_column($entries, 1);
        // The scanner probes' paths (.env) are the catalogue's, the same in every port.
        $php = array_values(array_diff(array_column(array_filter($entries, static fn (array $entry): bool => preg_match('~artisan|shieldon:[a-z]|config/[a-z]+\.php|\.env\b|SHIELDON_|Laravel|laravel/|TrustProxies|x-shieldon::|TrustedBotRule|\bPHP\b|shieldon\.[a-z_]+\.[a-z_]|viewShieldon|cached routes|[Rr]outes cached|[Cc]onfiguration cached|bound in place~', $entry[2]) === 1), 1), ['stage.probes.description', 'choice.dotfiles']));

        expect(count($keys))->toBeGreaterThan(1000)
            ->and(array_diff($php, $listed[1]))->toBe([])
            ->and(array_diff($listed[1], $keys))->toBe([])
            ->and($listed[1])->toBe(array_values(array_intersect($keys, $listed[1])));
    });

    it('lists every word about the PHP package the components write themselves', function () {
        $readme = (string) file_get_contents(dirname(PANEL_CONTRACT).'/README.md');
        $readme = explode('## The shell bootstrap', explode("### The frontend's own words", $readme)[1])[0];
        $found = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../../resources/panel/src', FilesystemIterator::SKIP_DOTS)) as $file) {
            if (! str_ends_with((string) $file, '.tsx') || str_contains((string) $file, '.test.')) {
                continue;
            }

            foreach (file((string) $file) ?: [] as $line) {
                // Comments name the PHP package freely: only what the page draws counts.
                if (preg_match('~^\s*(\*|/\*|//)~', $line) === 1) {
                    continue;
                }

                // A string literal, or the text of a JSX element.
                preg_match_all('~\'([^\'\n]*)\'|"([^"\n]*)"|>([^<>{}\n]+)<~', $line, $matches, PREG_SET_ORDER);

                foreach ($matches as $match) {
                    $text = trim(implode('', array_slice($match, 1)));

                    if (preg_match('~artisan|shieldon:[a-z]|config/[a-z]+\.php|\.env\b|Laravel|laravel/|composer |viewShieldon~', $text) === 1) {
                        $found[] = $text;
                    }
                }
            }
        }

        // The scanner probes' path to try first (/.env) is the catalogue's, the same in every port.
        $found = array_values(array_unique(array_diff($found, ['/.env'])));
        sort($found);

        expect($found)->toBe(['composer require laravel/mcp', 'config/shieldon.php', 'php artisan shieldon:admin create']);

        foreach ($found as $text) {
            expect($readme)->toContain('`'.$text.'`');
        }

        expect($readme)->toContain('Three such texts are written in the components');
    });

    it('lists the values the server knows', function (string $pointer, array $values) {
        $enum = contractAt(panelContract(), $pointer);

        expect($enum)->toBeArray($pointer)
            ->and(array_values(array_filter($enum, static fn (mixed $value): bool => $value !== null)))->toBe($values);
    })->with(function (): array {
        $values = static fn (string $enum): array => array_map(static fn (BackedEnum $case): string|int => $case->value, $enum::cases());
        $schemas = '#/components/schemas/';

        return [
            'Reason' => [$schemas.'Reason/enum', $values(Reason::class)],
            'LogAction' => [$schemas.'LogAction/enum', $values(Action::class)],
            'RuleType' => [$schemas.'RuleType/enum', $values(RuleType::class)],
            'EdgeExclusion' => [$schemas.'EdgeExclusion/enum', $values(EdgeExclusion::class)],
            'AuditEvent' => [$schemas.'AuditEvent/enum', $values(AuditEvent::class)],
            'Permission' => [$schemas.'Permission/enum', Permissions::all()->toArray()],
            'Role' => [$schemas.'Role/enum', $values(Role::class)],
            'Locale' => [$schemas.'Locale/enum', $values(Locale::class)],
            'Session.mode' => [$schemas.'Session/properties/mode/enum', $values(PanelAuthMode::class)],
            'AuditActor.type' => [$schemas.'AuditActor/properties/type/enum', $values(AuditActorType::class)],
            'OrderFinding.problem' => [$schemas.'OrderFinding/properties/problem/enum', $values(OrderProblem::class)],
            'OrderFinding.severity' => [$schemas.'OrderFinding/properties/severity/enum', $values(FindingSeverity::class)],
            'ComponentCondition.field' => [$schemas.'ComponentCondition/properties/field/enum', $values(ConditionField::class)],
            'ComponentCondition.operator' => [$schemas.'ComponentCondition/properties/operator/enum', $values(ConditionOperator::class)],
            'ComponentInput.match' => [$schemas.'ComponentInput/properties/match/enum', $values(ComponentMatch::class)],
            'ComponentInput.action' => [$schemas.'ComponentInput/properties/action/enum', $values(ComponentAction::class)],
            'Pipeline methods' => [$schemas.'Pipeline/properties/conditions/properties/methods/items/enum', Condition::METHODS],
            'PipelineStage.kind' => [$schemas.'PipelineStage/properties/kind/enum', $values(StageKind::class)],
            'PipelineStage.source' => [$schemas.'PipelineStage/properties/source/enum', $values(StageSource::class)],
            'PipelineStage.cost' => [$schemas.'PipelineStage/properties/cost/enum', $values(StageCost::class)],
            'TrialResult outcome' => [$schemas.'TrialResult/properties/steps/items/properties/outcome/enum', $values(TrialOutcome::class)],
            'Setting.type' => [$schemas.'Setting/properties/type/enum', $values(SettingType::class)],
            'MatrixRow.resource' => [$schemas.'MatrixRow/properties/resource/enum', $values(AccessResource::class)],
            'MatrixRow.actions' => [$schemas.'MatrixRow/properties/actions/items/enum', $values(AccessAction::class)],
            'StorageEntry.status' => [$schemas.'StorageEntry/properties/status/enum', $values(StorageStatus::class)],
            'health check status' => [$schemas.'SystemInfo/properties/health/properties/checks/items/properties/status/enum', $values(HealthStatus::class)],
            'Approval.status' => [$schemas.'Approval/properties/status/enum', $values(ApprovalStatus::class)],
            'Approval.tool' => [$schemas.'Approval/properties/tool/enum', $values(AgentWrite::class)],
            'McpTool.name' => [$schemas.'McpTool/properties/name/enum', $values(McpTool::class)],
            'McpInfo.status' => [$schemas.'McpInfo/properties/status/enum', $values(McpStatus::class)],
            'ApiDocs api status' => [$schemas.'ApiDocs/properties/api/properties/status/enum', $values(ApiStatus::class)],
            'ApiDocs hard limits' => [$schemas.'ApiDocs/properties/mcp/properties/hard_limits/items/enum', $values(BanRefusal::class)],
            'EdgeRangesSummary.edge' => [$schemas.'EdgeRangesSummary/properties/edge/enum', $values(TrustedEdge::class)],
            'listAudit resource' => ['#/paths/~1api~1audit/get/parameters/1/schema/enum', AuditEvent::resources()],
        ];
    });
});

describe('the schema check', function () {
    it('takes a value that fits one of anyOf, and refuses one that fits none', function () {
        $check = new JsonSchemaSubset(panelContract());
        $nullableAccount = ['anyOf' => [['$ref' => '#/components/schemas/Account'], ['type' => 'null']]];
        $example = contractAt(panelContract(), '#/paths/~1api~1account/get/responses/200/content/application~1json/example');

        expect($check->errors(null, $nullableAccount))->toBe([])
            ->and($check->errors($example['data'], $nullableAccount))->toBe([])
            ->and($check->errors('admin', $nullableAccount))->toBe(['$: "admin" fits none of anyOf'])
            ->and($check->shapeErrors($example['data'], $example['data'], $nullableAccount))->toBe([])
            ->and($check->shapeErrors([...$example['data'], 'extra' => 1], $example['data'], $nullableAccount))->toBe([])
            ->and($check->shapeErrors(['id' => 1], $example['data'], ['anyOf' => [['type' => 'object', 'properties' => ['id' => ['type' => 'integer']]]]]))
            ->toHaveCount(count($example['data']) - 1);
    });

    it('holds a string to its pattern, unanchored unless the pattern says', function () {
        $check = new JsonSchemaSubset([]);

        expect($check->errors('a~b', ['pattern' => '^a\\~b$']))->toBe([])
            ->and($check->errors('a/b', ['pattern' => '^a/b$']))->toBe([])
            ->and($check->errors('ab', ['pattern' => '^a\\~b$']))->toHaveCount(1);

        expect($check->errors('203.0.113.9', ['type' => 'string', 'pattern' => '^([0-9A-Fa-f:.]{2,45})$']))->toBe([])
            ->and($check->errors('zz', ['type' => 'string', 'pattern' => '^([0-9A-Fa-f:.]{2,45})$']))->toBe(['$: "zz" does not match ^([0-9A-Fa-f:.]{2,45})$'])
            ->and($check->errors('a~b', ['pattern' => '~']))->toBe([])
            ->and($check->errors(12, ['pattern' => '^x$']))->toBe([]);
    });
});

describe('the answers', function () {
    beforeEach(function () {
        Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
        config()->set('hashing.bcrypt.rounds', 4);
        app()->instance(EdgeHttp::class, new FakeCloudflare);
        config()->set('shieldon.edge.drivers', 'cloudflare');
        config()->set('shieldon.edge.providers.cloudflare', ['api_token' => FakeCloudflare::TOKEN, 'account_id' => FakeCloudflare::ACCOUNT, 'list_id' => FakeCloudflare::LIST]);
    });

    afterEach(function () {
        Carbon::setTestNow();
    });

    it('are the ones the document gives, with the status codes it lists', function () {
        $document = panelContract();
        $check = new JsonSchemaSubset($document);
        $operations = array_column(contractOperations($document), null, 'operationId');
        $now = Carbon::now()->toDateTimeImmutable();
        $owner = app(Accounts::class)->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
        $rules = app(RuleRepository::class);
        $rules->save(Rule::deny('203.0.113.9', Reason::ManualBan, $now));
        $rules->save(Rule::allow('203.0.113.10', $now));
        $rules->save(Rule::deny('203.0.113.11', Reason::MinutelyLimit, $now, $now->modify('+1 hour')));
        app(LogRepository::class)->append(new LogEntry('203.0.113.9', Action::Deny, Reason::ScanProbe, $now, '/.env', 'GET', '/.env', 'curl/8.5.0'));
        app(EdgeStateRepository::class)->record(new EdgeSyncResult('cloudflare', 'Cloudflare', false, added: 1, held: ['203.0.113.9/32', '9.9.9.9/32']), $now);

        // Two writes an agent asked for, waiting for a person.
        [, $token] = app(ApiKeys::class)->create($owner, 'careful agent', Permissions::of(['rules:view', 'rules:create']), 30, requiresApproval: true);

        foreach (['1.0.0.50', '1.0.0.51'] as $ip) {
            $this->postJson('/shieldon/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call', 'params' => ['name' => 'ban_ip', 'arguments' => (object) ['ip' => $ip]]],
                ['Authorization' => 'Bearer '.$token, 'Accept' => 'application/json, text/event-stream'])->assertOk();
        }

        $seen = [];
        $call = function (string $id, string $method, string $uri, array $body = [], array $files = []) use ($operations, $check, $document, &$seen): TestResponse {
            $response = $files === []
                ? $this->json($method, '/shieldon'.$uri, $body)
                : $this->post('/shieldon'.$uri, $files, ['Accept' => 'application/json']);
            $status = (string) $response->status();
            $documented = $operations[$id]['responses'][$status] ?? null;
            $seen[] = $id.' '.$status;

            expect($documented)->not->toBeNull($id.' answered '.$status.': '.$response->getContent());

            if (isset($documented['$ref'])) {
                $documented = contractAt($document, $documented['$ref']);
            }

            $schema = $documented['content']['application/json']['schema'] ?? null;

            expect($schema === null ? [] : $check->errors($response->json(), $schema))->toBe([], $id.' '.$status);

            return $response;
        };

        $call('getSession', 'GET', '/api/auth/session');
        $call('getDashboard', 'GET', '/api/dashboard');
        $call('login', 'POST', '/api/auth/login', ['username' => 'admin', 'password' => 'not the password']);
        $call('login', 'POST', '/api/auth/login', ['username' => 'admin', 'password' => 'correct horse battery']);
        $call('getSession', 'GET', '/api/auth/session');
        $call('confirmPassword', 'POST', '/api/auth/confirm', ['password' => 'not the password']);
        $call('confirmPassword', 'POST', '/api/auth/confirm', ['password' => 'correct horse battery']);
        $call('getAccount', 'GET', '/api/account');
        $call('beginTwoFactor', 'POST', '/api/account/two-factor');
        $call('confirmTwoFactor', 'POST', '/api/account/two-factor/confirm', ['code' => '000000']);
        $call('regenerateRecoveryCodes', 'POST', '/api/account/two-factor/recovery-codes');
        $call('disableTwoFactor', 'DELETE', '/api/account/two-factor');
        $call('getDashboard', 'GET', '/api/dashboard');

        $call('listRules', 'GET', '/api/rules');
        $call('listRules', 'GET', '/api/rules?ip=nope');
        $call('createRule', 'POST', '/api/rules', ['ip' => '192.0.2.44', 'type' => 'deny', 'seconds' => 60]);
        $call('createRule', 'POST', '/api/rules', ['ip' => '192.0.2.44', 'type' => 'deny']);
        $call('getRule', 'GET', '/api/rules/203.0.113.9');
        $call('getRule', 'GET', '/api/rules/192.0.2.99');
        $call('updateRule', 'PUT', '/api/rules/192.0.2.44', ['type' => 'allow']);
        $call('deleteRule', 'DELETE', '/api/rules/192.0.2.44');
        $call('deleteRule', 'DELETE', '/api/rules/192.0.2.44');
        $call('listLogs', 'GET', '/api/logs');
        $call('listLogs', 'GET', '/api/logs?since=tomorrow');
        $call('listAudit', 'GET', '/api/audit');

        $call('getEdge', 'GET', '/api/edge');
        $call('testEdgeProvider', 'POST', '/api/edge/test/cloudflare');
        $call('testEdgeProvider', 'POST', '/api/edge/test/aws');
        $call('getEdgeBlocklist', 'GET', '/api/edge/blocklist/cloudflare');
        $call('getEdgeBlocklist', 'GET', '/api/edge/blocklist/cloudflare?view=excluded');
        $call('getEdgeBlocklist', 'GET', '/api/edge/blocklist/aws');
        $call('addToEdgeBlocklist', 'POST', '/api/edge/blocklist', ['ip' => '192.0.2.60']);
        $call('addToEdgeBlocklist', 'POST', '/api/edge/blocklist', ['ip' => '192.0.2.60']);
        $call('addToEdgeBlocklist', 'POST', '/api/edge/blocklist', ['ip' => '192.0.2.0/24']);
        $call('removeFromEdgeBlocklist', 'POST', '/api/edge/blocklist/remove', ['addresses' => ['192.0.2.60', '192.0.2.61'], 'keep_ban' => false]);
        $call('removeFromEdgeBlocklist', 'POST', '/api/edge/blocklist/remove', ['addresses' => ['203.0.113.9'], 'keep_ban' => true]);
        $call('syncEdge', 'POST', '/api/edge/sync');
        $call('listEdgeRanges', 'GET', '/api/edge/ranges');
        $call('getEdgeRanges', 'GET', '/api/edge/ranges/aws?per_page=2');
        $call('checkEdgeRange', 'GET', '/api/edge/ranges/cloudflare/check?ip=103.21.244.1');
        $call('checkEdgeRange', 'GET', '/api/edge/ranges/cloudflare/check?ip=nope');
        $call('addEdgeRanges', 'POST', '/api/edge/ranges/cloudflare', ['ranges' => ['1.0.0.0/24']]);
        $call('addEdgeRanges', 'POST', '/api/edge/ranges/cloudflare', ['ranges' => ['nope']]);
        $call('removeEdgeRanges', 'DELETE', '/api/edge/ranges/cloudflare', ['ranges' => ['1.0.0.0/24']]);
        $call('resetEdgeRanges', 'POST', '/api/edge/ranges/cloudflare/reset');
        $call('refreshEdgeRanges', 'POST', '/api/edge/ranges/google/refresh');

        $conditions = [['field' => 'path', 'operator' => 'prefix', 'value' => '/old-admin', 'header' => null, 'negate' => false]];
        $component = $call('createComponent', 'POST', '/api/components', ['name' => 'Old admin', 'description' => '', 'match' => 'all', 'action' => 'deny', 'conditions' => $conditions])->json('data.id');
        $call('createComponent', 'POST', '/api/components', ['name' => 'Old admin', 'match' => 'all', 'action' => 'deny', 'conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => 'old']]]);
        $pipeline = $call('getPipeline', 'GET', '/api/components');
        $order = array_column($pipeline->json('stages'), 'id');
        $call('checkPipeline', 'POST', '/api/components/pipeline/check', ['order' => $order, 'disabled' => []]);
        $call('arrangePipeline', 'PUT', '/api/components/pipeline', ['order' => $order, 'disabled' => [], 'version' => 'stale']);
        $call('arrangePipeline', 'PUT', '/api/components/pipeline', ['order' => array_reverse($order), 'disabled' => []]);
        $call('arrangePipeline', 'PUT', '/api/components/pipeline', ['order' => $order, 'disabled' => [], 'version' => $pipeline->json('version')]);
        $call('updateComponent', 'PUT', '/api/components/'.$component, ['name' => 'Old admin', 'match' => 'all', 'action' => 'challenge', 'conditions' => $conditions]);
        $call('updateComponent', 'PUT', '/api/components/999', ['name' => 'Old admin', 'match' => 'all', 'action' => 'challenge', 'conditions' => $conditions]);
        $call('trialPipeline', 'POST', '/api/components/trial', ['ip' => '203.0.113.77', 'path' => '/.env', 'headers' => ['accept' => '*/*']]);
        $call('getProbes', 'GET', '/api/components/probes');
        $call('testProbe', 'POST', '/api/components/probes/test', ['path' => '/.env']);
        $call('testProbe', 'POST', '/api/components/probes/test', ['path' => 'no-slash']);
        $call('deleteComponent', 'DELETE', '/api/components/'.$component, ['version' => str_repeat('0', 65)]);
        $call('deleteComponent', 'DELETE', '/api/components/'.$component);
        $call('resetPipeline', 'DELETE', '/api/components/pipeline', ['version' => 42]);
        $call('resetPipeline', 'DELETE', '/api/components/pipeline');

        $call('getSettings', 'GET', '/api/settings');
        $call('updateSettings', 'PUT', '/api/settings', ['values' => ['captcha.driver' => 'pow', 'edge.providers.aws.secret_access_key' => 'EXAMPLE-not-a-secret'], 'forget' => []]);
        $call('updateSettings', 'PUT', '/api/settings', ['values' => ['captcha.driver' => 'nope'], 'forget' => []]);
        $call('getSystem', 'GET', '/api/system');
        $call('runNetworkChecks', 'POST', '/api/system/network-checks');
        $call('uploadLogo', 'POST', '/api/logo', files: ['logo' => UploadedFile::fake()->createWithContent('logo.png', LogoFiles::png())]);
        $call('uploadLogo', 'POST', '/api/logo', files: ['logo' => UploadedFile::fake()->createWithContent('logo.txt', 'not an image')]);
        $call('deleteLogo', 'DELETE', '/api/logo');

        $key = $call('createApiKey', 'POST', '/api/api-keys', ['name' => 'deploy-bot', 'scopes' => ['rules:view'], 'expires_in_days' => 30])->json('data.id');
        $call('createApiKey', 'POST', '/api/api-keys', ['name' => 'deploy-bot', 'scopes' => ['users:view']]);
        $call('listApiKeys', 'GET', '/api/api-keys');
        $call('revokeApiKey', 'DELETE', '/api/api-keys/'.$key);
        $call('revokeApiKey', 'DELETE', '/api/api-keys/999');
        $call('getApiDocs', 'GET', '/api/docs?locale=zh_TW');
        $call('getRestOpenApi', 'GET', '/api/docs/openapi.json');

        [$second, $first] = array_column($call('listApprovals', 'GET', '/api/approvals')->json('data'), 'id');
        $call('approveApproval', 'POST', '/api/approvals/'.$first.'/approve');
        $call('approveApproval', 'POST', '/api/approvals/'.$first.'/approve');
        $call('rejectApproval', 'POST', '/api/approvals/'.$second.'/reject');
        $call('rejectApproval', 'POST', '/api/approvals/999/reject');
        $call('listApprovals', 'GET', '/api/approvals?status=all');

        $user = $call('createUser', 'POST', '/api/users', ['username' => 'viewer', 'name' => 'Vic Viewer', 'password' => 'correct horse battery', 'role' => 'viewer'])->json('data.id');
        $call('createUser', 'POST', '/api/users', ['username' => 'viewer', 'password' => 'correct horse battery', 'role' => 'viewer']);
        $call('listUsers', 'GET', '/api/users');
        $call('updateUser', 'PUT', '/api/users/'.$user, ['name' => 'Vic Viewer', 'role' => 'operator']);
        $call('updateUser', 'PUT', '/api/users/'.$owner->id, ['name' => 'Ada Admin', 'role' => 'viewer']);
        $call('setUserPassword', 'PUT', '/api/users/'.$user.'/password', ['password' => 'short']);
        $call('setUserPassword', 'PUT', '/api/users/'.$user.'/password', ['password' => 'another long passphrase']);
        $call('resetUserTwoFactor', 'DELETE', '/api/users/'.$user.'/two-factor');
        $call('updateTwoFactorPolicy', 'PUT', '/api/users/two-factor-policy', ['roles' => ['admin']]);
        $call('deleteUser', 'DELETE', '/api/users/'.$owner->id);
        $call('deleteUser', 'DELETE', '/api/users/'.$user);
        $call('deleteUser', 'DELETE', '/api/users/'.$user);

        $call('changePassword', 'PUT', '/api/account/password', ['current_password' => 'not the password', 'password' => 'x', 'password_confirmation' => 'x']);
        $call('changePassword', 'PUT', '/api/account/password', ['current_password' => 'correct horse battery', 'password' => 'another long passphrase', 'password_confirmation' => 'another long passphrase']);

        // Sudo mode runs out.
        Carbon::setTestNow(Carbon::now()->addMinutes(16));
        $call('createUser', 'POST', '/api/users', ['username' => 'viewer', 'password' => 'correct horse battery', 'role' => 'viewer']);
        $call('logout', 'POST', '/api/auth/logout');
        $call('verifyTwoFactor', 'POST', '/api/auth/two-factor', ['code' => '123456']);

        // Each call answered as the document says; this is the tour taken.
        expect($seen)->toBe([
            'getSession 200', 'getDashboard 401', 'login 422', 'login 200', 'getSession 200', 'confirmPassword 422', 'confirmPassword 200',
            'getAccount 200', 'beginTwoFactor 200', 'confirmTwoFactor 422', 'regenerateRecoveryCodes 422', 'disableTwoFactor 204',
            'getDashboard 200', 'listRules 200', 'listRules 422', 'createRule 201', 'createRule 409', 'getRule 200', 'getRule 404',
            'updateRule 200', 'deleteRule 204', 'deleteRule 404', 'listLogs 200', 'listLogs 422', 'listAudit 200', 'getEdge 200',
            'testEdgeProvider 200', 'testEdgeProvider 200', 'getEdgeBlocklist 200', 'getEdgeBlocklist 200', 'getEdgeBlocklist 404',
            'addToEdgeBlocklist 201', 'addToEdgeBlocklist 409', 'addToEdgeBlocklist 422', 'removeFromEdgeBlocklist 200', 'removeFromEdgeBlocklist 200',
            'syncEdge 200', 'listEdgeRanges 200', 'getEdgeRanges 200', 'checkEdgeRange 200', 'checkEdgeRange 422', 'addEdgeRanges 200',
            'addEdgeRanges 422', 'removeEdgeRanges 200', 'resetEdgeRanges 200', 'refreshEdgeRanges 422', 'createComponent 201',
            'createComponent 422', 'getPipeline 200', 'checkPipeline 200', 'arrangePipeline 409', 'arrangePipeline 422', 'arrangePipeline 200',
            'updateComponent 200', 'updateComponent 404', 'trialPipeline 200', 'getProbes 200', 'testProbe 200', 'testProbe 422',
            'deleteComponent 422', 'deleteComponent 204', 'resetPipeline 422', 'resetPipeline 200', 'getSettings 200', 'updateSettings 200', 'updateSettings 422', 'getSystem 200',
            'runNetworkChecks 200', 'uploadLogo 200', 'uploadLogo 422', 'deleteLogo 200', 'createApiKey 201', 'createApiKey 422',
            'listApiKeys 200', 'revokeApiKey 204', 'revokeApiKey 404', 'getApiDocs 200', 'getRestOpenApi 200', 'listApprovals 200',
            'approveApproval 200', 'approveApproval 409', 'rejectApproval 200', 'rejectApproval 404', 'listApprovals 200', 'createUser 201',
            'createUser 422', 'listUsers 200', 'updateUser 200', 'updateUser 422', 'setUserPassword 422', 'setUserPassword 204',
            'resetUserTwoFactor 204', 'updateTwoFactorPolicy 200', 'deleteUser 422', 'deleteUser 204', 'deleteUser 404', 'changePassword 422',
            'changePassword 200', 'createUser 423', 'logout 200', 'verifyTwoFactor 401',
        ]);
    });
    it('serve the shell pages with the bootstrap the document describes, and the logo as an image', function () {
        $check = new JsonSchemaSubset(panelContract());
        $bootstrap = ['$ref' => '#/components/schemas/ShellBootstrap'];
        $read = function (TestResponse $response) use ($check, $bootstrap): array {
            $response->assertOk()
                ->assertHeader('Cache-Control', 'no-store, private')
                ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
                ->assertSee('<div id="shieldon-panel">', false);

            expect((string) $response->headers->get('Content-Type'))->toStartWith('text/html')
                ->and(preg_match('~<script type="application/json" id="shieldon-panel-config">(.*?)</script>~s', (string) $response->getContent(), $found))->toBe(1);

            $config = json_decode($found[1], true, flags: JSON_THROW_ON_ERROR);

            expect($check->errors($config, $bootstrap))->toBe([]);

            return $config;
        };
        app(Accounts::class)->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);

        // A guest gets the login page, and is sent there from every other page.
        expect($read($this->get('/shieldon/login'))['logo'])->toBe(['url' => null, 'custom' => false, 'max_bytes' => 262144]);
        $this->get('/shieldon/rules')->assertRedirect('http://localhost/shieldon/login');
        $this->get('/shieldon/logo')->assertRedirect('http://localhost/shieldon/login');
        $this->getJson('/shieldon/logo')->assertUnauthorized()->assertJsonPath('reason', 'unauthenticated');

        $this->postJson('/shieldon/api/auth/login', ['username' => 'admin', 'password' => 'correct horse battery'])->assertOk();
        $this->get('/shieldon/logo')->assertNotFound();
        $this->post('/shieldon/api/logo', ['logo' => UploadedFile::fake()->createWithContent('logo.png', LogoFiles::png())], ['Accept' => 'application/json'])->assertOk();

        foreach (['/shieldon', '/shieldon/edge/blocklist/cloudflare'] as $page) {
            $config = $read($this->get($page));

            expect($config['basePath'])->toBe('/shieldon')
                ->and($config['apiPath'])->toBe('/shieldon/api')
                ->and($config['logo']['custom'])->toBeTrue();
        }

        $this->get((string) $config['logo']['url'])->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, private')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/shieldon/not-a-page')->assertNotFound();
    });
});
