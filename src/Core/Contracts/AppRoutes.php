<?php

declare(strict_types=1);

namespace Shieldon\Core\Contracts;

use Shieldon\Core\Inspection\Visitor;

/**
 * The application's own routes, as far as a stage needs to know them: so
 * a path the app serves is never taken for a probe (ProbeRule), whatever
 * a pattern says.
 *
 * Implementations answer from the router's own matching, without the
 * request in flight (they may be asked about any visitor, the panel's
 * tester included), and must not throw: a path they cannot place is not
 * the app's.
 */
interface AppRoutes
{
    /**
     * What of the app answers the visitor's method, host and path: a label
     * for people (a route's name or path), or null when nothing does but a
     * route that answers every path (a fallback, a catch-all).
     */
    public function answering(Visitor $visitor): ?string;
}
