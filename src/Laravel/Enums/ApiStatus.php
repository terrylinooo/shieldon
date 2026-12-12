<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * Whether the REST API at {panel.path}/api/v1 is there, and if not, why.
 */
enum ApiStatus: string
{
    /** On: scripts and agents can call it with a key. */
    case Available = 'available';

    /** Turned off with SHIELDON_API_ENABLED=false (shieldon.api.enabled). */
    case Disabled = 'disabled';

    /** On, but the routes are cached and the cache has no API (it was made before). */
    case NotRouted = 'not_routed';

    /** Gate mode: keys belong to the panel's own accounts, so there is no API. */
    case Gate = 'gate';
}
