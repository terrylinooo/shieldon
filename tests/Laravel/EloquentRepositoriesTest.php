<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Shieldon\Core\Clock\FrozenClock;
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

            $options = DatabaseOptions::from(config());
            $this->clock = new FrozenClock(1_700_000_000);
            $this->rules = new EloquentRuleRepository($this->clock, $connection, $options->table('rules'));
            $this->logs = new EloquentLogRepository($connection, $options->table('logs'));
            $this->settings = new EloquentSettingsRepository($connection, $options->table('settings'));
        });

        afterEach(function () {
            $this->migration?->down();
        });

        describe('rules', fn () => ruleRepositoryContract());
        describe('logs', fn () => logRepositoryContract());
        describe('settings', fn () => settingsRepositoryContract());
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
    });

    it('creates its tables under the prefix', function () {
        expect(Schema::connection('prefixed')->hasTable('shieldon_rules'))->toBeTrue()
            ->and(DB::connection('prefixed')->getPdo()->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'app_shieldon_rules'")->fetchColumn())->toBe(1);
    });

    // recordAttempt() writes plain SQL, so the prefix must reach it too.
    describe('rules', fn () => ruleRepositoryContract());
});
