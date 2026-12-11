<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * Who may sign in to the admin panel (shieldon.panel.auth).
 */
enum PanelAuthMode: string
{
    /** Shieldon's own accounts and login page; the default. */
    case Shieldon = 'shieldon';

    /** The app's users, through the viewShieldon gate (for SSO). */
    case Gate = 'gate';
}
