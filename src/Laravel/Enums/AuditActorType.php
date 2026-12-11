<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * Who made a change the audit log records.
 */
enum AuditActorType: string
{
    /** One of the panel's own accounts; the id is the account's. */
    case Account = 'account';

    /** One of the app's users, in gate mode; the id is the app's. */
    case AppUser = 'app_user';

    /** An Artisan command run on the server. */
    case Console = 'console';

    /** No one signed in: a failed sign-in. */
    case Guest = 'guest';
}
