<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * The tables of the Eloquent repositories: stored rules, logs and settings.
 *
 * The connection and table names come from the "database" section of
 * config/shieldon.php. Times are Unix timestamps, so no database time zone
 * is involved. IP addresses and keys use a binary collation, so every
 * database compares and sorts them the same way.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return $this->options()->connection;
    }

    public function up(): void
    {
        $schema = $this->schema();
        $options = $this->options();
        $collation = match ($schema->getConnection()->getDriverName()) {
            'pgsql' => 'C',
            'mysql', 'mariadb' => 'utf8mb4_bin',
            default => null,
        };
        $binary = static fn (ColumnDefinition $column): ColumnDefinition => $collation === null
            ? $column
            : $column->collation($collation);

        $schema->create($options->table('rules'), function (Blueprint $table) use ($binary): void {
            $binary($table->string('ip', 45))->primary();
            $table->string('type', 16);
            $table->string('reason', 32);
            $table->bigInteger('created_at');
            $table->bigInteger('expires_at')->nullable();
            $table->integer('attempts')->default(0);
            $table->bigInteger('last_attempt_at')->nullable();

            $table->index(['type', 'created_at']);
            $table->index('created_at');
            $table->index('expires_at');
        });

        $schema->create($options->table('logs'), function (Blueprint $table) use ($binary): void {
            $table->id();
            $binary($table->string('ip', 45));
            $table->string('action', 16);
            $table->string('reason', 32)->nullable();
            $table->string('detail', 255)->nullable();
            $table->string('method', 16);
            $table->string('path', 2048);
            $table->string('user_agent', 512);
            $table->bigInteger('occurred_at');

            $table->index('occurred_at');
            $table->index(['ip', 'occurred_at']);
        });

        $schema->create($options->table('settings'), function (Blueprint $table) use ($binary): void {
            $binary($table->string('name', 191))->primary();
            $table->text('value');
        });
    }

    public function down(): void
    {
        $schema = $this->schema();
        $options = $this->options();

        foreach (['settings', 'logs', 'rules'] as $table) {
            $schema->dropIfExists($options->table($table));
        }
    }

    private function schema(): Builder
    {
        return Schema::connection($this->getConnection());
    }

    private function options(): DatabaseOptions
    {
        return DatabaseOptions::from(config());
    }
};
