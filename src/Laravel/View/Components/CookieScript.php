<?php

declare(strict_types=1);

namespace Shieldon\Laravel\View\Components;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Shieldon\Core\Inspection\Filters\CookieFilter;

/**
 * <x-shieldon::cookie-script /> prints the inline <script> that sets the
 * cookie CookieFilter checks for (by default ssjd=1, 30 days). Put it in
 * the <head> of the layout every protected page uses, before @vite and the
 * page's own scripts. Pass a CSP nonce when the site uses one:
 * <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />.
 *
 * It does nothing unless Filters\CookieFilter is in shieldon.stages.
 */
final class CookieScript extends Component
{
    public function __construct(private readonly CookieFilter $filter, public ?string $nonce = null) {}

    public function render(): HtmlString
    {
        return new HtmlString($this->filter->script($this->nonce));
    }
}
