<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip is now banned for good',
        'temporary_ban' => ':app: :ip is banned for a while',
        'manual_ban' => ':app: :ip was banned by an administrator',
    ],
    'intro' => [
        'ban_escalated' => 'A temporarily banned visitor kept sending requests in quick succession, so the ban became permanent. It stays until you lift it: php artisan shieldon:unban :ip',
        'temporary_ban' => 'A visitor tripped a filter. They are challenged until the ban expires or they solve the CAPTCHA.',
        'manual_ban' => 'An administrator banned this address.',
    ],
    'ip' => 'IP address',
    'reason' => 'Reason',
    'attempts' => 'Requests in a row',
    'expires' => 'Expires',
    'never' => 'Never',
    'time' => 'Time',
    'site' => 'Site',
];
