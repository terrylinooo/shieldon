<?php

declare(strict_types=1);

use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Tests\Laravel\Fixtures\JsonSchemaSubset;
use Shieldon\Tests\Laravel\Fixtures\PanelCaseRunner;
use Shieldon\Tests\Laravel\Fixtures\PanelCases;
use Shieldon\Tests\Laravel\Fixtures\PanelSeed;

/*
 * contracts/panel/seed.json and contracts/panel/cases: the sample data and
 * the golden requests every port of the panel replays. Each case runs here
 * against the PHP panel, on a freshly loaded seed, and must answer what
 * its file records, in a shape the document allows for that status.
 *
 * The cases are written from the PHP panel (PanelCases holds who acts and
 * what is sent):
 *
 *   docker compose run --rm -T \
 *     -v "$PWD/contracts/panel/cases:/out" -e SHIELDON_PANEL_CASES_OUT=/out \
 *     php84-l13 vendor/bin/pest tests/Laravel/PanelCasesTest.php
 */

const PANEL_CASES = __DIR__.'/../../contracts/panel/cases';

const PANEL_CASE_EXCEPTIONS = __DIR__.'/../../contracts/panel/case-exceptions.json';

const PANEL_CASES_DOCUMENT = __DIR__.'/../../contracts/panel/openapi.json';

const PANEL_CASE_SCHEMA = __DIR__.'/../../contracts/panel/case.schema.json';

const PANEL_SEED_SCHEMA = __DIR__.'/../../contracts/panel/seed.schema.json';

/**
 * @return array<string, mixed>
 */
function casesDocument(): array
{
    /** @var array<string, mixed> $document */
    $document = json_decode((string) file_get_contents(PANEL_CASES_DOCUMENT), true, flags: JSON_THROW_ON_ERROR);

    return $document;
}

/**
 * The document's operations, by operationId.
 *
 * @return array<string, array<string, mixed>>
 */
function casesOperations(): array
{
    $operations = [];

    foreach (casesDocument()['paths'] as $item) {
        foreach ($item as $operation) {
            $operations[$operation['operationId']] = $operation;
        }
    }

    return $operations;
}

/**
 * Where the cases are written to, when they are: SHIELDON_PANEL_CASES_OUT.
 */
function casesOut(): ?string
{
    $out = getenv('SHIELDON_PANEL_CASES_OUT');

    return is_string($out) && $out !== '' ? rtrim($out, '/') : null;
}

/**
 * The case files, by name: those just written when they are written,
 * otherwise the contract's.
 *
 * @return array<string, string>
 */
function caseFiles(): array
{
    $files = [];

    foreach (glob((casesOut() ?? PANEL_CASES).'/*.json') ?: [] as $file) {
        $files[basename($file, '.json')] = $file;
    }

    ksort($files);

    return $files;
}

function caseJson(mixed $value): string
{
    return json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)."\n";
}

/**
 * What a step of a case expects, from what the PHP panel answered: the
 * fields of the runtime, the CSRF token and the step's "normalize" paths
 * as placeholders.
 *
 * @param  array<string, mixed>  $observed
 * @param  array<string, string>  $normalize
 * @param  array<string, mixed>  $operation
 */
function caseExpectation(array $observed, array $normalize, array $operation, array $document, JsonSchemaSubset $check): stdClass
{
    $expected = ['status' => $observed['status'], 'headers' => (object) $observed['headers']];
    $response = $operation['responses'][(string) $observed['status']] ?? [];

    if (isset($response['$ref'])) {
        $response = PanelCaseRunner::pointer($document, $response['$ref']);
    }

    if (array_key_exists('body', $observed)) {
        $body = $observed['body'];
        $schema = $response['content']['application/json']['schema'] ?? null;

        if (is_array($schema)) {
            $body = PanelCaseRunner::ecosystem($body, $schema, $document, $check);
        }

        if ($body instanceof stdClass && is_string($body->csrf_token ?? null)) {
            $body->csrf_token = '<any:string>';
        }

        if ($body instanceof stdClass && ($body->errors ?? null) instanceof stdClass) {
            foreach (get_object_vars($body->errors) as $field => $messages) {
                $body->errors->{$field} = '<any:array>';
            }
        }

        $body = caseTexts($body);

        foreach ($normalize as $path => $placeholder) {
            $body = PanelCaseRunner::replace($body, $path, $placeholder);
        }

        $expected['body'] = caseStageIds($body, $observed['body']);
    }

    if (isset($observed['html'])) {
        $bootstrap = PanelCaseRunner::ecosystem($observed['html']->bootstrap, ['$ref' => '#/components/schemas/ShellBootstrap'], $document, $check);

        if (is_string($bootstrap->csrfToken ?? null)) {
            $bootstrap->csrfToken = '<any:string>';
        }

        foreach ($normalize as $path => $placeholder) {
            $bootstrap = PanelCaseRunner::replace($bootstrap, $path, $placeholder);
        }

        $expected['html'] = (object) ['bootstrap' => $bootstrap];
    }

    foreach (['bytes', 'empty'] as $key) {
        if (isset($observed[$key])) {
            $expected[$key] = $observed[$key];
        }
    }

    return (object) $expected;
}

/**
 * $value with every text meant for a person ("message", "error") as a
 * placeholder: the server's words are informative, a port words them its
 * own way (README, "What depends on the runtime").
 */
function caseTexts(mixed $value): mixed
{
    if ($value instanceof stdClass) {
        $copy = clone $value;

        foreach (get_object_vars($copy) as $key => $item) {
            $copy->{$key} = in_array($key, ['message', 'error'], true) && is_string($item) ? '<any:string>' : caseTexts($item);
        }

        return $copy;
    }

    return is_array($value) ? array_map(caseTexts(...), $value) : $value;
}

/**
 * $expected with the ids and descriptions of the pipeline's stages put
 * back where the ecosystem placeholder took them: only an app stage's id
 * and description (and every stage's class) are left to the runtime.
 * The built-in stages' and the components' ids are the contract's, and
 * so is a component's description; a built-in stage's description is
 * recorded as the reference wording, which a port compares as any string
 * (README, "What is compared").
 */
function caseStageIds(mixed $expected, mixed $observed): mixed
{
    if ($expected instanceof stdClass && $observed instanceof stdClass) {
        foreach (get_object_vars($expected) as $key => $value) {
            $expected->{$key} = caseStageIds($value, $observed->{$key} ?? null);
        }

        // A component's class is null: property_exists, not isset.
        if (property_exists($observed, 'source') && property_exists($observed, 'class') && property_exists($observed, 'id') && $observed->source !== 'app') {
            $expected->id = $observed->id;

            if (property_exists($observed, 'description')) {
                $expected->description = $observed->description;
            }
        }

        return $expected;
    }

    if (is_array($expected) && is_array($observed)) {
        foreach ($expected as $index => $value) {
            $expected[$index] = caseStageIds($value, $observed[$index] ?? null);
        }
    }

    return $expected;
}

/**
 * The observation as a case file holds it.
 *
 * @param  array<string, mixed>  $observed
 */
function caseObserved(array $observed): stdClass
{
    $object = json_decode(caseJson($observed), false, 512, JSON_THROW_ON_ERROR);

    return $object instanceof stdClass ? $object : throw new RuntimeException('An observation is an object.');
}

describe('the seed', function () {
    it('loads into the stores, ids in order, the clock at its "now"', function () {
        PanelSeed::load();
        $seed = PanelSeed::data();

        expect(now()->toIso8601String())->toBe($seed['now'])
            ->and($seed['now'])->toBe('2026-12-01T12:00:00+00:00')
            ->and(app(Accounts::class)->all())->toHaveCount(count($seed['users']))
            ->and(app(Accounts::class)->findByUsername('ada')?->twoFactor)->toBeTrue()
            ->and(app(Accounts::class)->findByUsername('otto')?->twoFactor)->toBeFalse();
    });

    it('has something for every page of the panel', function () {
        $seed = PanelSeed::data();
        $roles = array_column($seed['users'], 'role');

        expect($roles)->toContain(...array_map(static fn (Role $role): string => $role->value, Role::cases()))
            ->and(array_filter($seed['users'], static fn (array $user): bool => ($user['two_factor']['confirmed_at'] ?? null) !== null))->not->toBe([])
            ->and(array_values(array_unique(array_column($seed['rules'], 'type'))))->toEqualCanonicalizing(['allow', 'deny', 'temporary_deny'])
            ->and(array_filter($seed['rules'], static fn (array $rule): bool => str_contains($rule['ip'], ':')))->not->toBe([])
            ->and(array_filter($seed['rules'], static fn (array $rule): bool => $rule['expires_at'] !== null))->not->toBe([])
            ->and($seed['settings']['rules.ip.deny'])->toContain('192.0.2.128/25')
            ->and(count($seed['logs']))->toBeGreaterThan(200)
            ->and(count(array_unique(array_column($seed['logs'], 'reason'))))->toBeGreaterThan(8)
            ->and(count($seed['audit']))->toBeGreaterThan(20)
            ->and(array_values(array_unique(array_column($seed['approvals'], 'status'))))->toEqualCanonicalizing(['approved', 'rejected', 'pending'])
            ->and($seed['components'])->toHaveCount(2)
            ->and($seed['pipeline']['order'])->not->toBe([])
            ->and($seed['api_keys'])->toHaveCount(3)
            ->and($seed['logo'])->toBeNull();
    });

    it('keeps its sample secrets obviously fake, and its times in the contract\'s form', function () {
        $seed = PanelSeed::data();

        foreach ($seed['users'] as $user) {
            expect($user['password'])->toContain('sample passphrase')
                ->and(mb_strlen($user['password']))->toBeGreaterThanOrEqual(Accounts::MIN_PASSWORD);
        }

        foreach ($seed['api_keys'] as $key) {
            expect($key['secret'])->toStartWith('FakeSeedSecretOnlyForTests')->toHaveLength(40);
        }

        preg_match_all('/"(\d{4}-\d\d-\d\dT[^"]*)"/', (string) file_get_contents(PanelSeed::FILE), $times);

        foreach ($times[1] as $time) {
            expect($time)->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d\+00:00$/');
        }

        expect(file_get_contents(PanelSeed::FILE))->toBe(caseJson($seed))->not->toContain("\r");
    });
});

describe('the cases', function () {
    it('answer as their file records, as the document allows', function (string $name) {
        $document = casesDocument();
        $operations = casesOperations();
        $check = new JsonSchemaSubset($document);
        $catalog = PanelCases::all($document)[$name];
        $runner = new PanelCaseRunner($this, PanelSeed::data());
        $runner->prepare();
        $out = casesOut();

        $case = $out === null
            ? json_decode((string) file_get_contents(PANEL_CASES.'/'.$name.'.json'), false, 512, JSON_THROW_ON_ERROR)
            : PanelCases::decoded($catalog);
        $recorded = [];

        $runner->run(PanelCaseRunner::frame($case), function (int $index, array $step, array $observed, int $repetition) use ($case, $catalog, $operations, $document, $check, $out, $name, &$recorded): void {
            $operation = $operations[$step['operationId']] ?? throw new RuntimeException($name.': no operation '.$step['operationId']);
            $at = sprintf('%s, step %d (%s), repetition %d', $name, $index, $step['operationId'], $repetition);
            $documented = $operation['responses'][(string) $observed['status']] ?? null;

            expect($documented)->not->toBeNull($at.' answered '.$observed['status'].', which the document does not list: '.json_encode($observed['body'] ?? null));

            if (isset($documented['$ref'])) {
                $documented = PanelCaseRunner::pointer($document, $documented['$ref']);
            }

            $schema = $documented['content']['application/json']['schema'] ?? null;

            if (isset($observed['body']) && is_array($schema)) {
                expect($check->errors(json_decode((string) json_encode($observed['body']), true), $schema))->toBe([], $at);
            }

            if (isset($observed['html'])) {
                expect($check->errors(json_decode((string) json_encode($observed['html']->bootstrap), true), ['$ref' => '#/components/schemas/ShellBootstrap']))->toBe([], $at);
            }

            // A step repeated answers the same each time.
            $expected = match (true) {
                $out === null => $case->steps[$index]->expected,
                $repetition > 0 => $recorded[$index],
                default => caseExpectation($observed, $catalog['steps'][$index]['normalize'] ?? [], $operation, $document, $check),
            };

            expect(PanelCaseRunner::differences($expected, caseObserved($observed)))->toBe([], $at);

            if ($out !== null && $repetition === 0) {
                $recorded[$index] = $expected;
            }
        });

        if ($out !== null) {
            foreach ($case->steps as $index => $step) {
                $step->expected = $recorded[$index];
            }

            // Written as the folder's owner, not the container's root.
            file_put_contents($file = $out.'/'.$name.'.json', caseJson($case));
            chown($file, (int) fileowner($out));
            chgrp($file, (int) filegroup($out));
        }
    })->with(fn (): array => array_keys(PanelCases::all(casesDocument())));

    it('are the catalog\'s, each file as it would be written', function () {
        $catalog = PanelCases::all(casesDocument());
        $files = caseFiles();

        // Written: a case the catalog no longer has is pruned from the
        // folder written to.
        if (casesOut() !== null) {
            foreach (array_diff_key($files, $catalog) as $file) {
                unlink($file);
            }

            expect(array_keys(caseFiles()))->toBe(array_keys($catalog));

            return;
        }

        expect(array_keys($files))->toBe(array_keys($catalog));

        foreach ($files as $name => $file) {
            $content = (string) file_get_contents($file);
            $case = json_decode($content, false, 512, JSON_THROW_ON_ERROR);

            expect($content)->toBe(caseJson($case), $name)
                ->and($case->operationId.($case->variant === 'default' ? '' : '--'.$case->variant))->toBe($name);

            foreach ($case->steps as $step) {
                expect($step->expected)->toBeObject($name);
                unset($step->expected);
            }

            expect(caseJson($case))->toBe(caseJson(PanelCases::decoded($catalog[$name])), $name);
        }
    });

    it('cover every operation, and every status it documents or say why not', function () {
        $exceptions = json_decode((string) file_get_contents(PANEL_CASE_EXCEPTIONS), true, flags: JSON_THROW_ON_ERROR);
        $seen = [];

        foreach (caseFiles() as $file) {
            $case = json_decode((string) file_get_contents($file), false, 512, JSON_THROW_ON_ERROR);

            foreach ($case->steps as $step) {
                $seen[$step->operationId][(string) $step->expected->status] = true;
            }
        }

        foreach (casesOperations() as $id => $operation) {
            $documented = array_map('strval', array_keys($operation['responses']));
            $missing = array_values(array_diff($documented, array_keys($seen[$id] ?? []), array_keys($exceptions['operations'][$id] ?? [])));

            expect($missing)->toBe([], $id.' has no case for these statuses, and no reason in case-exceptions.json')
                ->and(array_filter(array_keys($seen[$id] ?? []), static fn (string $status): bool => str_starts_with($status, '2')))->not->toBe([], $id.' has no success case');

            foreach ($exceptions['operations'][$id] ?? [] as $status => $reason) {
                expect($documented)->toContain((string) $status)
                    ->and(isset($seen[$id][(string) $status]))->toBeFalse($id.' '.$status.' has a case: drop it from case-exceptions.json')
                    ->and($reason)->toBeString()->not->toBe('');
            }
        }

        expect(array_diff(array_keys($exceptions['operations']), array_keys(casesOperations())))->toBe([]);

        // Sorted, operations and statuses, so that a diff of the file reads.
        $sorted = $exceptions['operations'];
        ksort($sorted);

        foreach ($sorted as $id => $statuses) {
            ksort($statuses);
            $sorted[$id] = $statuses;
        }

        expect(caseJson($sorted))->toBe(caseJson($exceptions['operations']));
    });

    it('name each case after an operation, and send each step as its operation is called', function () {
        $operations = casesOperations();
        $routes = [];

        foreach (casesDocument()['paths'] as $path => $item) {
            foreach ($item as $method => $operation) {
                $routes[$operation['operationId']] = [strtoupper($method), '~^'.preg_replace('~\\\{(\w+)\\\}~', '[^?]+', preg_quote($path, '~')).'$~'];
            }
        }

        foreach (PanelCases::all(casesDocument()) as $name => $case) {
            expect($operations)->toHaveKey($case['operationId'])
                ->and($case['variant'])->toMatch('/^[a-z0-9]+(-[a-z0-9]+)*$/')
                ->and($case['description'])->toEndWith('.')
                ->and(array_column($case['steps'], 'operationId'))->toContain($case['operationId']);

            foreach ($case['steps'] as $step) {
                [$method, $pattern] = $routes[$step['operationId']] ?? throw new RuntimeException($name.': no operation '.$step['operationId']);

                expect($step['request']['method'])->toBe($method, $name)
                    ->and($step['request']['path'])->toMatch($pattern, $name);
            }
        }
    });
});

describe('the files', function () {
    it('fit case.schema.json and seed.schema.json', function () {
        foreach ([PANEL_CASE_SCHEMA, PANEL_SEED_SCHEMA] as $file) {
            $content = (string) file_get_contents($file);
            $schema = json_decode($content, true, flags: JSON_THROW_ON_ERROR);

            expect($content)->toBe(caseJson(json_decode($content, false, 512, JSON_THROW_ON_ERROR)), $file)
                ->and(array_keys($schema))->toBe(['$schema', 'title', 'description', '$ref', '$defs'])
                ->and(array_diff(array_merge(...array_map(JsonSchemaSubset::keywords(...), array_values($schema['$defs']))), JsonSchemaSubset::KEYWORDS))->toBe([], $file);
        }

        $cases = json_decode((string) file_get_contents(PANEL_CASE_SCHEMA), true, flags: JSON_THROW_ON_ERROR);
        $check = new JsonSchemaSubset($cases);

        foreach (caseFiles() as $name => $file) {
            $case = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

            expect($check->errors($case, ['$ref' => $cases['$ref']]))->toBe([], $name);
        }

        $seed = json_decode((string) file_get_contents(PANEL_SEED_SCHEMA), true, flags: JSON_THROW_ON_ERROR);

        expect((new JsonSchemaSubset($seed))->errors(PanelSeed::data(), ['$ref' => $seed['$ref']]))->toBe([]);

        // The seed's enums are the document's.
        foreach (['Role', 'Permission', 'RuleType', 'Reason', 'LogAction'] as $name) {
            expect($seed['$defs'][$name]['enum'])->toBe(casesDocument()['components']['schemas'][$name]['enum'], $name);
        }
    });

    it('refuse a case or a seed that does not fit', function () {
        $cases = json_decode((string) file_get_contents(PANEL_CASE_SCHEMA), true, flags: JSON_THROW_ON_ERROR);
        $seed = json_decode((string) file_get_contents(PANEL_SEED_SCHEMA), true, flags: JSON_THROW_ON_ERROR);
        $case = json_decode((string) file_get_contents(PANEL_CASES.'/createRule.json'), true, flags: JSON_THROW_ON_ERROR);
        $case['steps'][0]['request']['method'] = 'FETCH';
        $case['steps'][0]['expected']['headers']['x-powered-by'] = 'PHP';
        $data = PanelSeed::data();
        $data['users'][0]['role'] = 'root';
        unset($data['now']);

        expect((new JsonSchemaSubset($cases))->errors($case, ['$ref' => $cases['$ref']]))->toBe([
            '$.steps[0].request.method: "FETCH" is not one of the enum',
            '$.steps[0].expected.headers.x-powered-by: not in the schema',
        ])->and((new JsonSchemaSubset($seed))->errors($data, ['$ref' => $seed['$ref']]))->toBe([
            '$: "now" is required',
            '$.users[0].role: "root" is not one of the enum',
        ]);
    });

    it('hold what a port computes its own way to a placeholder, and the rest to the contract', function () {
        $operations = casesOperations();
        $versions = [];
        $urls = [];
        $walk = function (mixed $value, string $at) use (&$walk, &$versions, &$urls): void {
            if (is_array($value)) {
                foreach ($value as $key => $item) {
                    if ($key === 'version' && ! str_ends_with($at, '.errors')) {
                        $versions[$at.'.'.$key] = $item;
                    }

                    $walk($item, $at.'.'.$key);
                }
            } elseif (is_string($value) && preg_match('~^[a-z]+://(localhost|127\.0\.0\.1)\b~i', $value) === 1) {
                $urls[$at] = $value;
            }
        };

        foreach (caseFiles() as $name => $file) {
            $case = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);

            foreach ($case['steps'] as $index => $step) {
                $walk($step['expected']['body'] ?? null, $name.'#'.$index);
                $walk($step['expected']['html'] ?? null, $name.'#'.$index);

                // Cache-Control compares as a set: a file holds it sorted.
                if (isset($step['expected']['headers']['cache-control'])) {
                    expect($step['expected']['headers']['cache-control'])->toBe(PanelCaseRunner::directives($step['expected']['headers']['cache-control']), $name);
                }

                // Content-Security-Policy compares as a set of policies: a file holds them sorted.
                if (isset($step['expected']['headers']['content-security-policy'])) {
                    expect($step['expected']['headers']['content-security-policy'])->toBe(PanelCaseRunner::policies($step['expected']['headers']['content-security-policy']), $name);
                }

                // On a route with a limit, every 429 carries the route counter's headers.
                $throttle = $operations[$step['operationId']]['x-shieldon-throttle'];

                if ($step['expected']['status'] === 429) {
                    expect(isset($step['expected']['headers']['x-ratelimit-limit'], $step['expected']['headers']['x-ratelimit-remaining']))->toBe($throttle !== null, $name)
                        ->and($step['expected']['headers']['x-ratelimit-limit'] ?? null)->toBe($throttle === null ? null : (string) $throttle['limit'], $name);
                }
            }
        }

        // The pipeline's version (and the REST API's) is opaque.
        expect(array_unique(array_values($versions)))->toBe(['<any:string>'])
            // Absolute URLs of the server itself are the replay's origin's.
            ->and(array_filter($urls, static fn (string $url): bool => ! str_starts_with($url, PanelCaseRunner::ORIGIN.PanelCaseRunner::PANEL.'/')))->toBe([])
            ->and($urls)->not->toBe([]);
    });
});

describe('the comparison', function () {
    it('takes a placeholder for any value of its types', function () {
        $object = json_decode('{"a": 1, "b": "x", "c": null, "d": [1, 2], "e": {}}');

        expect(PanelCaseRunner::differences(json_decode('{"a": "<any:integer>", "b": "<any:string>", "c": "<any:string|null>", "d": "<any:array>", "e": "<any:object>"}'), $object))->toBe([])
            ->and(PanelCaseRunner::differences('<any>', null))->toBe([])
            ->and(PanelCaseRunner::differences('<ecosystem>', ['x']))->toBe([])
            ->and(PanelCaseRunner::differences('<any:number>', 1))->toBe([])
            ->and(PanelCaseRunner::differences('<any:number>', 1.5))->toBe([])
            ->and(PanelCaseRunner::differences('<any:boolean>', true))->toBe([])
            ->and(PanelCaseRunner::differences('<any:string>', 1))->toBe(['$: <any:string> expected, integer given'])
            ->and(PanelCaseRunner::differences('<any:text>', 'x'))->toBe(['$: <any:text> names an unknown type "text"']);
    });

    it('holds objects to their keys in any order, and lists to their order', function () {
        expect(PanelCaseRunner::differences(json_decode('{"a": 1, "b": 2}'), json_decode('{"b": 2, "a": 1}')))->toBe([])
            ->and(PanelCaseRunner::differences(json_decode('{"a": 1}'), json_decode('{"b": 1}')))->toBe(['$.a: missing', '$.b: not expected'])
            ->and(PanelCaseRunner::differences([1, 2], [2, 1]))->toBe(['$.0: 1 expected, 2 given', '$.1: 2 expected, 1 given'])
            ->and(PanelCaseRunner::differences([1], [1, 2]))->toBe(['$: 1 items expected, 2 given'])
            ->and(PanelCaseRunner::differences(json_decode('{}'), []))->toBe(['$: {} expected, [] given'])
            ->and(PanelCaseRunner::differences(1, 1.0))->toBe(['$: 1 expected, 1.0 given']);
    });

    it('takes Cache-Control\'s directives in any order and case', function () {
        expect(PanelCaseRunner::directives('private, no-cache'))->toBe('no-cache, private')
            ->and(PanelCaseRunner::directives('Private,  max-age=31536000 , IMMUTABLE,'))->toBe('immutable, max-age=31536000, private')
            ->and(PanelCaseRunner::header('cache-control', 'no-cache, private'))->toBe(PanelCaseRunner::header('cache-control', 'private, no-cache'));
    });

    it('takes every Content-Security-Policy header, its policies in any order', function () {
        expect(PanelCaseRunner::policies("frame-ancestors 'none', default-src 'none'; sandbox"))->toBe("default-src 'none'; sandbox, frame-ancestors 'none'")
            ->and(PanelCaseRunner::policies(" frame-ancestors 'none' ,"))->toBe("frame-ancestors 'none'")
            ->and(PanelCaseRunner::header('content-security-policy', 'b, a'))->toBe(PanelCaseRunner::header('content-security-policy', 'a, b'));
    });

    it('replaces the values at a path, "*" for every key or index', function () {
        $value = json_decode('{"data": [{"id": 1, "token": "a"}, {"id": 2, "token": "b"}], "token": "c"}');

        expect(caseJson(PanelCaseRunner::replace($value, 'data.*.token', '<any:string>')))->toBe(caseJson(json_decode('{"data": [{"id": 1, "token": "<any:string>"}, {"id": 2, "token": "<any:string>"}], "token": "c"}')))
            ->and(PanelCaseRunner::replace($value, '', '<any>'))->toBe('<any>')
            ->and(PanelCaseRunner::at($value, 'data.1.id'))->toBe(2)
            ->and(PanelCaseRunner::at($value, 'data.9.id'))->toBeNull()
            ->and(PanelCaseRunner::at('x', 'a'))->toBeNull();
    });
});
