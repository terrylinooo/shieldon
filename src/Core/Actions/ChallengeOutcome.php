<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

/**
 * What came of a visitor's answer to a challenge.
 */
enum ChallengeOutcome: string
{
    /** The CAPTCHA is solved: the temporary ban is lifted and the counts start over. */
    case Passed = 'passed';

    /** The answer is wrong, expired or missing; the visitor may try again. */
    case Failed = 'failed';

    /** The visitor is banned for good; a CAPTCHA cannot lift that. */
    case Denied = 'denied';
}
