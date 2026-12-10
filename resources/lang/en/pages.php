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
        'image_label' => 'Type the characters shown in the image',
        'image_alt' => 'Distorted characters to type into the field below',
        'noscript' => 'This check needs JavaScript. Please turn it on and reload the page.',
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
