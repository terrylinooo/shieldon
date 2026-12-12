<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * The indexes RuleRepository::edgeBans() reads by: the manual bans, and
 * the bans that never expire, each newest first. Without them an edge
 * sync would scan every ban, the honeypot's expiring ones included.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return $this->options()->connection;
    }

    public function up(): void
    {
        $this->schema()->table($this->options()->table('rules'), function (Blueprint $table): void {
            $table->index(['type', 'reason', 'created_at']);
            $table->index(['type', 'expires_at', 'created_at']);
        });
    }

    public function down(): void
    {
        $this->schema()->table($this->options()->table('rules'), function (Blueprint $table): void {
            $table->dropIndex(['type', 'reason', 'created_at']);
            $table->dropIndex(['type', 'expires_at', 'created_at']);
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
