<?php

declare(strict_types=1);

namespace Shieldon\Core\Probes;

/**
 * The paths vulnerability scanners try, in named groups, and the
 * exceptions an administrator made, compiled once for ProbeRule.
 *
 * The groups Shieldon ships are DefaultCatalogue's; a platform passes
 * them, or its own (Laravel: shieldon.probes.catalogue and
 * shieldon.probes.extra, less the groups switched off, with the
 * administrator's own patterns as the group CUSTOM). A path is a probe
 * when a pattern of a group matches it and no exception does.
 *
 * Paths are compared as segments() reads them: decoded once and resolved
 * (Visitor::$normalizedPath: no "//", "." or ".." segments), a "\" read as
 * "/" (as IIS does) and resolved again, each segment cut at a NUL byte,
 * without trailing dots and spaces (as Windows does), in lower case. So
 * "/%2eenv", "//.env", "/x/../.env", "/.ENV", "/.env." and "/.env%00.txt"
 * are all "/.env". These are the spellings a server on Windows, or a
 * file system, reads as the same file; so "/report." is read as
 * "/report" too, which is why a pattern may not end a segment with a dot.
 *
 * Each pattern is indexed by a segment of it without a star
 * (ProbePattern::$literal): a path is compared only with the patterns
 * whose segment it has, and with those that have none ("/*.sql",
 * "**\/phpmyadmin*\/"), which every path is compared with (Glob, linear
 * in the path's length). So a request costs a hash lookup per segment of
 * its path, plus a comparison per pattern with a star in each segment
 * (about 30 in DefaultCatalogue, 40 with php_files, and those of the
 * administrator); patterns without stars add nothing. A path longer than
 * MAX_PATH bytes is not compared (web servers refuse longer request
 * lines by default).
 */
final readonly class ProbeCatalogue
{
    /** The group of the administrator's own patterns. */
    public const CUSTOM = 'custom';

    /** What a group's name may look like. */
    public const GROUP_NAME = '/^[a-z][a-z0-9_]{0,31}\z/';

    /** The most patterns a catalogue holds, its exceptions apart. */
    public const MAX_PATTERNS = 5000;

    public const MAX_PATH = 8192;

    /**
     * @var list<ProbePattern>
     */
    private array $patterns;

    /**
     * The group of each pattern, by its index in $patterns.
     *
     * @var list<string>
     */
    private array $groups;

    /**
     * @var array{array<string, list<int>>, list<int>}
     */
    private array $index;

    /**
     * @var list<ProbePattern>
     */
    private array $exceptions;

    /**
     * @var array{array<string, list<int>>, list<int>}
     */
    private array $exceptionIndex;

    /**
     * @param  array<array-key, iterable<mixed>>  $groups  Patterns by group name, in the order they are tried.
     * @param  iterable<mixed>  $exceptions  Patterns of the paths that are never probes.
     *
     * @throws InvalidProbePattern when a group's name or a pattern does not fit, or there are more than MAX_PATTERNS (InvalidProbePattern::$inExceptions for an exception's).
     */
    public function __construct(array $groups, iterable $exceptions = [])
    {
        $patterns = [];
        $names = [];

        foreach ($groups as $group => $list) {
            if (! is_string($group) || preg_match(self::GROUP_NAME, $group) !== 1) {
                throw new InvalidProbePattern(sprintf('"%s" is not a probe group name: use lower case letters, digits and "_", starting with a letter.', $group));
            }

            foreach ($list as $pattern) {
                $patterns[] = self::pattern($pattern);
                $names[] = $group;
            }
        }

        if (count($patterns) > self::MAX_PATTERNS) {
            throw new InvalidProbePattern(sprintf('A probe catalogue holds at most %d patterns, %d given.', self::MAX_PATTERNS, count($patterns)));
        }

        $excepted = [];

        foreach ($exceptions as $pattern) {
            try {
                $excepted[] = self::pattern($pattern);
            } catch (InvalidProbePattern $e) {
                throw $e->inExceptions();
            }
        }

        if (count($excepted) > self::MAX_PATTERNS) {
            throw new InvalidProbePattern(sprintf('A probe catalogue holds at most %d exceptions, %d given.', self::MAX_PATTERNS, count($excepted)), inExceptions: true);
        }

        $this->patterns = $patterns;
        $this->groups = $names;
        $this->index = self::index($patterns);
        $this->exceptions = $excepted;
        $this->exceptionIndex = self::index($excepted);
    }

    /**
     * What the catalogue says of a path: null when no pattern matches it,
     * else the first pattern that does (in the order of the groups), with
     * the exception that lets it through, if any.
     *
     * @param  string  $path  The path decoded and resolved, as Visitor::$normalizedPath holds it.
     */
    public function find(string $path): ?ProbeMatch
    {
        $segments = self::segments($path);

        if ($segments === null || $segments === []) {
            return null;
        }

        $found = self::first($this->patterns, $this->index, $segments);

        if ($found === null) {
            return null;
        }

        $exception = self::first($this->exceptions, $this->exceptionIndex, $segments);

        return new ProbeMatch(
            '/'.implode('/', $segments),
            $this->groups[$found],
            $this->patterns[$found]->pattern,
            $exception === null ? null : $this->exceptions[$exception]->pattern,
        );
    }

    /**
     * Whether a request for $path is a probe: a pattern matches it, and
     * no exception does.
     */
    public function isProbe(string $path): bool
    {
        return $this->find($path)?->isProbe() === true;
    }

    /**
     * The number of patterns, the exceptions apart.
     */
    public function count(): int
    {
        return count($this->patterns);
    }

    /**
     * A decoded, resolved path as the patterns read it (see the class), by
     * segment; null when it is longer than MAX_PATH bytes.
     *
     * @return list<string>|null
     */
    public static function segments(string $path): ?array
    {
        if (strlen($path) > self::MAX_PATH) {
            return null;
        }

        $segments = [];

        foreach (explode('/', str_replace('\\', '/', $path)) as $segment) {
            $nul = strpos($segment, "\0");
            $segment = $nul === false ? $segment : substr($segment, 0, $nul);

            if ($segment === '..') {
                array_pop($segments);

                continue;
            }

            $segment = rtrim(strtolower($segment), '. ');

            if ($segment !== '') {
                $segments[] = $segment;
            }
        }

        return $segments;
    }

    /**
     * @throws InvalidProbePattern
     */
    private static function pattern(mixed $pattern): ProbePattern
    {
        if (! is_string($pattern)) {
            throw new InvalidProbePattern(sprintf('A probe pattern must be a string, %s given.', get_debug_type($pattern)));
        }

        return ProbePattern::parse($pattern);
    }

    /**
     * The patterns by their literal segment, and those without one.
     *
     * @param  list<ProbePattern>  $patterns
     * @return array{array<string, list<int>>, list<int>}
     */
    private static function index(array $patterns): array
    {
        $byLiteral = [];
        $wild = [];

        foreach ($patterns as $number => $pattern) {
            if ($pattern->literal === null) {
                $wild[] = $number;
            } else {
                $byLiteral[$pattern->literal][] = $number;
            }
        }

        return [$byLiteral, $wild];
    }

    /**
     * The index of the first pattern that matches $segments, or null.
     *
     * @param  list<ProbePattern>  $patterns
     * @param  array{array<string, list<int>>, list<int>}  $index
     * @param  list<string>  $segments
     */
    private static function first(array $patterns, array $index, array $segments): ?int
    {
        [$byLiteral, $candidates] = $index;

        foreach (array_unique($segments) as $segment) {
            if (isset($byLiteral[$segment])) {
                array_push($candidates, ...$byLiteral[$segment]);
            }
        }

        sort($candidates);

        foreach ($candidates as $number) {
            if ($patterns[$number]->matches($segments)) {
                return $number;
            }
        }

        return null;
    }
}
