<?php

declare(strict_types=1);

namespace Shieldon\Laravel\View\Components;

use Illuminate\Support\HtmlString;
use Illuminate\View\Component;
use Shieldon\Core\Inspection\Filters\CookieFilter;

/**
 * <x-shieldon::cookie-script /> prints the script the cookie filter checks
 * for. Put it in the layout of every page the filter protects. Pass a CSP
 * nonce when the site uses one: <x-shieldon::cookie-script :nonce="Vite::cspNonce()" />.
 */
final class CookieScript extends Component
{
    public function __construct(private readonly CookieFilter $filter, public ?string $nonce = null) {}

    public function render(): HtmlString
    {
        return new HtmlString($this->filter->script($this->nonce));
    }
}
