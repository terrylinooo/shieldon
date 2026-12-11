<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\Suppressed;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Rule;

it('writes an escalated ban', function () {
    $alert = (new AlertComposer('example.com', 'Asia/Taipei'))->forEvent(new BanEscalated(new Visitor('192.0.2.1'), Reason::SecondlyLimit, 10, Timestamp::at(1_700_000_000)));

    expect($alert->kind)->toBe(AlertKind::BanEscalated)
        ->and($alert->ip)->toBe('192.0.2.1')
        ->and($alert->subject)->toBe('example.com: 192.0.2.1 is now banned for good')
        ->and($alert->details)->toBe([
            'IP address' => '192.0.2.1',
            'Reason' => 'secondly_limit',
            'Requests in a row' => '10',
            'Expires' => 'Never',
            'Time' => '2023-11-15 06:13:20 CST',
            'Site' => 'example.com',
        ]);
});

it('writes temporary and manual bans', function () {
    $composer = new AlertComposer(timezone: new DateTimeZone('UTC'));
    $now = Timestamp::at(1_700_000_000);

    $temporary = $composer->forEvent(new IpBanned(Rule::temporaryDeny('192.0.2.2', Reason::MinutelyLimit, $now, $now->modify('+1 hour')), manual: false));
    $manual = $composer->forEvent(new IpBanned(Rule::deny('192.0.2.3', Reason::ManualBan, $now), manual: true));

    expect($temporary->kind)->toBe(AlertKind::TemporaryBan)
        ->and($temporary->subject)->toBe('Shieldon: 192.0.2.2 is banned for a while')
        ->and($temporary->details)->toBe([
            'IP address' => '192.0.2.2',
            'Reason' => 'minutely_limit',
            'Expires' => '2023-11-14 23:13:20 UTC',
            'Time' => '2023-11-14 22:13:20 UTC',
        ])
        ->and($manual->kind)->toBe(AlertKind::ManualBan)
        ->and($manual->subject)->toBe('Shieldon: 192.0.2.3 was banned by an administrator')
        ->and($manual->details['Expires'])->toBe('Never');
});

it('writes the summary of held back alerts', function (AlertKind $kind, int $count, string $subject) {
    $alert = (new AlertComposer)->summary(new Suppressed($kind, $count, Timestamp::at(1_700_000_400), Timestamp::at(1_700_001_000)));

    expect($alert->kind)->toBe($kind)
        ->and($alert->subject)->toBe($subject)
        ->and($alert->ip)->toBeNull()
        ->and($alert->details)->toBe(['From' => '2023-11-14 22:20:00 UTC', 'Until' => '2023-11-14 22:30:00 UTC']);
})->with([
    [AlertKind::BanEscalated, 1, 'Shieldon: 1 more ban made permanent during this period'],
    [AlertKind::BanEscalated, 5, 'Shieldon: 5 more bans made permanent during this period'],
    [AlertKind::TemporaryBan, 2, 'Shieldon: 2 more temporary bans during this period'],
    [AlertKind::ManualBan, 3, 'Shieldon: 3 more manual bans during this period'],
    [AlertKind::Test, 4, 'Shieldon: 4 more test alerts during this period'],
]);

it('writes a test alert', function () {
    $alert = (new AlertComposer('example.com'))->test(Timestamp::at(1_700_000_000));

    expect($alert->kind)->toBe(AlertKind::Test)
        ->and($alert->subject)->toBe('example.com: test alert')
        ->and($alert->details)->toBe(['Time' => '2023-11-14 22:13:20 UTC', 'Site' => 'example.com']);
});
