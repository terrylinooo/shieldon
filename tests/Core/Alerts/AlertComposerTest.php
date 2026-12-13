<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Core\Alerts\Suppressed;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Rule;

it('writes an escalated ban', function () {
    $alert = (new AlertComposer('example.com', 'Asia/Taipei'))->forBan(new BanEscalated(new Visitor('192.0.2.1'), Reason::SecondlyLimit, 10, Timestamp::at(1_700_000_000)));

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

    $temporary = $composer->forBan(new IpBanned(Rule::temporaryDeny('192.0.2.2', Reason::MinutelyLimit, $now, $now->modify('+1 hour')), manual: false));
    $manual = $composer->forBan(new IpBanned(Rule::deny('192.0.2.3', Reason::ManualBan, $now), manual: true));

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

it('writes the ban of a client that requested a decoy URL', function () {
    $now = Timestamp::at(1_700_000_000);
    $alert = (new AlertComposer(timezone: 'UTC'))->forBan(new IpBanned(Rule::deny('192.0.2.4', Reason::Honeypot, $now, $now->modify('+1 day')), manual: false));

    expect($alert->kind)->toBe(AlertKind::HoneypotBan)
        ->and($alert->subject)->toBe('Shieldon: 192.0.2.4 requested a decoy URL and is banned')
        ->and($alert->intro)->toContain('decoy URLs hidden in your scripts')
        ->and($alert->details)->toBe([
            'IP address' => '192.0.2.4',
            'Reason' => 'honeypot',
            'Expires' => '2023-11-15 22:13:20 UTC',
            'Time' => '2023-11-14 22:13:20 UTC',
        ]);
});

it('writes the ban of a client that kept probing for paths scanners try', function () {
    $now = Timestamp::at(1_700_000_000);
    $alert = (new AlertComposer(timezone: 'UTC'))->forBan(new IpBanned(Rule::deny('192.0.2.5', Reason::ScanProbe, $now, $now->modify('+1 day')), manual: false));

    expect($alert->kind)->toBe(AlertKind::ProbeBan)
        ->and($alert->subject)->toBe('Shieldon: 192.0.2.5 kept probing for paths scanners try and is banned')
        ->and($alert->intro)->toContain('/.env or /wp-login.php')
        ->and($alert->details['Reason'])->toBe('scan_probe');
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
    [AlertKind::HoneypotBan, 1, 'Shieldon: 1 more decoy URL ban during this period'],
    [AlertKind::HoneypotBan, 4, 'Shieldon: 4 more decoy URL bans during this period'],
    [AlertKind::ProbeBan, 1, 'Shieldon: 1 more scanner probe ban during this period'],
    [AlertKind::ProbeBan, 6, 'Shieldon: 6 more scanner probe bans during this period'],
    [AlertKind::StageBan, 2, 'Shieldon: 2 more stage bans during this period'],
]);

it('refuses an unknown time zone with an alert setting error', function () {
    expect(fn () => new AlertComposer(timezone: 'Mars/Olympus_Mons'))
        ->toThrow(fn (InvalidAlertSetting $e) => expect([$e->key, $e->getMessage()])->toBe(['timezone', 'The alert time zone "Mars/Olympus_Mons" is not a known time zone.']));
});

it('asks a messages closure for the messages once per alert, when it writes one', function () {
    $calls = 0;
    $composer = new AlertComposer('example.com', messages: function () use (&$calls): array {
        $calls++;

        return ['test.subject' => ':app：測試'];
    });

    expect($calls)->toBe(0);

    $alert = $composer->test(Timestamp::at(1_700_000_000));

    expect($calls)->toBe(1)
        ->and($alert->subject)->toBe('example.com：測試')
        ->and($alert->intro)->toBe(AlertComposer::MESSAGES['test.intro']);

    $composer->forBan(new BanEscalated(new Visitor('192.0.2.1'), Reason::SecondlyLimit, 10, Timestamp::at(1_700_000_000)));
    expect($calls)->toBe(2);

    $composer->forBan(new IpBanned(Rule::deny('192.0.2.3', Reason::ManualBan, Timestamp::at(1_700_000_000)), manual: true));
    expect($calls)->toBe(3);

    $composer->summary(new Suppressed(AlertKind::ManualBan, 2, Timestamp::at(0), Timestamp::at(600)));
    expect($calls)->toBe(4);
});

it('keeps every detail when a label is taken even with its English one added', function () {
    $alert = (new AlertComposer(messages: ['ip' => 'X (Requests in a row)', 'reason' => 'X', 'attempts' => 'X']))
        ->forBan(new BanEscalated(new Visitor('192.0.2.1'), Reason::SecondlyLimit, 10, Timestamp::at(1_700_000_000)));

    expect(array_slice($alert->details, 0, 3))->toBe([
        'X (Requests in a row)' => '192.0.2.1',
        'X' => 'secondly_limit',
        'X (Requests in a row) (attempts)' => '10',
    ]);
});

it('has no summary of nothing', function () {
    new Suppressed(AlertKind::ManualBan, 0, Timestamp::at(1_700_000_000), Timestamp::at(1_700_000_600));
})->throws(InvalidArgumentException::class, 'A summary counts at least one alert held back, 0 given.');

it('keeps every detail when two labels are worded the same', function () {
    $alert = (new AlertComposer('example.com', messages: ['from' => 'Zeit', 'until' => 'Zeit']))
        ->summary(new Suppressed(AlertKind::ManualBan, 2, Timestamp::at(1_700_000_400), Timestamp::at(1_700_000_600)));

    expect($alert->details)->toBe(['Zeit' => '2023-11-14 22:20:00 UTC', 'Zeit (Until)' => '2023-11-14 22:23:20 UTC', 'Site' => 'example.com']);
});

it('writes a test alert', function () {
    $alert = (new AlertComposer('example.com'))->test(Timestamp::at(1_700_000_000));

    expect($alert->kind)->toBeNull()
        ->and($alert->subject)->toBe('example.com: test alert')
        ->and($alert->details)->toBe(['Time' => '2023-11-14 22:13:20 UTC', 'Site' => 'example.com']);
});

it('adds the site\'s address to its line, not to the subject', function (string $site, string $line, string $subject) {
    $alert = (new AlertComposer($site, url: 'https://shop.example'))->test(Timestamp::at(1_700_000_000));

    expect($alert->subject)->toBe($subject)
        ->and($alert->details['Site'])->toBe($line);
})->with([
    'with a name' => ['Shop', 'Shop (https://shop.example)', 'Shop: test alert'],
    'without one' => ['', 'https://shop.example', 'Shieldon: test alert'],
]);

it('words the alerts in the messages it is given, keyed as the Laravel translations are', function () {
    $composer = new AlertComposer('範例網站', 'Asia/Taipei', [
        'subject.ban_escalated' => ':app：:ip 已永久封鎖',
        'intro.ban_escalated' => ':ip 持續快速送出請求。',
        'summary.ban_escalated' => ':app：這段期間另有 :count 次永久封鎖',
        'ip' => 'IP 位址',
        'never' => '永不',
        'site' => '網站',
    ]);

    $alert = $composer->forBan(new BanEscalated(new Visitor('192.0.2.1'), Reason::SecondlyLimit, 10, Timestamp::at(1_700_000_000)));
    $one = $composer->summary(new Suppressed(AlertKind::BanEscalated, 1, Timestamp::at(0), Timestamp::at(600)));
    $many = $composer->summary(new Suppressed(AlertKind::BanEscalated, 3, Timestamp::at(0), Timestamp::at(600)));

    expect($alert->subject)->toBe('範例網站：192.0.2.1 已永久封鎖')
        ->and($alert->intro)->toBe('192.0.2.1 持續快速送出請求。')
        ->and($alert->details)->toBe([
            'IP 位址' => '192.0.2.1',
            'Reason' => 'secondly_limit',
            'Requests in a row' => '10',
            'Expires' => '永不',
            'Time' => '2023-11-15 06:13:20 CST',
            '網站' => '範例網站',
        ])
        ->and($one->subject)->toBe('範例網站：這段期間另有 1 次永久封鎖')
        ->and($many->subject)->toBe('範例網站：這段期間另有 3 次永久封鎖');
});

it('lets the plural rule of the messages\' language pick a summary\'s form', function () {
    $asked = [];
    $composer = new AlertComposer('Shop', 'UTC', [
        'summary.manual_ban' => ':app: ещё :count блокировка|:app: ещё :count блокировки|:app: ещё :count блокировок',
    ], plural: function (string $message, int $count, string $key) use (&$asked): string {
        $asked[] = $key;
        $forms = explode('|', $message);

        return $forms[$count % 10 === 1 && $count % 100 !== 11 ? 0 : ($count % 10 >= 2 && $count % 10 <= 4 && ($count % 100 < 10 || $count % 100 >= 20) ? 1 : 2)];
    });
    $subject = fn (int $count): string => $composer->summary(new Suppressed(AlertKind::ManualBan, $count, Timestamp::at(0), Timestamp::at(600)))->subject;

    expect([$subject(1), $subject(3), $subject(5), $subject(21)])->toBe([
        'Shop: ещё 1 блокировка',
        'Shop: ещё 3 блокировки',
        'Shop: ещё 5 блокировок',
        'Shop: ещё 21 блокировка',
    ])
        ->and($asked)->toBe(array_fill(0, 4, 'summary.manual_ban'));
});

it('tells the kind of alert a ban calls for', function () {
    $now = Timestamp::at(1_700_000_000);

    expect(AlertKind::fromEvent(new BanEscalated(new Visitor('192.0.2.1'), Reason::SecondlyLimit, 10, $now)))->toBe(AlertKind::BanEscalated)
        ->and(AlertKind::fromEvent(new IpBanned(Rule::deny('192.0.2.1', Reason::ManualBan, $now), manual: true)))->toBe(AlertKind::ManualBan)
        ->and(AlertKind::fromEvent(new IpBanned(Rule::temporaryDeny('192.0.2.1', Reason::SecondlyLimit, $now, $now->modify('+1 hour')), manual: false)))->toBe(AlertKind::TemporaryBan)
        // A deny an app's stage asked for, with a reason of its own choosing.
        ->and(AlertKind::fromEvent(new IpBanned(Rule::deny('192.0.2.1', Reason::SecondlyLimit, $now), manual: false)))->toBe(AlertKind::StageBan)
        ->and(AlertKind::fromEvent(new IpBanned(Rule::deny('192.0.2.1', Reason::Honeypot, $now), manual: false)))->toBe(AlertKind::HoneypotBan)
        ->and(AlertKind::fromEvent(new IpBanned(Rule::deny('192.0.2.1', Reason::ScanProbe, $now), manual: false)))->toBe(AlertKind::ProbeBan)
        ->and(AlertKind::fromEvent(new IpBanned(Rule::deny('192.0.2.1', Reason::ScanProbe, $now), manual: true)))->toBe(AlertKind::ManualBan)
        // An administrator's ban stays one, whatever reason it carries.
        ->and(AlertKind::fromEvent(new IpBanned(Rule::deny('192.0.2.1', Reason::Honeypot, $now), manual: true)))->toBe(AlertKind::ManualBan);
});
