<?php

declare(strict_types=1);

use Shieldon\Core\Http\RequestPath;
use Shieldon\Core\Probes\DefaultCatalogue;
use Shieldon\Core\Probes\InvalidProbePattern;
use Shieldon\Core\Probes\ProbeCatalogue;
use Shieldon\Core\Probes\ProbeMatch;

function probeAt(ProbeCatalogue $catalogue, string $raw): ?ProbeMatch
{
    return $catalogue->find(RequestPath::normalize($raw));
}

it('finds the group and the pattern of a path, and the exception that lets it through', function () {
    $catalogue = new ProbeCatalogue(
        ['custom' => ['/old-admin/'], 'dotfiles' => ['**/.env', '**/.git/'], 'wordpress' => ['**/wp-login.php']],
        ['/blog/wp-login.php'],
    );

    expect($catalogue->find('/api/.env'))->toEqual(new ProbeMatch('/api/.env', 'dotfiles', '**/.env'))
        ->and($catalogue->find('/old-admin/users'))->toEqual(new ProbeMatch('/old-admin/users', 'custom', '/old-admin/'))
        ->and($catalogue->find('/blog/wp-login.php'))->toEqual(new ProbeMatch('/blog/wp-login.php', 'wordpress', '**/wp-login.php', '/blog/wp-login.php'))
        ->and($catalogue->find('/blog/wp-login.php')?->isProbe())->toBeFalse()
        ->and($catalogue->isProbe('/blog/wp-login.php'))->toBeFalse()
        ->and($catalogue->isProbe('/wp-login.php'))->toBeTrue()
        ->and($catalogue->find('/'))->toBeNull()
        ->and($catalogue->find('/about'))->toBeNull()
        ->and($catalogue->count())->toBe(4);
});

it('tries the groups in their order, so the first that matches names the path', function () {
    $catalogue = new ProbeCatalogue(['first' => ['/*.php'], 'second' => ['/info.php']]);

    expect($catalogue->find('/info.php')?->group)->toBe('first');
});

it('reads every spelling of a probe as the probe', function (string $raw) {
    $catalogue = new ProbeCatalogue(['dotfiles' => ['**/.env']]);

    expect(probeAt($catalogue, $raw)?->path)->toBe('/.env');
})->with([
    '/.env', '/%2eenv', '/%2Eenv', '//.env', '/./.env', '/x/../.env', '/.ENV', '/.env.', '/.env%20', '/.env..',
    '/.env%00.txt', '/x\\..\\.env', '/.env/',
]);

it('takes no legitimate path for a probe', function (string $raw) {
    expect(probeAt(new ProbeCatalogue(DefaultCatalogue::groups()), $raw))->toBeNull();
})->with([
    '/', '/robots.txt', '/favicon.ico', '/sitemap.xml', '/ads.txt', '/manifest.json', '/apple-touch-icon.png',
    '/.well-known/security.txt', '/.well-known/acme-challenge/abc', '/.well-known/appspecific/com.chrome.devtools.json',
    '/login', '/admin', '/admin/users', '/dashboard', '/api/users', '/api/v1/orders', '/blog/how-to-use-dotenv',
    '/docs/environment', '/wp-content/uploads/2019/05/photo.jpg', '/shop/backup-plans', '/settings', '/config',
    '/assets/app.js', '/build/assets/app-4f3a.css', '/storage/avatars/a.png', '/livewire/update', '/sanctum/csrf-cookie',
    '/up', '/shieldon', '/shieldon/challenge', '/index.php', '/downloads/report.zip', '/files/archive.tar.gz',
    // Ordinary words a site may use below its root.
    '/settings/backups', '/account/backup', '/tools/adminer', '/team/pma', '/products/actuator', '/docs/horizon',
]);

it('takes the paths scanners try for probes, in their groups', function (string $raw, string $group) {
    expect(probeAt(new ProbeCatalogue(DefaultCatalogue::GROUPS), $raw)?->group)->toBe($group);
})->with([
    ['/.env', 'dotfiles'], ['/laravel/.env.production', 'dotfiles'], ['/.git/config', 'dotfiles'], ['/.aws/credentials', 'dotfiles'],
    ['/.DS_Store', 'dotfiles'], ['/.svn/entries', 'dotfiles'], ['/.htpasswd', 'dotfiles'],
    ['/wp-login.php', 'wordpress'], ['/blog/xmlrpc.php', 'wordpress'], ['/wp-admin/setup-config.php', 'wordpress'],
    ['/wp-config.php.bak', 'wordpress'], ['/wp-includes/wlwmanifest.xml', 'wordpress'], ['/wp-content/plugins/revslider/x', 'wordpress'],
    ['/phpMyAdmin/index.php', 'db_admin'], ['/pma/', 'db_admin'], ['/adminer-4.8.1.php', 'db_admin'],
    ['/phpinfo.php', 'server_info'], ['/info.php', 'server_info'], ['/server-status', 'server_info'],
    ['/core/install.php', 'cms'], ['/administrator/manifests/files/joomla.xml', 'cms'], ['/app/etc/env.php', 'cms'],
    ['/_ignition/execute-solution', 'frameworks'], ['/telescope/requests', 'frameworks'], ['/actuator/env', 'frameworks'],
    ['/vendor/phpunit/phpunit/src/Util/PHP/eval-stdin.php', 'frameworks'], ['/lib/phpunit/src/Util/PHP/eval-stdin.php', 'frameworks'],
    ['/config.json', 'config_files'], ['/config.php.bak', 'config_files'], ['/web.config', 'config_files'], ['/docker-compose.yml', 'config_files'],
    ['/backup.sql', 'backups'], ['/backups/db.tar', 'backups'], ['/backup', 'backups'], ['/db/dump.sql.gz', 'backups'], ['/backup.zip', 'backups'], ['/site.tar.gz', 'backups'], ['/index.php.bak', 'backups'],
    ['/shell.php', 'webshells'], ['/wp-content/uploads/shell1.php', 'webshells'], ['/uploads/c99.php', 'webshells'], ['/alfa-rex.php', 'webshells'],
    ['/boaform/admin/formLogin', 'devices'], ['/cgi-bin/luci', 'devices'], ['/HNAP1/', 'devices'], ['/+CSCOE+/logon.html', 'devices'], ['/owa/auth/logon.aspx', 'devices'],
    ['/random.php', 'php_files'], ['/default.aspx', 'php_files'],
]);

it('compiles the shipped catalogue, with groups named as the settings take them', function () {
    $groups = DefaultCatalogue::GROUPS;

    expect(array_keys($groups))->toBe(['dotfiles', 'wordpress', 'db_admin', 'server_info', 'cms', 'frameworks', 'config_files', 'backups', 'webshells', 'devices', 'php_files'])
        ->and((new ProbeCatalogue($groups))->count())->toBe(array_sum(array_map('count', $groups)))
        ->and(DefaultCatalogue::OFF)->toBe([DefaultCatalogue::PHP_FILES])
        ->and(array_keys(DefaultCatalogue::groups()))->not->toContain('php_files')
        ->and(DefaultCatalogue::groups(['dotfiles', 'wordpress']))->toHaveKey('php_files')->not->toHaveKey('dotfiles');
});

it('compares paths by segment, a NUL ending one, trailing dots and spaces dropped, a backslash read as a slash', function () {
    expect(ProbeCatalogue::segments('/A/./b//c/../D.. /e%00f'))->toBe(['a', 'b', 'd', 'e%00f'])
        ->and(ProbeCatalogue::segments("/a/b\0c/..."))->toBe(['a', 'b'])
        ->and(ProbeCatalogue::segments('/a\\b/../c'))->toBe(['a', 'c'])
        ->and(ProbeCatalogue::segments('/../..'))->toBe([])
        ->and(ProbeCatalogue::segments('/'.str_repeat('a', ProbeCatalogue::MAX_PATH)))->toBeNull()
        ->and((new ProbeCatalogue(['g' => ['/aaa/']]))->find('/'.str_repeat('a', ProbeCatalogue::MAX_PATH)))->toBeNull();
});

it('refuses a group name, a pattern or a catalogue that does not fit', function (array $groups, array $exceptions, string $message) {
    expect(fn () => new ProbeCatalogue($groups, $exceptions))->toThrow(InvalidProbePattern::class, $message);
})->with([
    'a name in capitals' => [['Dotfiles' => ['/.env']], [], '"Dotfiles" is not a probe group name'],
    'a number for a name' => [[3 => ['/.env']], [], '"3" is not a probe group name'],
    'a pattern that is not a string' => [['g' => [['/.env']]], [], 'A probe pattern must be a string, array given.'],
    'a bad pattern' => [['g' => ['.env']], [], 'Probe pattern ".env" must start with'],
    'a bad exception' => [['g' => ['/.env']], ['/a/../b'], 'may not hold a "." or ".." segment'],
    'too many patterns' => [['g' => array_fill(0, ProbeCatalogue::MAX_PATTERNS + 1, '/.env')], [], 'at most 5000 patterns, 5001 given'],
    'too many exceptions' => [['g' => ['/.env']], array_fill(0, ProbeCatalogue::MAX_PATTERNS + 1, '/.env'), 'at most 5000 exceptions, 5001 given'],
]);

it('stays fast on a long path of many segments', function () {
    $catalogue = new ProbeCatalogue(DefaultCatalogue::GROUPS);
    $path = str_repeat('/phpmyadmin-x', 600);
    $start = hrtime(true);

    for ($i = 0; $i < 20; $i++) {
        $catalogue->find($path.'/abc');
    }

    expect((hrtime(true) - $start) / 1e9)->toBeLessThan(2.0);
});

it('says whether a pattern or an exception it cannot use is at fault', function (array $groups, array $exceptions, bool $inExceptions) {
    try {
        new ProbeCatalogue($groups, $exceptions);
        $this->fail('No error.');
    } catch (InvalidProbePattern $e) {
        expect($e->inExceptions)->toBe($inExceptions);
    }
})->with([
    'a pattern' => [['x' => ['nope']], [], false],
    'too many patterns' => [['x' => array_map(static fn (int $n): string => '/p'.$n.'x', range(1, ProbeCatalogue::MAX_PATTERNS + 1))], [], false],
    'an exception' => [[], ['nope'], true],
    'too many exceptions' => [[], array_map(static fn (int $n): string => '/p'.$n.'x', range(1, ProbeCatalogue::MAX_PATTERNS + 1)), true],
]);
