<?php

declare(strict_types=1);

namespace Shieldon\Core\Captcha;

/**
 * A CAPTCHA whose form needs styles of its own.
 *
 * The page puts them in a <style> element in its <head>, with the CSP
 * nonce if it has one, so the form's markup carries no style attribute
 * for a policy to refuse. Shieldon's challenge layout does this for any
 * driver that implements this interface, an app's own included; a page
 * of your own must do it too.
 */
interface HasStyles
{
    /**
     * A stylesheet, as plain CSS without a <style> element.
     */
    public function styles(): string;
}
