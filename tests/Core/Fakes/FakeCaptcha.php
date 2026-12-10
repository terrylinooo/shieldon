<?php

declare(strict_types=1);

namespace Shieldon\Tests\Core\Fakes;

use Shieldon\Core\Captcha\CaptchaInterface;
use Shieldon\Core\Captcha\FormOptions;
use Shieldon\Core\Inspection\Visitor;

/**
 * Passes the answer "human" and records how often it was asked.
 */
final class FakeCaptcha implements CaptchaInterface
{
    public int $verified = 0;

    public function form(Visitor $visitor, FormOptions $options): string
    {
        return '<input name="answer" aria-label="Answer">';
    }

    public function verify(Visitor $visitor, array $input): bool
    {
        $this->verified++;

        return ($input['answer'] ?? null) === 'human';
    }
}
