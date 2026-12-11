<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Database\Schema\ColumnDefinition;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * What the edge sync last did (DatabaseEdgeStateRepository): the last run
 * of each provider, and the entries each provider holds after it, for the
 * admin panel and shieldon:doctor. Names and CIDRs use a binary
 * collation, so every database compares them the same way.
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

        $schema->create($options->table('edge_syncs'), function (Blueprint $table) use ($binary): void {
            $binary($table->string('name', 64))->primary();
            $table->string('provider', 64);
            $table->bigInteger('synced_at');
            $table->integer('added')->default(0);
            $table->integer('removed')->default(0);
            $table->integer('unchanged')->default(0);
            $table->integer('duplicates')->default(0);
            $table->integer('over_cap')->default(0);
            $table->integer('held')->nullable();
            $table->text('excluded');
            $table->text('error')->nullable();
        });

        $schema->create($options->table('edge_entries'), function (Blueprint $table) use ($binary): void {
            $table->id();
            $binary($table->string('name', 64));
            $binary($table->string('cidr', 49));

            $table->unique(['name', 'cidr']);
            $table->index('cidr');
        });
    }

    public function down(): void
    {
        $schema = $this->schema();
        $options = $this->options();

        foreach (['edge_entries', 'edge_syncs'] as $table) {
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
