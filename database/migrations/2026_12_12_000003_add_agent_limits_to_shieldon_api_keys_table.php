<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * Two limits on what a key's holder, often an AI agent, may change:
 * "requires_approval" turns its writes through the MCP server into
 * requests a person approves (and keeps it read-only on the REST API),
 * and "bans_per_hour" caps its bans (null for shieldon.api.bans_per_hour).
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return $this->options()->connection;
    }

    public function up(): void
    {
        $this->schema()->table($this->options()->table('api_keys'), function (Blueprint $table): void {
            $table->boolean('requires_approval')->default(false);
            $table->unsignedInteger('bans_per_hour')->nullable();
        });
    }

    public function down(): void
    {
        $this->schema()->table($this->options()->table('api_keys'), function (Blueprint $table): void {
            $table->dropColumn(['requires_approval', 'bans_per_hour']);
        });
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
