<?php

declare(strict_types=1);

namespace Shieldon\Laravel\System;

use RuntimeException;

/**
 * A failed check in the doctor's own words. Its message is fixed text
 * (and names, numbers), so it is shown as is; any other exception's
 * message comes from outside (a driver, a provider, the database) and
 * goes through the report's redaction first.
 */
final class HealthFailure extends RuntimeException {}
