<?php

declare(strict_types=1);

use Shieldon\Core\Actions\ResolveChallenge;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Firewall;
use Shieldon\Core\Http\VisitorFactory;
use Shieldon\Core\Inspection\Filters\FrequencyFilter;
use Shieldon\Core\Inspection\InspectionPipeline;
use Shieldon\Core\Inspection\Rules\IpRule;
use Shieldon\Core\Inspection\Rules\RuleListRule;
use Shieldon\Core\Inspection\Rules\UserAgentRule;
use Shieldon\Core\Rules\TemporaryBans;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Core\Storage\Pdo\PdoRuleRepository;
use Shieldon\Core\Storage\Pdo\PdoSchema;
use Shieldon\Tests\Core\Fakes\FakeCaptcha;

/*
 * The front controller in docs/3.x/without-laravel.md, wired the same way,
 * so the example there keeps working: only the PDO DSN and the clock differ.
 */

beforeEach(function () {
    $this->clock = new FrozenClock(1_700_000_000);
    $db = new Database(new PDO('sqlite::memory:'));
    (new PdoSchema($db))->create();

    $this->rules = new PdoRuleRepository($db, $this->clock);
    $counters = new PdoCounterStore($db, $this->clock);

    $this->pipeline = new InspectionPipeline([
        new IpRule(allow: ['127.0.0.1']),
        new RuleListRule($this->rules, $this->clock),
        new UserAgentRule(deny: ['Ahrefs', 'MJ12bot']),
        new FrequencyFilter($counters, $this->clock, perSecond: 5, perMinute: 60),
    ]);

    $this->firewall = new Firewall(
        $this->pipeline,
        temporaryBans: new TemporaryBans($this->rules, $this->clock, seconds: 3600),
        clock: $this->clock,
    );

    $this->visitor = (new VisitorFactory)->fromServerParams([
        'REMOTE_ADDR' => '192.0.2.10',
        'HTTP_USER_AGENT' => 'Mozilla/5.0',
        'REQUEST_METHOD' => 'GET',
        'REQUEST_URI' => '/',
    ]);
});

it('lets a visitor through until a limit trips, then keeps them challenged', function () {
    for ($i = 0; $i < 5; $i++) {
        expect($this->firewall->inspect($this->visitor)->isAllowed())->toBeTrue();
    }

    $verdict = $this->firewall->inspect($this->visitor);

    expect($verdict->action)->toBe(Action::Challenge)
        ->and($verdict->visibleContext())->toBe(['retry_after' => 3600])
        ->and($this->rules->find('192.0.2.10')?->type)->toBe(RuleType::TemporaryDeny);

    // A minute later the filter window is over, but the ban is not.
    $this->clock->advance(60);

    expect($this->firewall->inspect($this->visitor)->action)->toBe(Action::Challenge);
});

it('lets the visitor back in once they solve the challenge', function () {
    for ($i = 0; $i < 6; $i++) {
        $this->firewall->inspect($this->visitor);
    }

    (new ResolveChallenge($this->rules, $this->pipeline))($this->visitor, new FakeCaptcha, ['answer' => 'human']);

    expect($this->firewall->inspect($this->visitor)->isAllowed())->toBeTrue();
});

it('denies a listed crawler and never challenges the allowed address', function () {
    $factory = new VisitorFactory;

    $crawler = $factory->fromServerParams(['REMOTE_ADDR' => '192.0.2.11', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (compatible; AhrefsBot/7.0)']);
    $local = $factory->fromServerParams(['REMOTE_ADDR' => '127.0.0.1']);

    expect($this->firewall->inspect($crawler)->action)->toBe(Action::Deny);

    for ($i = 0; $i < 10; $i++) {
        expect($this->firewall->inspect($local)->isAllowed())->toBeTrue();
    }
});
