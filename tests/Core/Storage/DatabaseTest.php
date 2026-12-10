<?php

declare(strict_types=1);

use Shieldon\Core\Storage\Pdo\Database;
use Shieldon\Core\Storage\Pdo\Dialect;
use Shieldon\Core\Storage\Pdo\PdoSchema;

it('accepts an empty or identifier prefix', function (string $prefix) {
    expect((new Database(new PDO('sqlite::memory:'), $prefix))->table('rules'))->toBe('"'.$prefix.'rules"');
})->with(['', 'shieldon_', 'App_2', '_x']);

it('rejects a prefix that is not an identifier', function (string $prefix) {
    new Database(new PDO('sqlite::memory:'), $prefix);
})->throws(InvalidArgumentException::class)->with(['1x', "shieldon_\n", 'a-b', 'a b', 'x"; DROP TABLE users; --', str_repeat('p', 33)]);

it('rejects an unsupported driver', function () {
    $pdo = new class('sqlite::memory:') extends PDO
    {
        public function getAttribute(int $attribute): mixed
        {
            return $attribute === PDO::ATTR_DRIVER_NAME ? 'sqlsrv' : parent::getAttribute($attribute);
        }
    };

    new Database($pdo);
})->throws(InvalidArgumentException::class, 'The "sqlsrv" PDO driver is not supported');

it('rejects a table that is not one of its own', function () {
    (new Database(new PDO('sqlite::memory:')))->table('users');
})->throws(InvalidArgumentException::class, '"users" is not a Shieldon table.');

it('requires a connection that throws on errors', function () {
    $pdo = new PDO('sqlite::memory:');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_SILENT);

    new Database($pdo);
})->throws(InvalidArgumentException::class, 'PDO::ERRMODE_EXCEPTION');

it('quotes identifiers per dialect', function () {
    expect(Dialect::MySql->quote('t'))->toBe('`t`')
        ->and(Dialect::PostgreSql->quote('t'))->toBe('"t"')
        ->and(Dialect::Sqlite->quote('t'))->toBe('"t"');
});

it('builds an upsert per dialect', function () {
    expect(Dialect::MySql->upsert('`t`', ['a', 'b'], ['a'], ['b']))
        ->toBe('INSERT INTO `t` (a, b) VALUES (?, ?) ON DUPLICATE KEY UPDATE b = VALUES(b)')
        ->and(Dialect::PostgreSql->upsert('"t"', ['a', 'b'], ['a'], ['b']))
        ->toBe('INSERT INTO "t" (a, b) VALUES (?, ?) ON CONFLICT (a) DO UPDATE SET b = excluded.b');
});

it('runs a callback in a transaction and rolls it back on failure', function () {
    $db = new Database(new PDO('sqlite::memory:'));
    (new PdoSchema($db))->create();

    try {
        $db->atomically(function () use ($db): void {
            $db->run("INSERT INTO {$db->table('settings')} (name, value) VALUES ('a', '1')");

            throw new RuntimeException('boom');
        });
    } catch (RuntimeException) {
    }

    expect($db->value("SELECT COUNT(*) FROM {$db->table('settings')}"))->toBe(0)
        ->and($db->atomically(fn () => 'done'))->toBe('done')
        ->and($db->pdo->inTransaction())->toBeFalse();
});

it('joins a transaction the caller already opened', function () {
    $db = new Database(new PDO('sqlite::memory:'));
    (new PdoSchema($db))->create();
    $db->pdo->beginTransaction();

    $db->atomically(fn () => $db->run("INSERT INTO {$db->table('settings')} (name, value) VALUES ('a', '1')"));

    expect($db->pdo->inTransaction())->toBeTrue();

    $db->pdo->rollBack();

    expect($db->value("SELECT COUNT(*) FROM {$db->table('settings')}"))->toBe(0);
});

it('creates prefixed tables and indexes for every dialect', function (Dialect $dialect) {
    // A connection that claims to be another driver; statements() only builds SQL.
    $pdo = new class('sqlite::memory:') extends PDO
    {
        public string $driver = 'sqlite';

        public function getAttribute(int $attribute): mixed
        {
            return $attribute === PDO::ATTR_DRIVER_NAME ? $this->driver : parent::getAttribute($attribute);
        }
    };
    $pdo->driver = $dialect->value;

    $sql = implode("\n", (new PdoSchema(new Database($pdo, 'app_')))->statements());

    expect($sql)->toContain('app_rules', 'app_logs', 'app_settings', 'app_counters', 'app_pool_members', 'app_pool_members_pool_member_unique')
        ->not->toContain('shieldon_');

    // Hex hashes need one byte per character, not the four utf8mb4 reserves.
    $dialect === Dialect::MySql
        ? expect($sql)->toContain('member CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL')
        : expect($sql)->toContain('member CHAR(64) NOT NULL')->not->toContain('ascii');
})->with(Dialect::cases());
