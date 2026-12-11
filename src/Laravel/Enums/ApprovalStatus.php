<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * Where an agent's request for approval stands. Expired is never
 * stored: it is a pending request past its expiry.
 */
enum ApprovalStatus: string
{
    case Pending = 'pending';

    /** Approved and done. */
    case Approved = 'approved';

    case Rejected = 'rejected';

    /** Approved, but it could not be done any more (the key was revoked, a hard limit now refuses it). */
    case Failed = 'failed';

    case Expired = 'expired';
}
