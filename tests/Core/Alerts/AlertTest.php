<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\Alert;
use Shieldon\Core\Enums\AlertKind;

it('writes itself as plain text, details one per line', function () {
    $alert = new Alert(AlertKind::ManualBan, 'Subject', 'Intro.', ['IP address' => '192.0.2.1', 'Reason' => 'manual_ban'], '192.0.2.1');

    expect($alert->text())->toBe("Subject\nIntro.\nIP address: 192.0.2.1\nReason: manual_ban")
        ->and((new Alert(AlertKind::Test, 'S', 'I'))->text())->toBe("S\nI");
});
