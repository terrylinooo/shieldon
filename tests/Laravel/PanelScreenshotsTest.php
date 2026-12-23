<?php

declare(strict_types=1);

/*
 * contracts/panel/screenshots: the baselines of the panel's pages, which
 * scripts/panel-screenshots.mjs takes (Node and Chromium, not run here)
 * and a port compares its own with. These tests hold the folder together:
 * a screenshot for each page and viewport of pages.json and nothing else,
 * each page's case in cases/, and an allow-list that names screenshots
 * there are, with a reason each.
 */

const PANEL_SCREENSHOTS = __DIR__.'/../../contracts/panel/screenshots';

/** The pages, in the order the README lists them. */
const PANEL_SCREENSHOT_PAGES = ['Login', 'Dashboard', 'Rules', 'Logs', 'Audit', 'Components', 'Settings', 'System', 'Edge', 'EdgeBlocklist', 'EdgeRanges', 'Account', 'Users', 'ApiKeys', 'ApiDocs', 'Approvals'];

/**
 * @return array<string, mixed>
 */
function screenshotJson(string $file): array
{
    /** @var array<string, mixed> $json */
    $json = json_decode((string) file_get_contents(PANEL_SCREENSHOTS.'/'.$file), true, flags: JSON_THROW_ON_ERROR);

    return $json;
}

/**
 * Every screenshot pages.json asks for, by file name, with its viewport.
 *
 * @return array<string, array{width: int, height: int}>
 */
function screenshotFiles(): array
{
    $config = screenshotJson('pages.json');
    $files = [];

    foreach ($config['pages'] as $page) {
        foreach ($page['viewports'] as $viewport) {
            $files[$viewport === 'desktop' ? $page['name'].'.png' : $page['name'].'--'.$viewport.'.png'] = $config['viewports'][$viewport];
        }
    }

    return $files;
}

/**
 * A PNG's width and height, from its header.
 *
 * @return array{int, int}
 */
function screenshotSize(string $file): array
{
    $bytes = (string) file_get_contents($file);

    expect(substr($bytes, 0, 8))->toBe("\x89PNG\r\n\x1a\n", $file)
        ->and(substr($bytes, 12, 4))->toBe('IHDR', $file);

    /** @var array{width: int, height: int} $size */
    $size = unpack('Nwidth/Nheight', substr($bytes, 16, 8));

    return [$size['width'], $size['height']];
}

describe('the screenshots', function () {
    it('are taken of every page, the login page, dashboard and rules on a phone too', function () {
        $config = screenshotJson('pages.json');

        expect(array_column($config['pages'], 'name'))->toBe(PANEL_SCREENSHOT_PAGES)
            ->and($config['viewports'])->toBe([
                'desktop' => ['width' => 1440, 'height' => 900],
                'mobile' => ['width' => 390, 'height' => 844, 'mobile' => true],
            ]);

        foreach ($config['pages'] as $page) {
            $phone = in_array($page['name'], ['Login', 'Dashboard', 'Rules'], true);

            expect($page['viewports'])->toBe($phone ? ['desktop', 'mobile'] : ['desktop'], $page['name'])
                ->and($page['path'])->toStartWith('/')
                ->and($page['guest'] ?? false)->toBe($page['name'] === 'Login');
        }
    });

    it('are in the folder, one per page and viewport, and nothing else is', function () {
        $files = array_map(basename(...), glob(PANEL_SCREENSHOTS.'/*') ?: []);
        $expected = [...array_keys(screenshotFiles()), 'allowlist.json', 'browser.json', 'pages.json'];

        sort($files);
        sort($expected);

        expect($files)->toBe($expected);

        foreach (screenshotFiles() as $file => $viewport) {
            [$width, $height] = screenshotSize(PANEL_SCREENSHOTS.'/'.$file);

            expect($width)->toBe($viewport['width'], $file)
                ->and($height)->toBeGreaterThanOrEqual($viewport['height']);
        }

        expect(screenshotJson('browser.json'))->toHaveKeys(['product', 'platform']);
    });

    it('take their data from a case each, which asks for the page first', function () {
        $screens = [];

        foreach (screenshotJson('pages.json')['pages'] as $page) {
            $file = __DIR__.'/../../contracts/panel/cases/'.$page['case'].'.json';

            expect($file)->toBeFile();

            /** @var array<string, mixed> $case */
            $case = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
            $first = $case['steps'][0]['request'];

            expect($case['variant'])->toStartWith('screen-')
                ->and($case['actor']['user'])->toBe($page['name'] === 'Login' ? null : 'ada')
                ->and([$first['method'], $first['path']])->toBe(['GET', $page['path']])
                ->and(array_column(array_column($case['steps'], 'request'), 'method'))->each->toBe('GET');

            foreach (array_slice($case['steps'], 1) as $step) {
                expect($step['expected']['status'])->toBe(200, $page['case']);
            }

            $screens[] = $page['case'];
        }

        $cases = array_map(static fn (string $file): string => basename($file, '.json'), glob(__DIR__.'/../../contracts/panel/cases/*--screen-*.json') ?: []);
        sort($cases);
        sort($screens);

        expect($screens)->toBe($cases);
    });

    it('show the sign-in as the seed\'s client, which the harness presents', function () {
        /** @var array{client: array{ip: string, user_agent: string}} $seed */
        $seed = json_decode((string) file_get_contents(__DIR__.'/../../contracts/panel/seed.json'), true, flags: JSON_THROW_ON_ERROR);
        $body = static function (string $case, string $path): array {
            /** @var array{steps: list<array{request: array{path: string}, expected: array{body?: array<string, mixed>}}>} $json */
            $json = json_decode((string) file_get_contents(__DIR__.'/../../contracts/panel/cases/'.$case.'.json'), true, flags: JSON_THROW_ON_ERROR);
            $steps = array_values(array_filter($json['steps'], static fn (array $step): bool => $step['request']['path'] === $path));

            return $steps[0]['expected']['body'] ?? [];
        };

        // Audit.png's top row and Account.png's last sign-in: a real server records the harness's own sign-in there.
        $audit = $body('getShellPage--screen-audit', '/api/audit')['data'][0];
        $account = $body('getShellPage--screen-account', '/api/account')['data'];

        expect([$audit['id'], $audit['event'], $audit['ip'], $audit['user_agent']])->toBe([28, 'session.login', $seed['client']['ip'], $seed['client']['user_agent']])
            ->and($account['last_login_ip'])->toBe($seed['client']['ip']);

        $harness = (string) file_get_contents(__DIR__.'/../../scripts/panel-screenshots.mjs');

        expect($harness)->toContain("send('Network.setUserAgentOverride', { userAgent: client.user_agent")
            ->and($harness)->toContain('export async function checkClient(');
    });

    it('allow a port its differences only where the allow-list says why', function () {
        $allowlist = screenshotJson('allowlist.json');
        $files = screenshotFiles();

        expect($allowlist)->toHaveKeys(['description', 'entries']);

        foreach ($allowlist['entries'] as $entry) {
            expect(array_keys($entry))->toBe(['screenshot', 'regions', 'reason'])
                ->and($files)->toHaveKey($entry['screenshot'])
                ->and(trim($entry['reason']))->not->toBe('');

            if ($entry['regions'] === 'all') {
                continue;
            }

            expect($entry['regions'])->toBeArray()->not->toBeEmpty();

            [, $height] = screenshotSize(PANEL_SCREENSHOTS.'/'.$entry['screenshot']);

            foreach ($entry['regions'] as $region) {
                expect(array_diff(array_keys($region), ['x', 'y', 'width', 'height']))->toBe([])
                    ->and($region)->toHaveKeys(['x', 'y', 'width'])
                    ->and(array_filter($region, static fn (mixed $value): bool => ! is_int($value) || $value < 0))->toBe([])
                    ->and($region['x'] + $region['width'])->toBeLessThanOrEqual($files[$entry['screenshot']]['width'])
                    ->and($region['y'])->toBeLessThan($height, $entry['screenshot'])
                    ->and($region['y'] + ($region['height'] ?? 0))->toBeLessThanOrEqual($height, $entry['screenshot']);
            }
        }
    });

    it('keep the sidebar\'s navigation compared on every desktop baseline a region allows a part of', function () {
        $files = screenshotFiles();

        foreach (screenshotJson('allowlist.json')['entries'] as $entry) {
            if ($entry['regions'] === 'all' || $files[$entry['screenshot']]['width'] !== 1440) {
                continue;
            }

            foreach ($entry['regions'] as $region) {
                // The sidebar is 240 wide; its navigation does not move, and its foot sits at y 831 at the highest.
                $overlaps = $region['x'] < 240 && $region['y'] < 831;

                expect($overlaps)->toBeFalse($entry['screenshot'])
                    ->and(! isset($region['height']) && $region['x'] < 240 ? [$region['x'], $region['y'], $region['width']] : null)
                    ->toBeIn([null, [0, 831, 240]], $entry['screenshot']);
            }
        }
    });

    it('are pretty-printed JSON with LF line ends, and the harness is there to take them', function () {
        foreach (['pages.json', 'allowlist.json', 'browser.json'] as $file) {
            $raw = (string) file_get_contents(PANEL_SCREENSHOTS.'/'.$file);

            expect($raw)->not->toContain("\r")
                ->and($raw)->toBe(json_encode(json_decode($raw), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)."\n");
        }

        expect(__DIR__.'/../../scripts/panel-screenshots.mjs')->toBeFile()
            ->and((string) file_get_contents(__DIR__.'/../../.gitattributes'))->toMatch('~^/scripts export-ignore$~m');
    });
});
