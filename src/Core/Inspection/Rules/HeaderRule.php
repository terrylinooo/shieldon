<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection\Rules;

use InvalidArgumentException;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;

/**
 * Denies requests by their headers.
 *
 * - $deny maps a header name to fragments; a header containing one of them
 *   (case-insensitive) is denied.
 * - $require lists headers every browser sends, such as Accept,
 *   Accept-Language and Accept-Encoding (2.x strict mode); a request that
 *   lacks one of them, or sends it blank, is denied.
 */
final readonly class HeaderRule implements Stage
{
    /**
     * @var array<string, list<string>> Lower-cased header name => fragments.
     */
    private array $deny;

    /**
     * @var list<string> Lower-cased header names.
     */
    private array $require;

    /**
     * @param  array<string, string|iterable<string>>  $deny
     * @param  iterable<string>  $require
     *
     * @throws InvalidArgumentException when a header name or fragment is blank.
     */
    public function __construct(array $deny = [], iterable $require = [])
    {
        $list = [];

        foreach ($deny as $name => $fragments) {
            $list[self::name($name)] = Fragments::from(is_string($fragments) ? [$fragments] : $fragments, 'header');
        }

        $this->deny = $list;

        $names = [];

        foreach ($require as $name) {
            $names[] = self::name($name);
        }

        $this->require = $names;
    }

    public function inspect(Visitor $visitor): ?Verdict
    {
        foreach ($this->deny as $name => $fragments) {
            $value = $visitor->header($name);

            if ($value !== null && Fragments::find($value, $fragments) !== null) {
                return Verdict::deny(Reason::HeaderDenied, $name);
            }
        }

        foreach ($this->require as $name) {
            if (trim($visitor->header($name) ?? '') === '') {
                return Verdict::deny(Reason::HeaderDenied, 'missing '.$name);
            }
        }

        return null;
    }

    private static function name(mixed $name): string
    {
        if (! is_string($name) || trim($name) === '') {
            throw new InvalidArgumentException('Header names must be non-blank strings.');
        }

        return strtolower(trim($name));
    }
}
