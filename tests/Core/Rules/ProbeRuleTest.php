<?php

declare(strict_types=1);

use Shieldon\Core\Contracts\AppRoutes;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\BanRequest;
use Shieldon\Core\Inspection\Rules\ProbeRule;
use Shieldon\Core\Inspection\Rules\TrustedBot;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Probes\ProbeCatalogue;

beforeEach(function () {
    $this->catalogue = new ProbeCatalogue(
        ['dotfiles' => ['**/.env', '**/.git/'], 'server_info' => ['/info.php']],
        ['/docs/.env'],
    );
});

/**
 * @param  array<string, string>  $headers
 */
function probeVisitor(string $path, array $headers = [], string $userAgent = 'curl/8.5'): Visitor
{
    return new Visitor('203.0.113.7', $userAgent, $headers, path: $path);
}

/**
 * The app's routes as a list of the paths they answer.
 */
function appRoutes(string ...$paths): AppRoutes
{
    return new class($paths) implements AppRoutes
    {
        public int $asked = 0;

        /**
         * @param  list<string>  $paths
         */
        public function __construct(private array $paths) {}

        public function answering(Visitor $visitor): ?string
        {
            $this->asked++;

            return in_array($visitor->normalizedPath, $this->paths, true) ? $visitor->normalizedPath : null;
        }
    };
}

it('describes itself as a rule that denies and asks for bans, checked in memory', function () {
    $stage = ProbeRule::describe();

    expect($stage->id)->toBe('probes')
        ->and($stage->name)->toBe('Scanner probes')
        ->and($stage->kind)->toBe(StageKind::Rule)
        ->and($stage->verdicts)->toBe([Action::Deny])
        ->and($stage->cost)->toBe(StageCost::Memory)
        ->and($stage->bans)->toBeTrue()
        ->and($stage->settings)->toBe(['probes.']);
});

it('denies a probe and asks for a ban of a day at the third within 10 minutes', function () {
    $verdict = (new ProbeRule($this->catalogue))->inspect(probeVisitor('/laravel/%2eENV'));

    expect($verdict)
        ->action->toBe(Action::Deny)
        ->reason->toBe(Reason::ScanProbe)
        ->detail->toBe('/laravel/.env (dotfiles: **/.env)')
        ->and($verdict?->ban)->toEqual(new BanRequest(86400, 3, 600));
});

it('asks for the ban it is set to', function (?int $seconds, int $after, int $window, BanRequest $ban) {
    expect((new ProbeRule($this->catalogue, $seconds, $after, $window))->inspect(probeVisitor('/.git/config'))?->ban)->toEqual($ban);
})->with([
    'at the first, for an hour' => [3600, 1, 600, BanRequest::for(3600)],
    'at the fifth in a minute, for good' => [null, 5, 60, BanRequest::forGood()->waitingFor(5, 60)],
]);

it('lets through what is no probe, or one an exception covers', function (string $path) {
    expect((new ProbeRule($this->catalogue))->inspect(probeVisitor($path)))->toBeNull();
})->with(['/', '/about', '/environment', '/docs/.env', '/info.php/x']);

it('lets the app\'s own route win, asking it only of a probe', function () {
    $routes = appRoutes('/info.php');
    $stage = new ProbeRule($this->catalogue, routes: $routes);

    expect($stage->inspect(probeVisitor('/info.php')))->toBeNull()
        ->and($stage->inspect(probeVisitor('/about')))->toBeNull()
        ->and($stage->inspect(probeVisitor('/docs/.env')))->toBeNull()
        ->and($routes->asked)->toBe(1)
        ->and($stage->inspect(probeVisitor('/.env'))?->reason)->toBe(Reason::ScanProbe)
        ->and($routes->asked)->toBe(2);
});

it('denies without a ban what a browser fetched for another site, unless set to ban it', function () {
    $embedded = probeVisitor('/.env', ['sec-fetch-site' => 'cross-site', 'sec-fetch-dest' => 'image', 'sec-fetch-mode' => 'no-cors'], 'Mozilla/5.0');

    expect((new ProbeRule($this->catalogue))->inspect($embedded))
        ->action->toBe(Action::Deny)
        ->ban->toBeNull()
        ->detail->toBe('/.env (dotfiles: **/.env), Sec-Fetch-Site cross-site, Sec-Fetch-Dest image, Sec-Fetch-Mode no-cors: a browser\'s request, not banned')
        ->and((new ProbeRule($this->catalogue, banCrossSite: true))->inspect($embedded)?->ban)->toEqual(new BanRequest(86400, 3, 600));
});

it('bans a client claiming to be a trusted crawler for 10 minutes at most', function () {
    $verdict = (new ProbeRule($this->catalogue, crawlers: TrustedBot::defaults()))->inspect(probeVisitor('/.env', userAgent: 'Mozilla/5.0 (compatible; Googlebot/2.1)'));

    expect($verdict?->detail)->toBe('/.env (dotfiles: **/.env), claims google unverified')
        ->and($verdict?->ban)->toEqual(new BanRequest(600, 3, 600));
});

it('refuses ban settings out of range', function (array $arguments, string $message) {
    expect(fn () => new ProbeRule($this->catalogue, ...$arguments))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'no time' => [[0], 'between 1 and 3153600000 seconds (null for good), 0 given'],
    'no request' => [[3600, 0], 'between 1 and 100 requests, 0 given'],
    'too many requests' => [[3600, 101], 'between 1 and 100 requests, 101 given'],
    'no window' => [[3600, 3, 0], 'A ban that waits for 3 requests needs a window of between 1 and 86400 seconds, 0 given.'],
    'a window over a day' => [[3600, 3, 86401], 'between 1 and 86400 seconds, 86401 given'],
]);
