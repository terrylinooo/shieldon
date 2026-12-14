<?php

declare(strict_types=1);

namespace Shieldon\Core\Honeypot;

use RuntimeException;

/**
 * The trap file on disk (TrapSet as JSON), read on requests and written
 * by the command that generates it.
 *
 * What an instance read is kept with it and used again for as long as
 * the file's inode, size and times stay the same, so each load() after
 * the first costs one stat() of the file. Keep one instance for the
 * process (Laravel binds it as a singleton): a long-running worker
 * (Octane, RoadRunner, a queue worker) parses the file once and picks up
 * a new one on its next request. A PHP-FPM worker starts each request
 * afresh, so it parses the file, a few kilobytes of JSON, once per
 * request that reads it.
 *
 * load() never throws: a missing file, one that cannot be read and one
 * that does not hold a valid trap set all give null, and the stage does
 * nothing (problem() says why, for shieldon:doctor). Writing goes to a
 * temporary file renamed over the old one, so a request never reads
 * half a file.
 */
final class TrapFile
{
    /** A trap file of the most traps is about 60 KB. */
    public const MAX_BYTES = 1_048_576;

    /**
     * What the file held when it was last read, with the stat that read it.
     *
     * @var array{stamp: string, set: TrapSet|null, problem: string|null}|null
     */
    private ?array $read = null;

    public function __construct(public readonly string $path) {}

    /**
     * The traps, or null when the file is missing or cannot be used.
     */
    public function load(): ?TrapSet
    {
        return $this->entry()['set'];
    }

    /**
     * Why load() gives null ("missing", or what is wrong with the file),
     * or null when it gives the traps.
     */
    public function problem(): ?string
    {
        return $this->entry()['problem'];
    }

    public function exists(): bool
    {
        clearstatcache(true, $this->path);

        return is_file($this->path);
    }

    /**
     * Write $traps over the file, at once: to a temporary file in the
     * same directory, renamed into place.
     *
     * @throws RuntimeException when the file cannot be written.
     */
    public function write(TrapSet $traps): void
    {
        $directory = dirname($this->path);
        $temporary = is_dir($this->path) ? false : @tempnam($directory, '.shieldon-honeypot-');

        // tempnam() falls back to the system's directory when it cannot
        // write in this one, and resolves symbolic links and "." in it.
        if ($temporary === false || realpath(dirname($temporary)) !== realpath($directory)) {
            if (is_string($temporary)) {
                @unlink($temporary);
            }

            throw new RuntimeException(is_dir($this->path)
                ? sprintf('Cannot write the trap file %s: it is a directory.', $this->path)
                : sprintf('Cannot write the trap file in %s: the directory is not writable.', $directory));
        }

        if (@file_put_contents($temporary, $traps->toJson()) === false || ! @chmod($temporary, 0644) || ! @rename($temporary, $this->path)) {
            // @codeCoverageIgnoreStart
            @unlink($temporary);

            throw new RuntimeException(sprintf('Cannot write the trap file %s.', $this->path));
            // @codeCoverageIgnoreEnd
        }

        $this->read = null;
    }

    /**
     * @return array{stamp: string, set: TrapSet|null, problem: string|null}
     */
    private function entry(): array
    {
        clearstatcache(true, $this->path);
        $stat = file_exists($this->path) ? @stat($this->path) : false;

        if ($stat === false) {
            return ['stamp' => '', 'set' => null, 'problem' => 'missing'];
        }

        $stamp = implode(':', [$stat['dev'], $stat['ino'], $stat['size'], $stat['mtime'], $stat['ctime']]);
        if ($this->read !== null && $this->read['stamp'] === $stamp) {
            return $this->read;
        }

        return $this->read = ['stamp' => $stamp, ...$this->parse($stat['size'])];
    }

    /**
     * @return array{set: TrapSet|null, problem: string|null}
     */
    private function parse(int $size): array
    {
        if ($size > self::MAX_BYTES) {
            return ['set' => null, 'problem' => sprintf('larger than %d bytes', self::MAX_BYTES)];
        }

        $json = is_file($this->path) ? @file_get_contents($this->path) : false;

        if ($json === false) {
            return ['set' => null, 'problem' => 'cannot be read'];
        }

        try {
            return ['set' => TrapSet::fromJson($json), 'problem' => null];
        } catch (InvalidTrapFile $e) {
            return ['set' => null, 'problem' => $e->getMessage()];
        }
    }
}
