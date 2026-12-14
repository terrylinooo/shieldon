<?php

declare(strict_types=1);

use Shieldon\Core\Honeypot\Trap;
use Shieldon\Core\Honeypot\TrapFile;
use Shieldon\Core\Honeypot\TrapSet;

beforeEach(function () {
    $this->directory = sys_get_temp_dir().'/shieldon-honeypot-'.bin2hex(random_bytes(6));
    mkdir($this->directory);
    $this->path = $this->directory.'/shieldon-honeypot.json';
    $this->traps = new TrapSet([new Trap('/checkout/paypal/capture/7f3a9c2e', 'paypal', 'checkoutPaypalCapture')], new DateTimeImmutable('2026-12-13T08:00:00Z'));
});

afterEach(function () {
    @chmod($this->directory, 0755);
    foreach (array_diff(scandir($this->directory) ?: [], ['.', '..']) as $name) {
        is_dir($this->directory.'/'.$name) ? rmdir($this->directory.'/'.$name) : unlink($this->directory.'/'.$name);
    }

    @rmdir($this->directory);
});

it('writes the traps and reads them back', function () {
    $file = new TrapFile($this->path);
    $file->write($this->traps);

    expect($file->exists())->toBeTrue()
        ->and($file->load()?->traps)->toEqual($this->traps->traps)
        ->and($file->problem())->toBeNull()
        ->and(file_get_contents($this->path))->toBe($this->traps->toJson())
        ->and(fileperms($this->path) & 0777)->toBe(0640)
        // Only the file: the temporary one was renamed into place.
        ->and(array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])))->toBe(['shieldon-honeypot.json']);
});

it('does nothing without a file', function () {
    $file = new TrapFile($this->path);

    expect($file->exists())->toBeFalse()
        ->and($file->load())->toBeNull()
        ->and($file->problem())->toBe('missing');
});

it('says what is wrong with a file it cannot use', function (string $contents, string $problem) {
    file_put_contents($this->path, $contents);
    $file = new TrapFile($this->path);

    expect($file->load())->toBeNull()
        ->and($file->problem())->toContain($problem);
})->with([
    'not JSON' => ['nope', 'not valid JSON'],
    'another version' => ['{"version": 9}', '"version": 1'],
    'a bad path' => ['{"version": 1, "generated_at": "2026-12-13T08:00:00Z", "traps": [{"path": "/", "family": "x", "name": "x"}]}', 'is not a trap path'],
]);

it('refuses a file larger than a trap file can be', function () {
    file_put_contents($this->path, str_repeat(' ', TrapFile::MAX_BYTES + 1));

    expect((new TrapFile($this->path))->problem())->toBe('larger than 1048576 bytes');
});

it('refuses a directory in place of the file', function () {
    mkdir($this->path);

    expect((new TrapFile($this->path))->problem())->toBe('cannot be read');

    rmdir($this->path);
});

it('reads the file once while it stays the same', function () {
    $file = new TrapFile($this->path);
    $file->write($this->traps);
    $first = $file->load();

    // Another instance reads for itself: nothing is shared between them.
    expect($file->load())->toBe($first)->not->toBeNull()
        ->and((new TrapFile($this->path))->load())->not->toBe($first)->toEqual($first);
});

it('writes through a symbolic link to its directory', function () {
    mkdir($this->directory.'/real');
    symlink($this->directory.'/real', $this->directory.'/current');
    $file = new TrapFile($this->directory.'/current/shieldon-honeypot.json');
    $file->write($this->traps);

    expect($file->load()?->traps)->toEqual($this->traps->traps)
        ->and(is_file($this->directory.'/real/shieldon-honeypot.json'))->toBeTrue();

    unlink($this->directory.'/real/shieldon-honeypot.json');
    unlink($this->directory.'/current');
    rmdir($this->directory.'/real');
});

it('writes to a path relative to the working directory', function () {
    $before = getcwd();
    chdir($this->directory);

    try {
        $file = new TrapFile('shieldon-honeypot.json');
        $file->write($this->traps);

        expect($file->load()?->traps)->toEqual($this->traps->traps)
            ->and(is_file($this->path))->toBeTrue();
    } finally {
        chdir((string) $before);
    }
});

it('notices a file edited in place, even with its size and modification time kept', function () {
    $file = new TrapFile($this->path);
    $file->write($this->traps);
    $first = $file->load();
    $mtime = (int) filemtime($this->path);
    // The change time moves on with the edit.
    sleep(1);

    $handle = fopen($this->path, 'r+');
    fwrite($handle, str_replace('7f3a9c2e', '7f3a9c2f', (string) file_get_contents($this->path)));
    fclose($handle);
    touch($this->path, $mtime);

    expect($file->load())->not->toBe($first)
        ->and($file->load()?->has('/checkout/paypal/capture/7f3a9c2f'))->toBeTrue();
});

it('reads a new file at once', function () {
    $file = new TrapFile($this->path);
    $file->write($this->traps);
    $before = $file->load();

    // Written by another process: renamed into place, so a new inode.
    $other = new TrapSet([new Trap('/internal/invoices/export/3e9a1c77', 'invoice', 'invoicesExport')], new DateTimeImmutable('2026-12-14T08:00:00Z'));
    file_put_contents($this->path.'.new', $other->toJson());
    rename($this->path.'.new', $this->path);

    expect($file->load())->not->toBe($before)
        ->and($file->load()?->traps)->toEqual($other->traps);

    unlink($this->path);

    expect($file->load())->toBeNull()
        ->and($file->problem())->toBe('missing');
});

it('fails to write where it cannot', function () {
    chmod($this->directory, 0555);

    expect(fn () => (new TrapFile($this->path))->write($this->traps))
        ->toThrow(RuntimeException::class, 'the directory is not writable')
        ->and(file_exists($this->path))->toBeFalse();
})->skip(fn () => function_exists('posix_geteuid') && posix_geteuid() === 0, 'root writes anywhere');

it('fails to write over a directory', function () {
    mkdir($this->path);

    expect(fn () => (new TrapFile($this->path))->write($this->traps))
        ->toThrow(RuntimeException::class, 'it is a directory')
        ->and(array_values(array_diff(scandir($this->directory) ?: [], ['.', '..'])))->toBe(['shieldon-honeypot.json']);

    rmdir($this->path);
});
