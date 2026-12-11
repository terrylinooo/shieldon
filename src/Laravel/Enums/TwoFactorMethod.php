<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

/**
 * Which second factor a code matched: the app's current code, or one of
 * the single-use recovery codes. The audit log records which, since a
 * recovery code in use is the sign of a lost phone or a leaked code.
 */
enum TwoFactorMethod: string
{
    case Totp = 'totp';
    case RecoveryCode = 'recovery_code';
}
