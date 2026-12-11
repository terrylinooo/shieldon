<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Branding\Logo;
use Shieldon\Core\Enums\LogoFormat;
use Shieldon\Laravel\Http\Panel\LogoController;
use Shieldon\Laravel\Storage\DatabaseOptions;
use Shieldon\Laravel\Storage\LogoStore;
use Shieldon\Tests\Core\Fakes\LogoFiles;
use Shieldon\Tests\Core\Fakes\TestDatabases;
use Shieldon\Tests\Laravel\Fixtures\TestConnections;

beforeEach(function () {
    // These tests sign in as the app's users, through the viewShieldon gate.
    config()->set('shieldon.panel.auth', 'gate');
    Carbon::setTestNow(Carbon::createFromTimestamp(1_700_000_000));
    Gate::define('viewShieldon', fn (GenericUser $user): bool => true);
    $this->admin = new GenericUser(['id' => 1]);
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Upload $bytes as the logo, under the name and type a browser would send.
 */
function uploadLogo(string $bytes, string $name = 'logo.png', string $type = 'image/png'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $bytes)->mimeType($type);
}

/**
 * The SPA's settings, as the shell writes them.
 *
 * @return array<string, mixed>
 */
function shellConfig(object $test): array
{
    $content = (string) $test->actingAs($test->admin)->get('/shieldon/settings')->assertOk()->getContent();
    preg_match('#<script type="application/json" id="shieldon-panel-config">(.*?)</script>#s', $content, $match);

    return json_decode($match[1], true);
}

/**
 * An SVG of exactly $bytes bytes.
 */
function svgOfSize(int $bytes): string
{
    $head = '<svg xmlns="http://www.w3.org/2000/svg"><!--';
    $tail = '--></svg>';

    return $head.str_repeat('a', $bytes - strlen($head) - strlen($tail)).$tail;
}

describe('upload', function () {
    it('stores a logo, judged by its content, and serves it to the panel', function () {
        $response = $this->actingAs($this->admin)
            ->post('/shieldon/api/logo', ['logo' => uploadLogo(LogoFiles::png())], ['Accept' => 'application/json'])
            ->assertOk();

        $version = Logo::fromBytes(LogoFiles::png())->version();
        $response->assertExactJson(['url' => '/shieldon/logo?v='.$version, 'custom' => true, 'max_bytes' => Logo::MAX_BYTES]);

        expect(DB::table('shieldon_files')->where('name', LogoStore::NAME)->first())
            ->type->toBe('image/png')
            ->updated_at->toBe(1_700_000_000);

        $served = $this->actingAs($this->admin)->get('/shieldon/logo?v='.$version)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename="logo.png"')
            ->assertHeader('Cache-Control', 'immutable, max-age=31536000, private')
            ->assertHeader('X-Frame-Options', 'DENY');

        expect($served->getContent())->toBe(LogoFiles::png())
            ->and($served->headers->all('content-security-policy'))->toBe([LogoController::CSP, "frame-ancestors 'none'"]);

        // A URL without the current version must check back.
        $this->actingAs($this->admin)->get('/shieldon/logo?v=old')->assertOk()->assertHeader('Cache-Control', 'no-cache, private');
    });

    it('serves an SVG as an image that runs nothing when opened directly', function () {
        $this->actingAs($this->admin)
            ->postJson('/shieldon/api/logo', ['logo' => uploadLogo(LogoFiles::SVG, 'logo.svg', 'image/svg+xml')])
            ->assertOk();

        $this->actingAs($this->admin)->get('/shieldon/logo')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/svg+xml')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Content-Disposition', 'inline; filename="logo.svg"');

        expect(LogoController::CSP)->toContain('sandbox')->toContain("default-src 'none'");
    });

    it('keeps the type it finds, not the one the browser sent', function () {
        $this->actingAs($this->admin)
            ->postJson('/shieldon/api/logo', ['logo' => uploadLogo(LogoFiles::webp(), 'logo.svg', 'image/svg+xml')])
            ->assertOk();

        expect(app(LogoStore::class)->get()?->format)->toBe(LogoFormat::Webp);
        $this->actingAs($this->admin)->get('/shieldon/logo')->assertHeader('Content-Type', 'image/webp');
    });

    it('replaces the stored logo', function () {
        $this->actingAs($this->admin)->postJson('/shieldon/api/logo', ['logo' => uploadLogo(LogoFiles::png())])->assertOk();
        $this->actingAs($this->admin)->postJson('/shieldon/api/logo', ['logo' => uploadLogo(LogoFiles::jpeg(), 'logo.jpg', 'image/jpeg')])->assertOk();

        expect(DB::table('shieldon_files')->count())->toBe(1)
            ->and(app(LogoStore::class)->get()?->format)->toBe(LogoFormat::Jpeg);
    });

    it('refuses what is not a logo with a 422 in the app locale', function (string $locale, UploadedFile $file, string $message) {
        app()->setLocale($locale);
        $this->actingAs($this->admin)->postJson('/shieldon/api/logo', ['logo' => uploadLogo(LogoFiles::png())])->assertOk();

        $this->actingAs($this->admin)->postJson('/shieldon/api/logo', ['logo' => $file])
            ->assertUnprocessable()
            ->assertJsonPath('errors.logo.0', $message);

        // The logo stored before is kept.
        expect(app(LogoStore::class)->get()?->format)->toBe(LogoFormat::Png);
    })->with([
        'a page posing as a PNG' => ['en', fn () => uploadLogo('<html><script>alert(1)</script></html>'), 'The logo must be a PNG, JPEG, WebP or SVG image.'],
        'a GIF' => ['en', fn () => uploadLogo(LogoFiles::gif(), 'logo.gif', 'image/gif'), 'The logo must be a PNG, JPEG, WebP or SVG image.'],
        'an SVG with a script' => [
            'en',
            fn () => uploadLogo('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'logo.svg', 'image/svg+xml'),
            'The SVG logo must not contain scripts, event handlers, declarations or embedded documents.',
        ],
        'one byte too large' => ['en', fn () => uploadLogo(svgOfSize(Logo::MAX_BYTES + 1), 'logo.svg', 'image/svg+xml'), 'The logo must be at most 256 KB.'],
        'far too large' => ['en', fn () => uploadLogo(svgOfSize(3 * Logo::MAX_BYTES), 'logo.svg', 'image/svg+xml'), 'The logo must be at most 256 KB.'],
        'in Traditional Chinese' => ['zh_TW', fn () => uploadLogo('nope'), 'Logo 必須是 PNG、JPEG、WebP 或 SVG 圖片。'],
        'in Japanese' => ['ja', fn () => uploadLogo(svgOfSize(Logo::MAX_BYTES + 1)), 'ロゴは 256 KB 以下にしてください。'],
        'in Simplified Chinese' => [
            'zh_CN',
            fn () => uploadLogo('<svg xmlns="http://www.w3.org/2000/svg" onload="x()"/>'),
            'SVG Logo 不能包含脚本、事件处理程序、声明或嵌入的文档。',
        ],
    ]);

    it('takes a logo of exactly the limit', function () {
        $this->actingAs($this->admin)
            ->postJson('/shieldon/api/logo', ['logo' => uploadLogo(svgOfSize(Logo::MAX_BYTES), 'logo.svg', 'image/svg+xml')])
            ->assertOk()
            ->assertJsonPath('custom', true);
    });

    it('asks for a file', function (array $input) {
        $this->actingAs($this->admin)->postJson('/shieldon/api/logo', $input)
            ->assertUnprocessable()
            ->assertJsonValidationErrors('logo');
    })->with([
        'nothing' => [[]],
        'text' => [['logo' => 'data:image/png;base64,AAAA']],
    ]);
});

describe('removal', function () {
    it('brings the default logo back', function () {
        $this->actingAs($this->admin)->postJson('/shieldon/api/logo', ['logo' => uploadLogo(LogoFiles::png())])->assertOk();

        $this->actingAs($this->admin)->deleteJson('/shieldon/api/logo')
            ->assertOk()
            ->assertExactJson(['url' => null, 'custom' => false, 'max_bytes' => Logo::MAX_BYTES]);

        expect(DB::table('shieldon_files')->count())->toBe(0);
        $this->actingAs($this->admin)->get('/shieldon/logo')->assertNotFound();

        // Removing it again is not an error.
        $this->actingAs($this->admin)->deleteJson('/shieldon/api/logo')->assertOk()->assertJsonPath('custom', false);
    });
});

describe('the shell', function () {
    it('names the logo it shows and the app for its alt text', function () {
        config()->set('app.name', 'Acme Store');

        expect(shellConfig($this))->toMatchArray([
            'appName' => 'Acme Store',
            'logo' => ['url' => null, 'custom' => false, 'max_bytes' => Logo::MAX_BYTES],
        ]);

        $this->actingAs($this->admin)->postJson('/shieldon/api/logo', ['logo' => uploadLogo(LogoFiles::png())])->assertOk();

        expect(shellConfig($this)['logo'])->toBe([
            'url' => '/shieldon/logo?v='.Logo::fromBytes(LogoFiles::png())->version(),
            'custom' => true,
            'max_bytes' => Logo::MAX_BYTES,
        ]);
    });

    it('falls back to Shieldon when the app has no name', function (mixed $name) {
        config()->set('app.name', $name);

        expect(shellConfig($this)['appName'])->toBe('Shieldon');
    })->with([[null], [''], ['  ']]);

    it('uses the logo from config/shieldon.php until one is uploaded', function (string $configured, ?string $url) {
        config()->set('shieldon.panel.logo', $configured);

        expect(shellConfig($this)['logo'])->toBe(['url' => $url, 'custom' => false, 'max_bytes' => Logo::MAX_BYTES]);

        $this->actingAs($this->admin)->postJson('/shieldon/api/logo', ['logo' => uploadLogo(LogoFiles::png())])->assertOk();

        expect(shellConfig($this)['logo']['url'])->toStartWith('/shieldon/logo?v=');

        $this->actingAs($this->admin)->deleteJson('/shieldon/api/logo')->assertJsonPath('url', $url);
    })->with([
        'a public path' => ['images/logo.svg', 'http://localhost/images/logo.svg'],
        'a path with a slash' => [' /brand/logo.png ', 'http://localhost/brand/logo.png'],
        'an https URL' => ['https://cdn.example.com/logo.png', 'https://cdn.example.com/logo.png'],
        'an http URL' => ['HTTP://intranet/logo.png', 'HTTP://intranet/logo.png'],
        'blank' => ['', null],
        'a javascript URL' => ['javascript:alert(1)', null],
        'a data URL' => ['data:image/svg+xml,<svg/>', null],
        'a protocol-relative URL' => ['//evil.example/logo.png', null],
    ]);

    it('shows the default logo, and reports why, when the logo cannot be read', function () {
        Schema::drop('shieldon_files');
        Exceptions::fake();

        expect(shellConfig($this)['logo'])->toBe(['url' => null, 'custom' => false, 'max_bytes' => Logo::MAX_BYTES]);
        Exceptions::assertReported(QueryException::class);
    });
});

describe('store', function () {
    it('reads nothing back from a row that is not a valid logo', function (string $content) {
        DB::table('shieldon_files')->insert(['name' => LogoStore::NAME, 'type' => 'image/png', 'content' => $content, 'updated_at' => 1]);

        expect(app(LogoStore::class)->get())->toBeNull();
        $this->actingAs($this->admin)->get('/shieldon/logo')->assertNotFound();
    })->with([
        'not base64' => ['%%%'],
        'not an image' => [base64_encode('<html></html>')],
        'an unsafe SVG' => [base64_encode('<svg xmlns="http://www.w3.org/2000/svg"><script/></svg>')],
    ]);

    it('uses the files table named in the config', function () {
        expect(DatabaseOptions::from(config())->table('files'))->toBe('shieldon_files');
    });
});

// The largest logo must fit every database: TEXT on MySQL would not.
foreach (TestConnections::NAMES as $connection) {
    describe('on '.$connection, function () use ($connection) {
        beforeEach(function () use ($connection) {
            if ($connection !== 'testing') {
                $config = TestConnections::config($connection) ?? $this->markTestSkipped(TestDatabases::skipReason($connection));
                config()->set('database.connections.'.$connection, $config);
            }

            config()->set('shieldon.database', [
                'connection' => $connection,
                'tables' => ['files' => TestDatabases::prefix().'files'],
            ]);
            $this->migration = require __DIR__.'/../../database/migrations/2026_12_11_000001_create_shieldon_files_table.php';
            $this->migration->up();
            $this->store = new LogoStore(app('db'), $connection, DatabaseOptions::from(config())->table('files'));
        });

        afterEach(function () use ($connection) {
            $this->migration?->down();
            DB::purge($connection);
        });

        it('keeps the largest logo whole, replaces it and forgets it', function () {
            $large = Logo::fromBytes(svgOfSize(Logo::MAX_BYTES));

            expect($this->store->get())->toBeNull();

            $this->store->put($large, 1);
            expect($this->store->get()?->bytes)->toBe($large->bytes);

            $this->store->put(Logo::fromBytes(LogoFiles::png()), 2);
            expect($this->store->get()?->bytes)->toBe(LogoFiles::png());

            $this->store->forget();
            expect($this->store->get())->toBeNull();
        });
    });
}
