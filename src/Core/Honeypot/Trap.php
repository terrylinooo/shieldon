<?php

declare(strict_types=1);

namespace Shieldon\Core\Honeypot;

/**
 * One decoy URL: a path no person ever asks for, which only the site's
 * scripts mention.
 *
 * - path: the path as the scripts carry it, from the site's root.
 * - family: the keyword it was made for ("paypal", "invoice"), so the
 *   front-end build can dress it up to fit.
 * - name: a JavaScript identifier the build may give it
 *   ("paypalCaptureUrl"); the build makes it unique in each file.
 *
 * A path is two to twelve segments of letters, digits, ".", "_", "~" and
 * "-", each starting with a letter, a digit or "_": no "." or ".." segment, no
 * "//", no trailing "/", no query and nothing to decode, so it reads the
 * same to every router and to RequestPath. Letter case does not count
 * when a request is matched (TrapSet::match()).
 */
final readonly class Trap
{
    public const PATH = '#^(?:/[A-Za-z0-9_][A-Za-z0-9._~-]*){2,12}\z#';

    public const MAX_PATH = 200;

    public const FAMILY = '/^[a-z0-9][a-z0-9-]{0,31}\z/';

    public const NAME = '/^[A-Za-z_$][A-Za-z0-9_$]{0,63}\z/';

    /**
     * @throws InvalidTrapFile when the path, the family or the name does not fit.
     */
    public function __construct(
        public string $path,
        public string $family,
        public string $name,
    ) {
        if (strlen($path) > self::MAX_PATH || preg_match(self::PATH, $path) !== 1) {
            throw new InvalidTrapFile(sprintf(
                '"%s" is not a trap path: give two to twelve segments of letters, digits, ".", "_", "~" and "-", each starting with a letter, a digit or "_", at most %d characters in all.',
                $path,
                self::MAX_PATH,
            ));
        }

        if (preg_match(self::FAMILY, $family) !== 1) {
            throw new InvalidTrapFile(sprintf('The trap "%s" has the family "%s"; use lower case letters, digits and "-".', $path, $family));
        }

        if (preg_match(self::NAME, $name) !== 1) {
            throw new InvalidTrapFile(sprintf('The trap "%s" has the name "%s", which is not a JavaScript identifier.', $path, $name));
        }
    }

    /**
     * The key requests are matched by: the path in lower case.
     */
    public function key(): string
    {
        return strtolower($this->path);
    }

    /**
     * @return array{path: string, family: string, name: string}
     */
    public function toArray(): array
    {
        return ['path' => $this->path, 'family' => $this->family, 'name' => $this->name];
    }
}
