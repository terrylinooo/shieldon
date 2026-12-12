<?php

declare(strict_types=1);

return [
    'challenge' => [
        'title' => 'Please confirm you are human',
        'heading' => 'Unusual activity detected',
        'message' => 'We noticed unusual activity from your network. Please complete the check below to continue.',
        'submit' => 'Continue',
        'failed' => 'That did not work, or the check expired. Please try again.',
        'reload' => 'Get a new check',
        // The CAPTCHA's own texts, by driver (see FormOptions). Add a
        // driver of your own under its name.
        'captcha' => [
            'noscript' => 'This check needs JavaScript. Please turn it on and reload the page.',
            'image' => [
                'label' => 'Type the characters shown in the image',
                'alt' => 'Distorted characters to type into the field below',
            ],
            'pow' => [
                'blocked' => 'This check runs a script in your browser. If this message stays, JavaScript is off or blocked: turn it on and reload the page, or, if it is on, the site\'s security settings are blocking the check; please contact the site.',
                'working' => 'Checking your browser…',
                'done' => 'Done. Continuing…',
                'ready' => 'Done. Press the button to continue.',
                'failed' => 'Your browser could not finish the check. Send the form to try a new one.',
            ],
            'slider' => [
                'blocked' => 'This check runs a script in your browser. If this message stays, JavaScript is off or blocked: turn it on and reload the page, or, if it is on, the site\'s security settings are blocking the check; please contact the site.',
                'hint' => 'Drag the slider, or move it with the arrow keys and press Enter, to fit the piece into the gap.',
                'track' => 'Drag to fit the piece',
                'done' => 'Sending your answer…',
                'ready' => 'Press the button to send your answer.',
                'alt' => 'A picture with a piece cut out',
                'handle' => 'Position of the piece',
                'refresh' => 'Get a new puzzle',
                'locked' => 'Too many wrong tries. Please wait up to :minutes min, then reload the page.',
            ],
        ],
    ],
    'rejection' => [
        'title' => 'Access denied',
        'heading' => 'Access denied',
        'message' => 'Your request was blocked by the security rules of this site.',
    ],
    'queue' => [
        'title' => 'Please wait',
        'heading' => 'This site is busy',
        'message' => 'Too many people are visiting right now. Please wait a moment and try again.',
        'position' => 'Visitors ahead of you: :position',
        'retry' => 'Try again',
    ],
    'wait' => 'This ends in about :time.',
    'seconds' => ':count second|:count seconds',
    'minutes' => ':count minute|:count minutes',
    'hours' => ':count hour|:count hours',
    'contact' => 'Think this is a mistake?',
    'contact_link' => 'Contact the site owner',
    'reason' => 'Reference:',
    'json' => [
        'challenge' => 'Please confirm you are human.',
        'failed' => 'The check failed. Please try again.',
        'deny' => 'Access denied.',
        'queue' => 'This site is busy. Please try again later.',
    ],
];
