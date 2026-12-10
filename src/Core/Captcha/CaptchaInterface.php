<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

use Shieldon\Core\Inspection\Visitor;

/**
 * A CAPTCHA a challenged visitor solves to prove they are a person.
 *
 * A driver renders its part of the challenge form and later checks what
 * the visitor sent back. Drivers keep no state between the two calls in
 * the PHP process, so the form and the answer may be handled by different
 * workers.
 */
interface CaptchaInterface
{
    /**
     * The form fields and scripts of the challenge, as an HTML fragment
     * placed inside a <form method="post">. Every value in it is escaped.
     */
    public function form(Visitor $visitor, FormOptions $options): string;

    /**
     * Whether the posted form fields solve the challenge for this visitor.
     * Any error (a missing field, a provider that cannot be reached) is a
     * failure, never a pass.
     *
     * @param  array<array-key, mixed>  $input  The parsed request body.
     */
    public function verify(Visitor $visitor, array $input): bool;
}
