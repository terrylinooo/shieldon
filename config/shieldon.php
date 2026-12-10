<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Enabled
    |--------------------------------------------------------------------------
    |
    | Turn the firewall off without removing the middleware.
    |
    */

    'enabled' => env('SHIELDON_ENABLED', true),

    /*
    |--------------------------------------------------------------------------
    | Inspection stages
    |--------------------------------------------------------------------------
    |
    | Classes implementing Shieldon\Core\Inspection\Stage, resolved from the
    | container and run in this order. The first stage that returns a verdict
    | decides; a visitor that passes every stage is allowed.
    |
    */

    'stages' => [
        //
    ],

];
