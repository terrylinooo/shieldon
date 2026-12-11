<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Clock\FrozenClock;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Storage\DatabaseEdgeStateRepository;
use Shieldon\Laravel\Storage\DatabaseOptions;
use Shieldon\Laravel\Storage\EloquentLogRepository;
use Shieldon\Laravel\Storage\EloquentRuleRepository;
use Shieldon\Laravel\Storage\EloquentSettingsRepository;
use Shieldon\Tests\Core\Fakes\TestDatabases;
use Shieldon\Tests\Laravel\Fixtures\TestConnections;

foreach (TestConnections::NAMES as $connection) {
    describe($connection, function () use ($connection) {
        beforeEach(function () use ($connection) {
            if ($connection !== 'testing') {
                $config = TestConnections::config($connection) ?? $this->markTestSkipped(TestDatabases::skipReason($connection));
                config()->set('database.connections.'.$connection, $config);
            }

            // The package migration, on this connection, under table names
            // of its own, so parallel runs can share one database server.
            $prefix = TestDatabases::prefix();
            config()->set('shieldon.database', [
                'connection' => $connection,
                'tables' => array_map(fn (string $table) => $prefix.$table, DatabaseOptions::TABLES),
            ]);
            $this->migration = require __DIR__.'/../../database/migrations/2026_12_11_000000_create_shieldon_tables.php';
            $this->migration->up();
            $this->edgeMigration = require __DIR__.'/../../database/migrations/2026_12_11_000002_create_shieldon_edge_tables.php';
            $this->edgeMigration->up();

            $options = DatabaseOptions::from(config());
            $this->clock = new FrozenClock(1_700_000_000);
            $this->rules = new EloquentRuleRepository($this->clock, $connection, $options->table('rules'));
            $this->logs = new EloquentLogRepository($connection, $options->table('logs'));
            $this->settings = new EloquentSettingsRepository($connection, $options->table('settings'));
            $this->edgeState = new DatabaseEdgeStateRepository(app('db'), $connection, $options->table('edge_syncs'), $options->table('edge_entries'));
        });

        // Close the connection too: otherwise every MySQL and PostgreSQL
        // test leaves one open until the file finishes, and the five
        // combinations sharing one server run out of connections.
        afterEach(function () use ($connection) {
            $this->migration?->down();
            $this->edgeMigration?->down();
            DB::purge($connection);
        });

        describe('rules', fn () => ruleRepositoryContract());
        describe('logs', fn () => logRepositoryContract());
        describe('settings', fn () => settingsRepositoryContract());
        describe('edge state', fn () => edgeStateRepositoryContract());
    });
}

describe('a connection with a table prefix', function () {
    beforeEach(function () {
        config()->set('database.connections.prefixed', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => 'app_',
        ]);
        config()->set('shieldon.database.connection', 'prefixed');
        $this->migration = require __DIR__.'/../../database/migrations/2026_12_11_000000_create_shieldon_tables.php';
        $this->migration->up();

        $this->clock = new FrozenClock(1_700_000_000);
        $this->rules = new EloquentRuleRepository($this->clock, 'prefixed');
    });

    afterEach(function () {
        $this->migration?->down();
        DB::purge('prefixed');
    });

    it('creates its tables under the prefix', function () {
        expect(Schema::connection('prefixed')->hasTable('shieldon_rules'))->toBeTrue()
            ->and(DB::connection('prefixed')->getPdo()->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'app_shieldon_rules'")->fetchColumn())->toBe(1);
    });

    // recordAttempt() writes plain SQL, so the prefix must reach it too.
    describe('rules', fn () => ruleRepositoryContract());
});

// With separate read and write hosts, Laravel sends plain selects to the
// read PDO. The atomic writes of the rule repository must still reach the
// write PDO: here the read side is unusable, so a write sent there fails.
foreach (TestConnections::NAMES as $connection) {
    describe($connection.' with a read replica', function () use ($connection) {
        beforeEach(function () use ($connection) {
            $config = $connection === 'testing'
                ? ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '']
                : TestConnections::config($connection) ?? $this->markTestSkipped(TestDatabases::skipReason($connection));

            // Another in-memory database has none of the tables; a database
            // that does not exist cannot even be connected to.
            $config['read'] = ['database' => $connection === 'testing' ? ':memory:' : 'shieldon_no_such_database'];
            $config['write'] = [];
            config()->set('database.connections.replicated', $config);

            config()->set('shieldon.database', [
                'connection' => 'replicated',
                'tables' => array_map(fn (string $table) => TestDatabases::prefix().$table, DatabaseOptions::TABLES),
            ]);
            $this->migration = require __DIR__.'/../../database/migrations/2026_12_11_000000_create_shieldon_tables.php';
            $this->migration->up();

            $this->clock = new FrozenClock(1_700_000_000);
            $this->rules = new EloquentRuleRepository($this->clock, 'replicated', DatabaseOptions::from(config())->table('rules'));
        });

        afterEach(function () {
            $this->migration?->down();
            DB::purge('replicated');
        });

        it('records attempts and escalates on the write connection', function () {
            $now = $this->clock->now();
            $this->rules->save(Rule::temporaryDeny('192.0.2.1', Reason::MinutelyLimit, $now, $now->modify('+3600 seconds')));

            $this->clock->advance(5);
            expect($this->rules->recordAttempt('192.0.2.1', 5, 1800))->toBe(1);

            $this->clock->advance(5);
            expect($this->rules->recordAttempt('192.0.2.1', 5, 1800))->toBe(2)
                ->and($this->rules->escalate('192.0.2.1'))->toBeTrue();

            // Read the result back from the write side, the only one with tables.
            DB::connection('replicated')->useWriteConnectionWhenReading();

            expect($this->rules->find('192.0.2.1'))
                ->type->toBe(RuleType::Deny)
                ->expiresAt->toBeNull();
        });
    });
}
