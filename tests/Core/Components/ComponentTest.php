<?php

declare(strict_types=1);

use Shieldon\Core\Components\Component;
use Shieldon\Core\Components\ComponentStage;
use Shieldon\Core\Components\Condition;
use Shieldon\Core\Components\Glob;
use Shieldon\Core\Components\InvalidComponent;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\ComponentAction;
use Shieldon\Core\Enums\ComponentMatch;
use Shieldon\Core\Enums\ConditionField;
use Shieldon\Core\Enums\ConditionOperator;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\Visitor;

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function definition(array $overrides = []): array
{
    return [
        'name' => 'Block the admin area',
        'description' => 'Nobody outside the office opens /admin.',
        'match' => 'all',
        'action' => 'deny',
        'conditions' => [
            ['field' => 'path', 'operator' => 'prefix', 'value' => '/admin'],
            ['field' => 'ip', 'operator' => 'in_range', 'value' => '192.0.2.0/24', 'negate' => true],
        ],
        ...$overrides,
    ];
}

function condition(ConditionField $field, ConditionOperator $operator, string $value = '', ?string $header = null, bool $negate = false): Condition
{
    return new Condition($field, $operator, $value, $header, $negate);
}

it('reads a definition and writes it back as stored', function () {
    $component = Component::fromArray(definition(['name' => '  Block the admin area ']), 4);

    expect($component->id)->toBe(4)
        ->and($component->stageId())->toBe('component:4')
        ->and($component->toArray())->toBe([
            'name' => 'Block the admin area',
            'description' => 'Nobody outside the office opens /admin.',
            'match' => 'all',
            'action' => 'deny',
            'conditions' => [
                ['field' => 'path', 'operator' => 'prefix', 'value' => '/admin', 'header' => null, 'negate' => false],
                ['field' => 'ip', 'operator' => 'in_range', 'value' => '192.0.2.0/24', 'header' => null, 'negate' => true],
            ],
        ])
        ->and(Component::fromArray($component->toArray(), 4))->toEqual($component);
});

it('describes itself as a custom stage checked in memory', function () {
    $stage = Component::fromArray(definition(['action' => 'challenge']), 2)->describe();

    expect($stage->id)->toBe('component:2')
        ->and($stage->name)->toBe('Block the admin area')
        ->and($stage->kind)->toBe(StageKind::Custom)
        ->and($stage->verdicts)->toBe([Action::Challenge])
        ->and($stage->cost)->toBe(StageCost::Memory);
});

it('has no stage id before it is stored', function () {
    Component::fromArray(definition())->stageId();
})->throws(LogicException::class);

it('reads the component id from a stage id', function () {
    expect(Component::idOf('component:12'))->toBe(12)
        ->and(Component::idOf('component:0'))->toBeNull()
        ->and(Component::idOf('component:x'))->toBeNull()
        ->and(Component::idOf('ip'))->toBeNull();
});

it('refuses a definition that does not fit, naming the field', function (array $overrides, string $field) {
    try {
        Component::fromArray(definition($overrides));
        $this->fail('The definition was accepted.');
    } catch (InvalidComponent $e) {
        expect($e->field)->toBe($field);
    }
})->with([
    'no name' => [['name' => ' '], 'name'],
    'a name that is not text' => [['name' => 5], 'name'],
    'a name too long' => [['name' => str_repeat('a', 101)], 'name'],
    'a name on two lines' => [['name' => "a\nb"], 'name'],
    'a description that is not text' => [['description' => []], 'description'],
    'a description too long' => [['description' => str_repeat('a', 501)], 'description'],
    'a description with a control character' => [['description' => "a\x07"], 'description'],
    'no match' => [['match' => 'some'], 'match'],
    'no action' => [['action' => 'queue'], 'action'],
    'no conditions' => [['conditions' => []], 'conditions'],
    'conditions not a list' => [['conditions' => ['a' => []]], 'conditions'],
    'too many conditions' => [['conditions' => array_fill(0, 21, ['field' => 'method', 'operator' => 'equals', 'value' => 'GET'])], 'conditions'],
    'a condition that is not an array' => [['conditions' => ['x']], 'conditions.0.field'],
    'an unknown field' => [['conditions' => [['field' => 'cookie', 'operator' => 'equals', 'value' => 'a']]], 'conditions.0.field'],
    'an unknown operator' => [['conditions' => [['field' => 'path', 'operator' => 'regex', 'value' => '/a']]], 'conditions.0.operator'],
    'an operator the field does not take' => [['conditions' => [['field' => 'ip', 'operator' => 'equals', 'value' => '192.0.2.1']]], 'conditions.0.operator'],
    'a value that is not text' => [['conditions' => [['field' => 'path', 'operator' => 'equals', 'value' => 1]]], 'conditions.0.value'],
    'a blank value' => [['conditions' => [['field' => 'path', 'operator' => 'equals', 'value' => ' ']]], 'conditions.0.value'],
    'a value too long' => [['conditions' => [['field' => 'path', 'operator' => 'equals', 'value' => '/'.str_repeat('a', 512)]]], 'conditions.0.value'],
    'a value with a control character' => [['conditions' => [['field' => 'user_agent', 'operator' => 'contains', 'value' => "bot\x00"]]], 'conditions.0.value'],
    'a path without a slash' => [['conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => 'admin']]], 'conditions.0.value'],
    'a path with a trailing slash' => [['conditions' => [['field' => 'path', 'operator' => 'equals', 'value' => '/admin/']]], 'conditions.0.value'],
    'a path with a doubled slash' => [['conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => '//admin']]], 'conditions.0.value'],
    'a path with a dot segment' => [['conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => '/x/../admin']]], 'conditions.0.value'],
    'a path percent-encoded' => [['conditions' => [['field' => 'path', 'operator' => 'glob', 'value' => '/%61dmin/*']]], 'conditions.0.value'],
    'a pattern with too many stars' => [['conditions' => [['field' => 'path', 'operator' => 'glob', 'value' => '/'.str_repeat('*a', 9)]]], 'conditions.0.value'],
    'a method not known' => [['conditions' => [['field' => 'method', 'operator' => 'equals', 'value' => 'get']]], 'conditions.0.value'],
    'an address that is not one' => [['conditions' => [['field' => 'ip', 'operator' => 'in_range', 'value' => '192.0.2.300']]], 'conditions.0.value'],
    'a header without a name' => [['conditions' => [['field' => 'header', 'operator' => 'present']]], 'conditions.0.header'],
    'a header name that is not text' => [['conditions' => [['field' => 'header', 'operator' => 'present', 'header' => 5]]], 'conditions.0.header'],
    'a header name with a space' => [['conditions' => [['field' => 'header', 'operator' => 'present', 'header' => 'X Key']]], 'conditions.0.header'],
    'a header name on another field' => [['conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => '/', 'header' => 'X-Key']]], 'conditions.0.header'],
    'a value for "present"' => [['conditions' => [['field' => 'header', 'operator' => 'present', 'header' => 'X-Key', 'value' => 'a']]], 'conditions.0.value'],
    'negate that is not a boolean' => [['conditions' => [['field' => 'method', 'operator' => 'equals', 'value' => 'GET', 'negate' => 'yes']]], 'conditions.0.negate'],
]);

it('says how to write a path the application sees', function () {
    Component::fromArray(definition(['conditions' => [['field' => 'path', 'operator' => 'prefix', 'value' => '/%61dmin//users/']]]));
})->throws(InvalidComponent::class, 'trailing "/": /admin/users');

it('refuses an id that is not positive', function () {
    Component::fromArray(definition(), 0);
})->throws(InvalidComponent::class, 'positive');

it('matches each field by its operator', function (Condition $condition, Visitor $visitor, bool $matches) {
    expect($condition->matches($visitor))->toBe($matches)
        ->and((new Condition($condition->field, $condition->operator, $condition->value, $condition->header, true))->matches($visitor))->toBe(! $matches);
})->with([
    'path equals' => [condition(ConditionField::Path, ConditionOperator::Equals, '/login'), new Visitor('192.0.2.1', path: '/login'), true],
    'path equals is case-sensitive' => [condition(ConditionField::Path, ConditionOperator::Equals, '/login'), new Visitor('192.0.2.1', path: '/Login'), false],
    'path equals ignores a trailing slash' => [condition(ConditionField::Path, ConditionOperator::Equals, '/login'), new Visitor('192.0.2.1', path: '/login/'), true],
    'path prefix' => [condition(ConditionField::Path, ConditionOperator::Prefix, '/api'), new Visitor('192.0.2.1', path: '/api/v1/users'), true],
    'path prefix, the path itself' => [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks'), new Visitor('192.0.2.1', path: '/webhooks'), true],
    'path prefix stops at a segment' => [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks'), new Visitor('192.0.2.1', path: '/webhooksevil'), false],
    'path prefix, the root' => [condition(ConditionField::Path, ConditionOperator::Prefix, '/'), new Visitor('192.0.2.1', path: '/anything'), true],
    'path prefix, another path' => [condition(ConditionField::Path, ConditionOperator::Prefix, '/api'), new Visitor('192.0.2.1', path: '/apix'), false],
    'path prefix, percent-encoded' => [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin'), new Visitor('192.0.2.1', path: '/%61dmin/users'), true],
    'path prefix, doubled slashes' => [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin'), new Visitor('192.0.2.1', path: '//admin'), true],
    'path prefix, dot segments' => [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin'), new Visitor('192.0.2.1', path: '/x/../admin'), true],
    'path prefix, trailing slash' => [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin'), new Visitor('192.0.2.1', path: '/admin/'), true],
    'path glob, percent-encoded' => [condition(ConditionField::Path, ConditionOperator::Glob, '/wp-*.php'), new Visitor('192.0.2.1', path: '/wp-login%2Ephp'), true],
    'path glob' => [condition(ConditionField::Path, ConditionOperator::Glob, '/wp-*.php'), new Visitor('192.0.2.1', path: '/wp-login.php'), true],
    'path glob, no match' => [condition(ConditionField::Path, ConditionOperator::Glob, '/wp-*.php'), new Visitor('192.0.2.1', path: '/wp-login.php5'), false],
    'method' => [condition(ConditionField::Method, ConditionOperator::Equals, 'POST'), new Visitor('192.0.2.1', method: 'post'), true],
    'method, another' => [condition(ConditionField::Method, ConditionOperator::Equals, 'POST'), new Visitor('192.0.2.1', method: 'GET'), false],
    'GET also matches HEAD' => [condition(ConditionField::Method, ConditionOperator::Equals, 'GET'), new Visitor('192.0.2.1', method: 'HEAD'), true],
    'HEAD does not match GET' => [condition(ConditionField::Method, ConditionOperator::Equals, 'HEAD'), new Visitor('192.0.2.1', method: 'GET'), false],
    'header present' => [condition(ConditionField::Header, ConditionOperator::Present, header: 'X-Api-Key'), new Visitor('192.0.2.1', headers: ['x-api-key' => 'k']), true],
    'header blank is not present' => [condition(ConditionField::Header, ConditionOperator::Present, header: 'X-Api-Key'), new Visitor('192.0.2.1', headers: ['X-Api-Key' => ' ']), false],
    'header missing is not present' => [condition(ConditionField::Header, ConditionOperator::Present, header: 'X-Api-Key'), new Visitor('192.0.2.1'), false],
    'header equals' => [condition(ConditionField::Header, ConditionOperator::Equals, 'yes', 'X-Test'), new Visitor('192.0.2.1', headers: ['X-Test' => 'yes']), true],
    'header equals is exact' => [condition(ConditionField::Header, ConditionOperator::Equals, 'yes', 'X-Test'), new Visitor('192.0.2.1', headers: ['X-Test' => 'Yes']), false],
    'header equals, missing' => [condition(ConditionField::Header, ConditionOperator::Equals, 'yes', 'X-Test'), new Visitor('192.0.2.1'), false],
    'header contains' => [condition(ConditionField::Header, ConditionOperator::Contains, 'sqlmap', 'X-Scanner'), new Visitor('192.0.2.1', headers: ['X-Scanner' => 'SQLMap/1.8']), true],
    'header contains, missing' => [condition(ConditionField::Header, ConditionOperator::Contains, 'sqlmap', 'X-Scanner'), new Visitor('192.0.2.1'), false],
    'user agent contains' => [condition(ConditionField::UserAgent, ConditionOperator::Contains, 'python-requests'), new Visitor('192.0.2.1', 'Python-Requests/2.31'), true],
    'user agent equals' => [condition(ConditionField::UserAgent, ConditionOperator::Equals, 'curl/8.0'), new Visitor('192.0.2.1', 'CURL/8.0'), true],
    'user agent equals, another' => [condition(ConditionField::UserAgent, ConditionOperator::Equals, 'curl/8.0'), new Visitor('192.0.2.1', 'curl/8.0.1'), false],
    'ip in a range' => [condition(ConditionField::Ip, ConditionOperator::InRange, '2001:db8::/32'), new Visitor('2001:db8::1'), true],
    'ip outside a range' => [condition(ConditionField::Ip, ConditionOperator::InRange, '2001:db8::/32'), new Visitor('192.0.2.1'), false],
    'ip one address' => [condition(ConditionField::Ip, ConditionOperator::InRange, '192.0.2.1'), new Visitor('192.0.2.1'), true],
]);

it('needs every condition, or any', function (ComponentMatch $match, string $path, string $method, bool $matches) {
    $component = new Component(1, 'API writes', '', $match, ComponentAction::Deny, [
        condition(ConditionField::Path, ConditionOperator::Prefix, '/api'),
        condition(ConditionField::Method, ConditionOperator::Equals, 'POST'),
    ]);

    expect($component->matches(new Visitor('192.0.2.1', method: $method, path: $path)))->toBe($matches);
})->with([
    'all, both hold' => [ComponentMatch::All, '/api/x', 'POST', true],
    'all, one holds' => [ComponentMatch::All, '/api/x', 'GET', false],
    'any, one holds' => [ComponentMatch::Any, '/home', 'POST', true],
    'any, none holds' => [ComponentMatch::Any, '/home', 'GET', false],
]);

it('reads a path with "//", "." or ".." the safe way for what it does', function (ComponentAction $action, array $conditions, string $method, string $path, bool $matches) {
    $component = new Component(1, 'Paths', '', ComponentMatch::All, $action, $conditions);

    expect($component->matches(new Visitor('192.0.2.1', method: $method, path: $path)))->toBe($matches);
})->with([
    'an allow, its own path' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '/webhooks/github', true],
    'an allow, borrowed through ..' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '/x/../webhooks', false],
    'an allow, left through ..' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '/webhooks/../admin', false],
    'an allow, borrowed through //' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Equals, '/webhooks/github')], 'POST', '/webhooks//github', false],
    'an allow, a dot segment inside its own path' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '/webhooks/./github', true],
    'an allow, encoded only' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '/%77ebhooks/github', true],
    'an allow, a trailing slash' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '/webhooks//', true],
    'an allow, a leading //' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '//webhooks', false],
    'an allow, an encoded trailing /' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '/webhooks%2F', false],
    'an allow, an encoded leading /' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '/%2Fwebhooks', false],
    'an allow, an empty segment below it' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/webhooks')], 'POST', '/webhooks//github', false],
    'a deny, an encoded trailing /' => [ComponentAction::Deny, [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin')], 'GET', '/admin%2F', true],
    'a deny, a leading //' => [ComponentAction::Deny, [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin')], 'GET', '//admin', true],
    'an allow, a negated path dodged through ..' => [ComponentAction::Allow, [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin', negate: true)], 'GET', '/admin/../home', false],
    'a deny, its own path' => [ComponentAction::Deny, [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin')], 'GET', '/admin', true],
    'a deny, reached through ..' => [ComponentAction::Deny, [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin')], 'GET', '/x/../admin', true],
    'a deny, routed past ..' => [ComponentAction::Deny, [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin')], 'GET', '/admin/../home', true],
    'a deny, another path' => [ComponentAction::Deny, [condition(ConditionField::Path, ConditionOperator::Prefix, '/admin')], 'GET', '/x/../home', false],
    'a challenge, reached through //' => [ComponentAction::Challenge, [condition(ConditionField::Path, ConditionOperator::Equals, '/login')], 'GET', '/x//../login', true],
    'a deny on POST and not /api, dodged through ..' => [ComponentAction::Deny, [
        condition(ConditionField::Method, ConditionOperator::Equals, 'POST'),
        condition(ConditionField::Path, ConditionOperator::Prefix, '/api', negate: true),
    ], 'POST', '/login/../api', true],
    'a deny on POST and not /api, the API itself' => [ComponentAction::Deny, [
        condition(ConditionField::Method, ConditionOperator::Equals, 'POST'),
        condition(ConditionField::Path, ConditionOperator::Prefix, '/api', negate: true),
    ], 'POST', '/api/orders', false],
]);

it('gives the component action as a verdict with its name, or passes', function (ComponentAction $action, Action $verdict) {
    $stage = new ComponentStage(new Component(1, 'Probe paths', '', ComponentMatch::Any, $action, [
        condition(ConditionField::Path, ConditionOperator::Glob, '/.env*'),
    ]));

    $given = $stage->inspect(new Visitor('192.0.2.1', path: '/.env.backup'));

    expect($given?->action)->toBe($verdict)
        ->and($given?->reason)->toBe(Reason::CustomRule)
        ->and($given?->detail)->toBe('Probe paths')
        ->and($stage->inspect(new Visitor('192.0.2.1', path: '/home')))->toBeNull();
})->with([
    [ComponentAction::Allow, Action::Allow],
    [ComponentAction::Deny, Action::Deny],
    [ComponentAction::Challenge, Action::Challenge],
]);

it('matches a glob with stars for any run of characters', function (string $pattern, string $subject, bool $matches) {
    expect(Glob::matches($pattern, $subject))->toBe($matches);
})->with([
    ['/a', '/a', true],
    ['/a', '/b', false],
    ['*', '', true],
    ['/*', '/x/y/z', true],
    ['/api/*/users', '/api/v1/users', true],
    ['/api/*/users', '/api/v1/users/2', false],
    ['/a*b*c', '/abc', true],
    ['/a*b*c', '/aXbYc', true],
    ['/a*b*c', '/acb', false],
    ['/a**b', '/ab', true],
    ['/ab*ba', '/aba', false],
    ['/x*', '/', false],
    ['*.php', '/index.php', true],
    ['/a*a*a*a*a*a*a*b', '/'.str_repeat('a', 5000), false],
]);

it('stays fast on a long path whatever the pattern', function () {
    $start = hrtime(true);

    for ($i = 0; $i < 100; $i++) {
        Glob::matches('/*a*a*a*a*a*a*a*b', '/'.str_repeat('a', 8000));
    }

    expect((hrtime(true) - $start) / 1e9)->toBeLessThan(1.0);
});
