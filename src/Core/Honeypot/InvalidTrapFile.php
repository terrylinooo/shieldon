<?php

declare(strict_types=1);

namespace Shieldon\Core\Honeypot;

use InvalidArgumentException;

/**
 * A trap file, or one of its traps, that cannot be used. The message
 * says what is wrong; it never quotes more of the file than a path.
 */
final class InvalidTrapFile extends InvalidArgumentException {}
