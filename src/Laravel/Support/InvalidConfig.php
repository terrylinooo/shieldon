<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Support;

use InvalidArgumentException;

/**
 * A value in config/shieldon.php that does not fit, in Shieldon's own
 * words: the message names the configuration key and quotes no
 * credential, so the doctor shows it as is.
 */
final class InvalidConfig extends InvalidArgumentException {}
