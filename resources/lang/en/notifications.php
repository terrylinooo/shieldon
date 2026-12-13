<?php

declare(strict_types=1);

// The keys, in dot notation, are those of
// Shieldon\Core\Alerts\AlertComposer::MESSAGES; a test compares the English
// wording of the two. The "approval" keys are Laravel's own.
return [
    'subject' => [
        'ban_escalated' => ':app: :ip is now banned for good',
        'temporary_ban' => ':app: :ip is banned for a while',
        'manual_ban' => ':app: :ip was banned by an administrator',
        'honeypot_ban' => ':app: :ip requested a decoy URL and is banned',
        'probe_ban' => ':app: :ip kept probing for paths scanners try and is banned',
        'stage_ban' => ':app: :ip is banned by an inspection stage',
    ],
    'intro' => [
        'ban_escalated' => 'A temporarily banned visitor kept sending requests in quick succession, so the ban became permanent. It stays until you lift it: php artisan shieldon:unban :ip',
        'temporary_ban' => 'A visitor tripped a filter. They are challenged until the ban expires or they solve the CAPTCHA.',
        'manual_ban' => 'An administrator banned this address.',
        'honeypot_ban' => 'A client requested one of the decoy URLs hidden in your scripts, which no person follows, so it was banned. The firewall log shows which one.',
        'probe_ban' => 'A client kept requesting paths vulnerability scanners try (such as /.env or /wp-login.php) that no route of your app answers, so it was banned. The firewall log shows which paths.',
        'stage_ban' => 'A stage of the inspection pipeline denied this address and asked for a ban. The firewall log shows the stage\'s reason.',
    ],
    'summary' => [
        'ban_escalated' => ':app: :count more ban made permanent during this period|:app: :count more bans made permanent during this period',
        'temporary_ban' => ':app: :count more temporary ban during this period|:app: :count more temporary bans during this period',
        'manual_ban' => ':app: :count more manual ban during this period|:app: :count more manual bans during this period',
        'honeypot_ban' => ':app: :count more decoy URL ban during this period|:app: :count more decoy URL bans during this period',
        'probe_ban' => ':app: :count more scanner probe ban during this period|:app: :count more scanner probe bans during this period',
        'stage_ban' => ':app: :count more stage ban during this period|:app: :count more stage bans during this period',
    ],
    'summary_intro' => 'Only the first alert of a kind in each period is sent, so a flood of bans does not flood this channel. These were held back; the firewall logs list every one.',
    'test' => [
        'subject' => ':app: test alert',
        'intro' => 'Shieldon alerts reach this channel. Nothing was banned.',
    ],
    'ip' => 'IP address',
    'reason' => 'Reason',
    'attempts' => 'Requests in a row',
    'expires' => 'Expires',
    'never' => 'Never',
    'time' => 'Time',
    'from' => 'From',
    'until' => 'Until',
    'site' => 'Site',
    // Laravel's own (no AlertComposer key): the approval_requested alert,
    // written by Shieldon\Laravel\Notifications\AlertNotifier::approval().
    'approval' => [
        'subject' => [
            'ban_ip' => ':app: an agent asks to ban :ip',
            'unban_ip' => ':app: an agent asks to lift the ban on :ip',
            'sync_edge' => ':app: an agent asks to sync the edge firewalls',
        ],
        'intro' => 'The API key “:key” asked for this through the MCP server. Nothing is done until a person approves it on the panel’s Approvals page; left undecided, it expires.',
        'key' => 'API key',
        'duration' => 'Ban for',
        'days' => ':count day|:count days',
        'hours' => ':count hour|:count hours',
        'minutes' => ':count minute|:count minutes',
        'seconds' => ':count second|:count seconds',
        'permanent' => 'Permanent, until lifted',
        'note' => 'Why, in the agent’s words',
        'decide' => 'Approve or reject',
    ],
];
