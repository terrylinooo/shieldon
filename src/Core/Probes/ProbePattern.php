<?php

declare(strict_types=1);

namespace Shieldon\Core\Probes;

use Shieldon\Core\Components\Glob;

/**
 * One path vulnerability scanners try, as an administrator writes it:
 *
 * - "/wp-login.php": that path, from the root.
 * - "/wp-admin/": a trailing "/" takes the path and everything below it.
 * - "**\/.env": "**\/" at the start matches at any depth ("/.env",
 *   "/api/.env", "/laravel/core/.env").
 * - "/*.sql", "**\/phpmyadmin*\/": "*" stands for any run of characters
 *   within one segment, none included; it never spans a "/".
 *
 * Letter case is ignored. Patterns are compared with paths decoded and
 * resolved (ProbeCatalogue::segments()), so they hold no "%", "." or ".."
 * segment, nor an empty one, nor a segment ending with a dot (a path's
 * trailing dots are dropped, so such a pattern would never match). A pattern needs at least MIN_LITERAL
 * characters besides "*" and "/", so "/*" or "**\/*" cannot take every
 * path, and at most MAX_STARS stars.
 *
 * No regular expression is built from it: a segment with a star is
 * matched by Glob, which never backtracks, and the others by comparing
 * strings. A path of n segments costs at most n tries of a pattern of k
 * segments ("**\/" only), each of k comparisons.
 */
final readonly class ProbePattern
{
    /**
     * What a pattern may look like (the panel checks it before storing
     * one; parse() checks the rest): "/" or "**\/", then segments of
     * letters, digits and the characters a URL path takes besides "%",
     * an optional trailing "/", at most MAX_LENGTH characters.
     */
    public const SYNTAX = '~^(?=.{2,200}\z)(?:/|\*\*/)[A-Za-z0-9._\~!$&\'()*+,;=:@-]+(?:/[A-Za-z0-9._\~!$&\'()*+,;=:@-]+)*/?\z~';

    public const MAX_LENGTH = 200;

    /** The fewest characters besides "*" and "/" a pattern needs. */
    public const MIN_LITERAL = 3;

    public const MAX_STARS = 8;

    /** The pattern as written, in lower case. */
    public string $pattern;

    /** Whether it matches at any depth ("**\/" at its start). */
    public bool $anywhere;

    /** Whether it takes everything below its path too (a trailing "/"). */
    public bool $directory;

    /**
     * @var list<string>
     */
    public array $segments;

    /**
     * Its first segment without a star, which every path it matches has
     * among its segments (ProbeCatalogue indexes it); null when each has one.
     */
    public ?string $literal;

    /**
     * @param  list<string>  $segments
     */
    private function __construct(string $pattern, bool $anywhere, bool $directory, array $segments)
    {
        $this->pattern = $pattern;
        $this->anywhere = $anywhere;
        $this->directory = $directory;
        $this->segments = $segments;
        $literal = null;

        foreach ($segments as $segment) {
            if (! str_contains($segment, '*')) {
                $literal = $segment;

                break;
            }
        }

        $this->literal = $literal;
    }

    /**
     * @throws InvalidProbePattern when the pattern does not fit the syntax above.
     */
    public static function parse(string $pattern): self
    {
        $lower = strtolower(trim($pattern));

        if (preg_match(self::SYNTAX, $lower) !== 1) {
            throw new InvalidProbePattern(sprintf(
                'Probe pattern "%s" must start with "/" or "**/" and hold at most %d characters: letters, digits, "/", "*" and . _ ~ ! $ & \' ( ) + , ; = : @ -.',
                self::quote($pattern), self::MAX_LENGTH,
            ));
        }

        $anywhere = str_starts_with($lower, '**/');
        $directory = str_ends_with($lower, '/');
        $segments = explode('/', trim(substr($lower, $anywhere ? 3 : 1), '/'));

        foreach ($segments as $segment) {
            if ($segment === '.' || $segment === '..' || str_contains($segment, '**')) {
                throw new InvalidProbePattern(sprintf('Probe pattern "%s" may not hold a "." or ".." segment, nor "**" but at its start.', $lower));
            }

            if (str_ends_with($segment, '.')) {
                throw new InvalidProbePattern(sprintf(
                    'Probe pattern "%s" may not end a segment with a dot: paths are compared without their trailing dots, so it would never match.', $lower,
                ));
            }
        }

        if (strlen(str_replace(['*', '/'], '', $lower)) < self::MIN_LITERAL) {
            throw new InvalidProbePattern(sprintf('Probe pattern "%s" needs at least %d characters besides "*" and "/", or it would take almost every path.', $lower, self::MIN_LITERAL));
        }

        if (substr_count($lower, '*') - ($anywhere ? 2 : 0) > self::MAX_STARS) {
            throw new InvalidProbePattern(sprintf('Probe pattern "%s" may hold at most %d stars.', $lower, self::MAX_STARS));
        }

        return new self($lower, $anywhere, $directory, $segments);
    }

    /**
     * Whether the path of $segments (ProbeCatalogue::segments(): lower
     * case, resolved) is this pattern's.
     *
     * @param  list<string>  $segments
     */
    public function matches(array $segments): bool
    {
        $size = count($this->segments);
        $count = count($segments);

        if ($count < $size || (! $this->directory && ! $this->anywhere && $count !== $size)) {
            return false;
        }

        // Where the pattern's first segment may sit: the root, the one
        // place that ends the path, or (a directory at any depth) anywhere.
        $last = $count - $size;
        $starts = match (true) {
            ! $this->anywhere => [0],
            ! $this->directory => [$last],
            default => range(0, $last),
        };

        foreach ($starts as $start) {
            if ($this->matchesAt($segments, $start)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  list<string>  $segments
     */
    private function matchesAt(array $segments, int $start): bool
    {
        foreach ($this->segments as $offset => $segment) {
            $subject = $segments[$start + $offset];

            if (str_contains($segment, '*') ? ! Glob::matches($segment, $subject) : $segment !== $subject) {
                return false;
            }
        }

        return true;
    }

    /**
     * The pattern as given, cut short and without control characters, to
     * quote in a message.
     */
    private static function quote(string $pattern): string
    {
        $clean = (string) preg_replace('/[\x00-\x1F\x7F]/', '?', $pattern);

        return strlen($clean) > 80 ? substr($clean, 0, 77).'...' : $clean;
    }
}
