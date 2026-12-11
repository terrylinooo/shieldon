<?php

declare(strict_types=1);

use Shieldon\Core\Alerts\AlertChannels;
use Shieldon\Core\Alerts\DeferredAlerts;
use Shieldon\Core\Alerts\SendBanAlerts;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Dispatch\EventDispatcher;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Events\BanEscalated;
use Shieldon\Core\Events\IpBanned;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Rules\Rule;
use Shieldon\Tests\Core\Fakes\RecordingSender;

it('sends nothing until send(), then each held ban once, in order', function () {
    $sender = new RecordingSender;
    $deferred = new DeferredAlerts(SendBanAlerts::unthrottled(new AlertChannels(['test' => $sender]), kinds: [AlertKind::BanEscalated, AlertKind::ManualBan]));
    $events = new EventDispatcher($deferred->listeners());

    $events->dispatch(new BanEscalated(new Visitor('192.0.2.1'), Reason::SecondlyLimit, 10, Timestamp::at(1_700_000_000)));
    $events->dispatch(new IpBanned(Rule::deny('192.0.2.9', Reason::ManualBan, Timestamp::at(1_700_000_000)), manual: true));

    expect($sender->alerts)->toBe([]);

    $deferred->send();
    $deferred->send();

    expect($sender->subjects())->toBe([
        'Shieldon: 192.0.2.1 is now banned for good',
        'Shieldon: 192.0.2.9 was banned by an administrator',
    ]);
});

it('lists itself for the events SendBanAlerts handles', function () {
    $deferred = new DeferredAlerts(SendBanAlerts::unthrottled(new AlertChannels([])));

    expect($deferred->listeners())->toBe([IpBanned::class => [$deferred], BanEscalated::class => [$deferred]]);
});
