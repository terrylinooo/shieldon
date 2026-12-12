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
use Shieldon\Laravel\Enums\McpTool;
use Shieldon\Laravel\Http\Api\ApiEndpoint;
use Shieldon\Laravel\Http\Api\OpenApi;
use Shieldon\Laravel\Http\Panel\DocsTranslator;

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

describe('the docs in the panel\'s language', function () {
    it('has every text of the document and the tools in each language, and nothing else', function () {
        $catalog = app(McpCatalog::class)->toArray();
        $texts = array_values(array_unique([
            ...DocsTranslator::texts(OpenApi::document('http://localhost/shieldon/api/v1')),
            ...DocsTranslator::texts($catalog),
        ]));
        $translator = app(DocsTranslator::class);

        expect($texts)->toContain('Ban an IP address', McpTool::INSTRUCTIONS, 'The key in use.');

        foreach (array_diff(DocsTranslator::LOCALES, ['en']) as $locale) {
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
