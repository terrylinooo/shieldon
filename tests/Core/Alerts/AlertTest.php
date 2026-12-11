<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Alerts\Truncate;
use Shieldon\Core\Enums\AlertKind;

it('writes itself as plain text, details one per line', function () {
    $alert = new Alert(AlertKind::ManualBan, 'Subject', 'Intro.', ['IP address' => '192.0.2.1', 'Reason' => 'manual_ban'], '192.0.2.1');

    expect($alert->text())->toBe("Subject\nIntro.\nIP address: 192.0.2.1\nReason: manual_ban")
        ->and((new Alert(AlertKind::Test, 'S', 'I'))->text())->toBe("S\nI");
});

it('truncates to a number of characters, not bytes', function () {
    expect(Truncate::to('short', 10))->toBe('short')
        ->and(Truncate::to(str_repeat('封', 10), 10))->toBe(str_repeat('封', 10))
        ->and(Truncate::to(str_repeat('封', 11), 10))->toBe(str_repeat('封', 9).'…')
        ->and(Truncate::to(str_repeat('a', 11), 10))->toBe(str_repeat('a', 9).'…');
});

it('truncates text that is not UTF-8 by bytes', function () {
    expect(Truncate::to(str_repeat("\xFF", 11), 10))->toBe(str_repeat("\xFF", 7).'...');
});
