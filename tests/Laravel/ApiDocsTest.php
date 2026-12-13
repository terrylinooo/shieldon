<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Agents\McpCatalog;
use Shieldon\Laravel\Agents\McpEndpoint;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Enums\ApiStatus;
use Shieldon\Laravel\Enums\BanRefusal;
use Shieldon\Laravel\Enums\Locale;
use Shieldon\Laravel\Enums\McpTool;
use Shieldon\Laravel\Http\Api\ApiEndpoint;
use Shieldon\Laravel\Http\Api\OpenApi;
use Shieldon\Laravel\Http\Api\OpenApiExamples;
use Shieldon\Laravel\Http\Panel\DocsTranslator;
use Shieldon\Tests\Laravel\Fixtures\JsonSchemaSubset;

beforeEach(function () {
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    config()->set('hashing.bcrypt.rounds', 4);
    $this->accounts = app(Accounts::class);
    $this->owner = $this->accounts->create('admin', 'Ada Admin', 'correct horse battery', Role::Owner);
});

afterEach(function () {
    Carbon::setTestNow();
});

function docsSignIn(object $test, string $username = 'admin', string $password = 'correct horse battery'): void
{
    $test->postJson('/shieldon/api/auth/login', ['username' => $username, 'password' => $password])->assertOk();
}

describe('who may read the API docs', function () {
    it('refuses a guest', function (string $uri) {
        $this->getJson($uri)->assertUnauthorized();
    })->with(['/shieldon/api/docs', '/shieldon/api/docs/openapi.json']);

    it('refuses an account without api_keys:view', function (string $uri) {
        $this->accounts->create('viewer', 'Vic Viewer', 'correct horse battery', Role::Viewer);
        docsSignIn($this, 'viewer');

        $this->getJson($uri)->assertForbidden()->assertJsonPath('permission', 'api_keys:view');
    })->with(['/shieldon/api/docs', '/shieldon/api/docs/openapi.json']);

    it('is not there in gate mode, where there are no keys and no API', function (string $uri) {
        config()->set('shieldon.panel.auth', 'gate');
        Gate::define('viewShieldon', fn (GenericUser $user): bool => true);

        $this->actingAs(new GenericUser(['id' => 1]))->getJson($uri)->assertNotFound();
    })->with(['/shieldon/api/docs', '/shieldon/api/docs/openapi.json']);

    it('is not open to an API key: the REST API serves its own copy', function () {
        [, $token] = app(ApiKeys::class)->create($this->owner, 'agent', Permissions::of(ApiKeys::SCOPES), 30);

        $this->getJson('/shieldon/api/docs/openapi.json', ['Authorization' => 'Bearer '.$token])->assertUnauthorized();
    });

    it('serves the SPA\'s docs pages', function () {
        docsSignIn($this);

        expect(app('router')->getRoutes()->match(request()->create('/shieldon/api-docs'))->getName())->toBe('shieldon.panel.shell')
            ->and(app('router')->getRoutes()->match(request()->create('/shieldon/api-docs/mcp'))->getName())->toBe('shieldon.panel.shell');
    });
});

describe('the REST API\'s document', function () {
    it('is the document the API serves, with this install\'s URL, as committed in docs', function () {
        docsSignIn($this);
        $response = $this->getJson('/shieldon/api/docs/openapi.json')->assertOk();

        expect($response->json())->toBe(OpenApi::document('http://localhost/shieldon/api/v1'))
            ->and($response->json('servers'))->toBe([['url' => 'http://localhost/shieldon/api/v1']]);

        // Byte for byte the committed copy, but for the server's URL.
        $served = str_replace('"url": "http://localhost/shieldon/api/v1"', '"url": "/shieldon/api/v1"', (string) $response->getContent())."\n";

        expect($served)->toBe(file_get_contents(__DIR__.'/../../docs/3.x/openapi.json'));
    });

    it('says where the API is and whether it is there', function () {
        docsSignIn($this);

        $this->getJson('/shieldon/api/docs')->assertOk()
            ->assertJsonPath('api', ['status' => 'available', 'url' => 'http://localhost/shieldon/api/v1', 'version' => OpenApi::VERSION]);

        config()->set('shieldon.api.enabled', false);

        $this->getJson('/shieldon/api/docs')->assertJsonPath('api.status', 'disabled');
    });
});

describe('the REST API\'s examples', function () {
    /**
     * Each JSON body of the document, the shared errors and the requests
     * included: where it is, its schema and its example (null for none),
     * each named example on its own ("where:name").
     *
     * @return array<string, array{schema: array<string, mixed>, example: mixed, success: bool}>
     */
    function documentBodies(array $document): array
    {
        $bodies = [];
        $add = function (string $where, ?array $content, bool $success) use (&$bodies): void {
            $json = $content['application/json'] ?? null;

            if ($json === null) {
                return;
            }

            foreach ($json['examples'] ?? [] as $name => $named) {
                expect($named['summary'])->toBeString()->not->toBe('');
                $bodies[$where.':'.$name] = ['schema' => $json['schema'], 'example' => $named['value'], 'success' => $success];
            }

            if (! isset($json['examples'])) {
                $bodies[$where] = ['schema' => $json['schema'], 'example' => $json['example'] ?? null, 'success' => $success];
            }
        };

        foreach ($document['components']['responses'] as $name => $response) {
            $add('responses.'.$name, $response['content'] ?? null, false);
        }

        foreach ($document['paths'] as $path => $item) {
            foreach ($item as $method => $operation) {
                if ($method === 'parameters') {
                    continue;
                }

                $add(strtoupper($method).' '.$path.' body', $operation['requestBody']['content'] ?? null, true);

                foreach ($operation['responses'] as $status => $response) {
                    $add(strtoupper($method).' '.$path.' '.$status, $response['content'] ?? null, str_starts_with((string) $status, '2'));
                }
            }
        }

        return $bodies;
    }

    it('gives every answer with a body, every shared error and every request an example that fits its schema', function () {
        $document = OpenApi::document();
        $schema = new JsonSchemaSubset($document);
        $bodies = documentBodies($document);

        expect(count($bodies))->toBeGreaterThan(25);

        foreach ($bodies as $where => $body) {
            // An answer's example is never an empty object or list.
            if ($body['success']) {
                expect($body['example'])->toBeArray($where)->not->toBe([], $where);
            }

            expect($body['example'])->not->toBeNull($where)
                ->and($schema->errors($body['example'], $body['schema']))->toBe([], $where);
        }

        // Each shared error once, in the shape ApiResponses gives it.
        expect(array_keys($document['components']['responses']))->toBe(['Unauthenticated', 'Forbidden', 'NotFound', 'Conflict', 'Invalid', 'Throttled']);
    });

    it('uses no keyword the check does not know', function () {
        $document = OpenApi::document();
        $schemas = [
            ...array_values($document['components']['schemas']),
            ...array_column(documentBodies($document), 'schema'),
            ...array_column(array_values($document['components']['parameters']), 'schema'),
        ];

        foreach ($schemas as $schema) {
            expect(array_diff(JsonSchemaSubset::keywords($schema), JsonSchemaSubset::KEYWORDS))->toBe([]);
        }
    });

    it('refuses a $ref that leads back to itself', function () {
        $loop = new JsonSchemaSubset(['components' => ['schemas' => [
            'A' => ['$ref' => '#/components/schemas/B'],
            'B' => ['$ref' => '#/components/schemas/A'],
        ]]]);

        $loop->errors(1, ['$ref' => '#/components/schemas/A']);
    })->throws(LogicException::class, '#/components/schemas/A leads back to itself.');

    it('catches an example that breaks its schema', function () {
        $document = OpenApi::document();
        $schema = new JsonSchemaSubset($document);
        $rule = ['$ref' => '#/components/schemas/Rule'];
        $good = OpenApiExamples::ban();

        expect($schema->errors($good, $rule))->toBe([])
            ->and($schema->errors([...$good, 'type' => 'block'], $rule))->toBe(['$.type: "block" is not one of the enum'])
            ->and($schema->errors([...$good, 'created_at' => '2026-12-01 08:30'], $rule))->toBe(['$.created_at: "2026-12-01 08:30" is not an ISO 8601 date-time'])
            ->and($schema->errors([...$good, 'created_at' => '2026-02-30T08:30:00+00:00'], $rule))->toHaveCount(1)
            ->and($schema->errors([...$good, 'seconds_left' => '60'], $rule))->toBe(['$.seconds_left: string is not integer|null'])
            ->and($schema->errors([...$good, 'colour' => 'red'], $rule))->toBe(['$.colour: not in the schema'])
            ->and($schema->errors(['error' => ['message' => 'x']], ['$ref' => '#/components/schemas/Error']))->toBe(['$.error: "code" is required'])
            ->and($schema->errors(['error' => ['code' => 'invalid', 'message' => 'x', 'fields' => ['ip' => [1]]]], ['$ref' => '#/components/schemas/Error']))->toBe(['$.error.fields.ip[0]: integer is not string'])
            ->and($schema->errors(['addresses' => [], 'keep_ban' => true], $document['paths']['/edge/blocklist/remove']['post']['requestBody']['content']['application/json']['schema']))->toBe(['$.addresses: fewer than 1 items'])
            ->and($schema->errors(['type' => 'deny', 'seconds' => 0], $document['paths']['/rules/{ip}']['put']['requestBody']['content']['application/json']['schema']))->toBe(['$.seconds: 0 is below 1'])
            ->and($schema->errors(1.5, ['type' => 'number', 'maximum' => 1]))->toBe(['$: 1.5 is above 1'])
            ->and($schema->errors(str_repeat('a', 65), ['type' => 'string', 'maxLength' => 64]))->toBe(['$: longer than 64'])
            ->and($schema->errors(['a', 'b'], ['type' => 'array', 'maxItems' => 1]))->toBe(['$: more than 1 items'])
            ->and($schema->errors(['x' => 1], ['type' => 'object', 'additionalProperties' => false]))->toBe(['$.x: not in the schema'])
            ->and($schema->errors(['x' => 1], ['type' => 'object']))->toBe([])
            ->and($schema->errors(['a' => 1, 'x' => 'more'], ['type' => 'object', 'properties' => ['a' => ['type' => 'integer']], 'additionalProperties' => true]))->toBe([])
            ->and($schema->errors(3.0, ['type' => 'integer']))->toBe(['$: number is not integer'])
            ->and($schema->errors(3, ['type' => 'number']))->toBe([]);
    });

    it('catches an answer whose shape is not the example\'s', function () {
        $schema = new JsonSchemaSubset(OpenApi::document());
        $page = OpenApi::document()['paths']['/rules']['get']['responses']['200']['content']['application/json']['schema'];
        $example = OpenApiExamples::rules();
        $answer = $example;
        unset($answer['data'][0]['attempts']);
        $answer['data'][0]['note'] = 'new';
        $answer['meta']['total'] = '57';

        expect($schema->shapeErrors($example, $example, $page))->toBe([])
            ->and($schema->shapeErrors($answer, $example, $page))->toBe([
                '$.data[0].note: in the answer, not in the example',
                '$.data[0].attempts: in the example, not in the answer',
            ])
            // Every item of the answer, not only its first.
            ->and($schema->shapeErrors(['data' => [$example['data'][1], ['ip' => '192.0.2.1']], 'meta' => $example['meta']], $example, $page))->toContain('$.data[1].type: in the example, not in the answer')
            ->and($schema->shapeErrors(['data' => 'x', 'meta' => []], $example, $page))->toBe(['$.data: string in the answer, array in the example'])
            // A map's keys, an open object's, null and an empty list are data.
            ->and($schema->shapeErrors(['problems' => ['aws' => 'x']], ['problems' => ['azure' => 'y']], ['type' => 'object', 'properties' => ['problems' => ['type' => 'object', 'additionalProperties' => ['type' => 'string']]]]))->toBe([])
            ->and($schema->shapeErrors(['edge' => null, 'list' => []], ['edge' => ['state' => 'pending'], 'list' => [1]], ['type' => 'object', 'properties' => ['edge' => [], 'list' => []]]))->toBe([])
            ->and($schema->shapeErrors(['value' => 3600], ['value' => ['a']], ['type' => 'object', 'properties' => ['value' => ['type' => ['integer', 'array', 'null']]]]))->toBe([]);
    });
});

describe('the docs in the panel\'s language', function () {
    it('leaves the examples as the API answers, in any language', function () {
        $document = app(DocsTranslator::class)->translate(OpenApi::document(), 'zh_TW');
        $json = fn (string $path, string $method, string $status): array => $document['paths'][$path][$method]['responses'][$status]['content']['application/json'];
        $removes = $json('/edge/blocklist/remove', 'post', '200')['examples'];

        // The prose around them is translated; the data inside is not.
        expect($json('/openapi.json', 'get', '200')['example'])->toBe(OpenApiExamples::openApi())
            ->and($json('/openapi.json', 'get', '200')['example']['tags'][0]['description'])->toBe('The key in use.')
            ->and($removes['lifted']['value'])->toBe(OpenApiExamples::edgeRemoves()['lifted']['value'])
            ->and($removes['lifted']['summary'])->not->toBe(OpenApiExamples::edgeRemoves()['lifted']['summary'])
            ->and($document['components']['parameters']['since']['schema']['examples'])->toBe(['2026-12-01T00:00:00+08:00'])
            ->and($document['tags'][0]['description'])->toBe('目前使用的金鑰。')
            ->and(DocsTranslator::texts(['example' => ['description' => 'a'], 'examples' => ['b' => ['summary' => 'c', 'value' => ['title' => 'd']]], 'properties' => ['example' => ['description' => 'e']]]))->toBe(['c', 'e']);
    });

    it('has every text of the document and the tools in each language, and nothing else', function () {
        $catalog = app(McpCatalog::class)->toArray();
        $texts = array_values(array_unique([
            ...DocsTranslator::texts(OpenApi::document('http://localhost/shieldon/api/v1')),
            ...DocsTranslator::texts($catalog),
        ]));
        $translator = app(DocsTranslator::class);

        expect($texts)->toContain('Ban an IP address', McpTool::INSTRUCTIONS, 'The key in use.');

        foreach (array_diff(Locale::values(), ['en']) as $locale) {
            $dictionary = $translator->dictionary($locale);

            // Without the JSON Schema builder (before Laravel 12.41) the
            // inputs' texts are not served, but are still translated.
            expect($catalog['schemas'] ? array_keys($dictionary) : array_intersect(array_keys($dictionary), $texts))
                ->toEqualCanonicalizing($texts, $locale);

            foreach ($dictionary as $english => $translation) {
                // The `code` and the paragraphs come through.
                expect(substr_count($translation, '`'))->toBe(substr_count($english, '`'), "{$locale}: {$english}")
                    ->and(substr_count($translation, "\n\n"))->toBe(substr_count($english, "\n\n"), "{$locale}: {$english}");
            }
        }

        // English is the docs' own.
        expect($translator->dictionary('en'))->toBe([]);
    });

    it('serves the document and the tools with their prose in the language asked for', function () {
        docsSignIn($this);
        $english = OpenApi::document('http://localhost/shieldon/api/v1');

        $document = $this->getJson('/shieldon/api/docs/openapi.json?locale=zh_TW')->assertOk()->json();

        expect($document['info']['description'])->toStartWith('每個請求都要帶上')
            ->and($document['paths']['/rules']['post']['summary'] ?? null)->not->toBe($english['paths']['/rules']['post']['summary'] ?? null)
            ->and(array_keys($document['paths']))->toBe(array_keys($english['paths']))
            ->and($document['servers'])->toBe($english['servers'])
            ->and(DocsTranslator::texts($document))->not->toContain('The key in use.');

        $mcp = $this->getJson('/shieldon/api/docs?locale=ja')->assertOk()->json('mcp');

        expect($mcp['tools'][0]['name'])->toBe('get_dashboard')
            ->and($mcp['tools'][0]['title'])->toBe('ダッシュボードを取得')
            ->and($mcp['tools'][0]['scopes'])->toBe(['dashboard:view'])
            ->and($mcp['instructions'])->not->toBe(McpTool::INSTRUCTIONS)
            ->and($mcp['url'])->toBe('http://localhost/shieldon/mcp');
    });

    it('serves English for English, a language it does not speak, or no language', function (mixed $locale) {
        docsSignIn($this);
        $query = $locale === null ? '' : '?'.http_build_query(['locale' => $locale]);

        expect($this->getJson('/shieldon/api/docs/openapi.json'.$query)->assertOk()->json())
            ->toBe(OpenApi::document('http://localhost/shieldon/api/v1'))
            ->and($this->getJson('/shieldon/api/docs'.$query)->assertOk()->json('mcp.instructions'))->toBe(McpTool::INSTRUCTIONS);
    })->with([
        'English' => 'en',
        'unknown' => 'klingon',
        'a path' => '../en',
        'a list' => [['zh_TW']],
        'none' => null,
    ]);
});

describe('the MCP server\'s tools', function () {
    it('are the tools the server lists, with the same schemas and descriptions', function () {
        docsSignIn($this);
        [, $token] = app(ApiKeys::class)->create($this->owner, 'agent', Permissions::of(ApiKeys::SCOPES), 30);
        $served = $this->postJson('/shieldon/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list', 'params' => (object) []], [
            'Accept' => 'application/json, text/event-stream',
            'Authorization' => 'Bearer '.$token,
        ])->json('result.tools');

        $mcp = $this->getJson('/shieldon/api/docs')->assertOk()->json('mcp');

        expect($mcp['status'])->toBe('available')
            ->and($mcp['url'])->toBe('http://localhost/shieldon/mcp')
            ->and($mcp['installed'])->toBeTrue()
            ->and($mcp['transport'])->toBe('streamable-http')
            ->and($mcp['instructions'])->toBe(McpTool::INSTRUCTIONS)
            ->and($mcp['schemas'])->toBeTrue()
            ->and($mcp['hard_limits'])->toBe(array_map(fn (BanRefusal $refusal): string => $refusal->value, BanRefusal::cases()))
            ->and(array_column($mcp['tools'], 'name'))->toBe(array_column($served, 'name'));

        foreach ($mcp['tools'] as $i => $tool) {
            expect($tool['title'])->toBe($served[$i]['title'])
                ->and($tool['description'])->toBe($served[$i]['description'])
                ->and($tool['input_schema'])->toEqual($served[$i]['inputSchema'])
                ->and($tool['scopes'])->toBe(McpTool::from($tool['name'])->permissions());
        }

        $ban = collect($mcp['tools'])->firstWhere('name', 'ban_ip');
        $check = collect($mcp['tools'])->firstWhere('name', 'check_ip');

        expect($ban)->toMatchArray(['writes' => true, 'dry_run' => true, 'approval' => true, 'scopes' => ['rules:create']])
            ->and($ban['input_schema']['required'])->toBe(['ip'])
            ->and(array_keys($ban['input_schema']['properties']))->toBe(['ip', 'seconds', 'note', 'dry_run'])
            ->and($check)->toMatchArray(['writes' => false, 'dry_run' => false, 'approval' => false]);
    });

    it('are listed with their schemas when the server is off or laravel/mcp is missing', function () {
        $catalog = fn (bool $installed, ?Closure $routed = null): array => (new McpCatalog(new McpEndpoint(app('config'), app('url'), $installed, $routed), true))->toArray();

        $missing = $catalog(false);
        $unrouted = $catalog(true, fn (): bool => false);
        config()->set('shieldon.mcp.enabled', false);
        $off = $catalog(true);

        expect($off['status'])->toBe('disabled')
            ->and($missing['status'])->toBe('not_installed')
            ->and($missing['installed'])->toBeFalse()
            ->and($unrouted['status'])->toBe('not_routed')
            ->and(count($off['tools']))->toBe(count(McpTool::cases()))
            ->and(count($missing['tools']))->toBe(count(McpTool::cases()))
            ->and($missing['schemas'])->toBeTrue()
            ->and($missing['tools'][3]['input_schema']['required'])->toBe(['ip'])
            ->and($missing['tools'][0]['input_schema']['properties'])->toEqual((object) []);
    });

    it('are listed without schemas on a Laravel without the JSON Schema builder, which says so', function () {
        docsSignIn($this);
        app()->bind(McpCatalog::class, fn (): McpCatalog => new McpCatalog(app(McpEndpoint::class), false));

        $mcp = $this->getJson('/shieldon/api/docs')->assertOk()->json('mcp');

        expect($mcp['schemas'])->toBeFalse()
            ->and(array_column($mcp['tools'], 'input_schema'))->each->toBeNull()
            ->and($mcp['tools'][0]['description'])->toBe(McpTool::GetDashboard->description());
    });
});

describe('the REST API\'s state', function () {
    it('follows the sign-in mode', function () {
        $status = fn (): ApiStatus => app(ApiEndpoint::class)->status();

        expect($status())->toBe(ApiStatus::Available);

        config()->set('shieldon.panel.auth', 'gate');
        expect($status())->toBe(ApiStatus::Gate);

        // A bad mode is the System page's checks' to report.
        config()->set('shieldon.panel.auth', 'open');
        expect($status())->toBe(ApiStatus::Available);

        // With cached routes the cache decides: see SystemTest.
    });
});

describe('the account menu in gate mode', function () {
    beforeEach(function () {
        config()->set('shieldon.panel.auth', 'gate');
    });

    it('names the app\'s user, with the e-mail address under the name', function () {
        Gate::define('viewShieldon', fn (GenericUser $user): bool => true);

        $this->actingAs(new GenericUser(['id' => 7, 'name' => ' Grace Hopper ', 'email' => 'grace@example.com']))
            ->getJson('/shieldon/api/auth/session')
            ->assertJsonPath('app_user', ['name' => 'Grace Hopper', 'detail' => 'grace@example.com']);

        $this->actingAs(new GenericUser(['id' => 8, 'username' => 'grace']))
            ->getJson('/shieldon/api/auth/session')
            ->assertJsonPath('app_user', ['name' => 'grace', 'detail' => null]);

        $this->actingAs(new GenericUser(['id' => 9, 'email' => 'ops@example.com']))
            ->getJson('/shieldon/api/auth/session')
            ->assertJsonPath('app_user', ['name' => 'ops@example.com', 'detail' => null]);

        $this->actingAs(new GenericUser(['id' => 10]))
            ->getJson('/shieldon/api/auth/session')
            ->assertJsonPath('app_user', ['name' => '#10', 'detail' => null]);
    });

    it('names no one for a guest the gate lets in, or a guest it refuses', function () {
        $this->getJson('/shieldon/api/auth/session')->assertJsonPath('state', 'guest')->assertJsonPath('app_user', null);

        Gate::define('viewShieldon', fn (?GenericUser $user): bool => true);

        $this->getJson('/shieldon/api/auth/session')->assertJsonPath('state', 'signed_in')->assertJsonPath('app_user', null);
    });

    it('is the panel\'s own account outside gate mode', function () {
        config()->set('shieldon.panel.auth', 'shieldon');
        docsSignIn($this);

        $this->getJson('/shieldon/api/auth/session')->assertJsonPath('app_user', null)->assertJsonPath('user.username', 'admin');
    });
});
