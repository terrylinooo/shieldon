<?php

declare(strict_types=1);

use Nyholm\Psr7\Factory\Psr17Factory;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Alerts\AlertChannels;
use Shieldon\Core\Alerts\AlertComposer;
use Shieldon\Core\Alerts\AlertThrottle;
use Shieldon\Core\Alerts\Psr18WebhookPoster;
use Shieldon\Core\Alerts\SendBanAlerts;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Dispatch\EventDispatcher;
use Shieldon\Core\Enums\AlertKind;
use Shieldon\Core\Firewall;
use Shieldon\Core\Http\VisitorFactory;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Core\Storage\Pdo\PdoRuleRepository;
use Shieldon\Core\Storage\Pdo\PdoSchema;
use Shieldon\Tests\Core\Fakes\FakeHttpClient;

/*
 * The alerts of the "Without Laravel" section in README.md, wired the
 * same way: only the HTTP client, the PDO DSN and the clock differ.
 */

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_400);
    $db = new Database(new PDO('sqlite::memory:'));
    (new PdoSchema($db))->create();

    $this->rules = new PdoRuleRepository($db, $this->clock);
    $counters = new PdoCounterStore($db, $this->clock);

    $this->http = new FakeHttpClient;
    $factory = new Psr17Factory;
    $webhooks = new Psr18WebhookPoster($this->http, $factory, $factory);

    $this->alerts = SendBanAlerts::throttled(
        AlertChannels::fromSettings($webhooks, [
            'slack_webhook_url' => null,
            'discord_webhook_url' => '',
            'telegram_bot_token' => '123456:ABC-DEF',
            'telegram_chat_id' => '-1001234567890',
        ]),
        new AlertThrottle($counters, $this->clock, window: 600),
        new AlertComposer('example.com', 'UTC'),
        kinds: [AlertKind::BanEscalated, AlertKind::TemporaryBan, AlertKind::ManualBan],
    );

    $this->events = new EventDispatcher($this->alerts->listeners());

    $this->firewall = new Firewall(
        new InspectionPipeline([
            new RuleListRule($this->rules, $this->clock),
            new FrequencyFilter($counters, $this->clock, perSecond: 2),
        ]),
        $this->events,
        new TemporaryBans($this->rules, $this->clock, seconds: 3600),
        $this->clock,
    );
});

function bannedTexts(FakeHttpClient $http): array
{
    return array_map(fn ($request) => strtok((string) json_decode((string) $request->getBody(), true)['text'], "\n"), $http->requests);
}

it('alerts once per window about the bans the firewall stores, then sums up the rest', function () {
    $factory = new VisitorFactory;

    foreach (['192.0.2.1', '192.0.2.2', '192.0.2.3'] as $ip) {
        $visitor = $factory->fromServerParams(['REMOTE_ADDR' => $ip]);

        for ($i = 0; $i < 3; $i++) {
            $this->firewall->inspect($visitor);
        }
    }

    (new BanIp($this->rules, $this->clock, $this->events))('198.51.100.7');

    $this->clock->advance(600);
    $this->alerts->flush();

    expect(bannedTexts($this->http))->toBe([
        'example.com: 192.0.2.1 is banned for a while',
        'example.com: 198.51.100.7 was banned by an administrator',
        'example.com: 2 more temporary bans during this period',
    ]);
});
