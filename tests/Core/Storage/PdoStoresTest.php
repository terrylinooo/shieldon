<?php

declare(strict_types=1);

use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Core\Storage\Pdo\PdoEdgeStateRepository;
use Shieldon\Core\Storage\Pdo\PdoLogRepository;
use Shieldon\Core\Storage\Pdo\PdoRuleRepository;
use Shieldon\Core\Storage\Pdo\PdoSchema;
use Shieldon\Core\Storage\Pdo\PdoSettingsRepository;
use Shieldon\Tests\Core\Fakes\TestDatabases;

foreach (TestDatabases::DIALECTS as $dialect) {
    describe($dialect, function () use ($dialect) {
        beforeEach(function () use ($dialect) {
            $this->db = TestDatabases::create($dialect) ?? $this->markTestSkipped(TestDatabases::skipReason($dialect));
            $this->clock = new FrozenClock(1_700_000_000);
            $this->store = new PdoCounterStore($this->db, $this->clock);
            $this->rules = new PdoRuleRepository($this->db, $this->clock);
            $this->logs = new PdoLogRepository($this->db);
            $this->settings = new PdoSettingsRepository($this->db);
            $this->edgeState = new PdoEdgeStateRepository($this->db);
        });

        afterEach(function () {
            if (isset($this->db)) {
                (new PdoSchema($this->db))->drop();
            }
        });

        describe('counters', fn () => counterStoreContract());
        describe('rules', fn () => ruleRepositoryContract());
        describe('logs', fn () => logRepositoryContract());
        describe('settings', fn () => settingsRepositoryContract());
        describe('edge state', fn () => edgeStateRepositoryContract());

        it('reads a stored setting that is not valid JSON as null', function () {
            $this->db->run("INSERT INTO {$this->db->table('settings')} (name, value) VALUES (?, ?)", ['broken', '{"cut off']);

            expect($this->settings->get('broken', 'default'))->toBeNull()
                ->and($this->settings->all())->toBe(['broken' => null]);
        });

        it('creates its tables idempotently', function () {
            $this->rules->save(Rule::allow('192.0.2.1', $this->clock->now()));

            (new PdoSchema($this->db))->create();

            expect($this->rules->count())->toBe(1);
        });

        it('adds an index a newer version brings to a table there is', function () use ($dialect) {
            $index = $this->db->name('rules', '_type_reason_created_at_index');
            $this->db->pdo->exec($dialect === 'mysql'
                ? sprintf('DROP INDEX %s ON %s', $this->db->dialect->quote($index), $this->db->table('rules'))
                : sprintf('DROP INDEX %s', $this->db->dialect->quote($index)));

            (new PdoSchema($this->db))->create();
            (new PdoSchema($this->db))->create();

            $count = match ($dialect) {
                'mysql' => $this->db->value('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND index_name = ?', [$index]),
                'pgsql' => $this->db->value('SELECT COUNT(*) FROM pg_indexes WHERE indexname = ?', [$index]),
                default => $this->db->value("SELECT COUNT(*) FROM sqlite_master WHERE type = 'index' AND name = ?", [$index]),
            };

            expect((int) $count)->toBeGreaterThan(0);
        });

        it('stores pool members as hashes, never as given', function () {
            $this->store->touch('p', 'secret-session-id', 60);

            $members = $this->db->run("SELECT member FROM {$this->db->table('pool_members')}")->fetchAll(PDO::FETCH_COLUMN);

            expect($members)->toBe([hash('sha256', 'secret-session-id')]);
        });

        it('prunes expired counters and pool members', function () {
            $this->store->increment('short', 10);
            $this->store->increment('long', 100);
            $this->store->touch('p', 'alice', 10);
            $this->store->touch('p', 'bob', 100);
            $this->clock->advance(10);

            expect($this->store->prune())->toBe(1);

            $this->clock->advance(1);

            expect($this->store->prune())->toBe(1)
                ->and($this->store->get('long'))->toBe(1)
                ->and($this->store->touch('p', 'bob', 100))->toBe(1);
        });

        it('counts each increment once across connections', function () use ($dialect) {
            // An in-memory SQLite database belongs to one connection, so
            // SQLite shares a file here.
            $file = $dialect === 'sqlite' ? tempnam(sys_get_temp_dir(), 'shieldon') : null;
            $connect = fn (): PDO => $file === null ? TestDatabases::pdo($dialect) : new PDO('sqlite:'.$file);

            try {
                $first = new Database($connect(), $this->db->prefix);
                (new PdoSchema($first))->create();
                $one = new PdoCounterStore($first, $this->clock);
                $two = new PdoCounterStore(new Database($connect(), $this->db->prefix), $this->clock);

                for ($i = 1; $i <= 10; $i++) {
                    expect(($i % 2 === 0 ? $one : $two)->increment('shared', 60))->toBe($i);
                }

                expect($two->touch('p', 'alice', 60))->toBe(1)
                    ->and($one->touch('p', 'bob', 60))->toBe(2)
                    ->and($two->touch('p', 'alice', 60))->toBe(1);
            } finally {
                if ($file !== null) {
                    unlink($file);
                }
            }
        });

        it('counts each attempt once across connections', function () use ($dialect) {
            $file = $dialect === 'sqlite' ? tempnam(sys_get_temp_dir(), 'shieldon') : null;
            $connect = fn (): PDO => $file === null ? TestDatabases::pdo($dialect) : new PDO('sqlite:'.$file);

            try {
                $first = new Database($connect(), $this->db->prefix);
                (new PdoSchema($first))->create();
                $one = new PdoRuleRepository($first, $this->clock);
                $two = new PdoRuleRepository(new Database($connect(), $this->db->prefix), $this->clock);
                $now = $this->clock->now();
                $one->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+3600 seconds')));

                for ($i = 1; $i <= 10; $i++) {
                    expect(($i % 2 === 0 ? $one : $two)->recordAttempt('192.0.2.1', 5, 1800))->toBe($i);
                }

                expect($one->find('192.0.2.1')?->attempts)->toBe(10);
            } finally {
                if ($file !== null) {
                    unlink($file);
                }
            }
        });
    });
}
