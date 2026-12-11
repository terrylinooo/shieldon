<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * The audit log (AuditStore): who changed what in the panel or with an
 * Artisan command, and every sign-in. "before" and "after" are JSON
 * without secrets. The actor's name is copied, so an entry still reads
 * after its account is deleted. Times are Unix seconds; shieldon:prune
 * deletes entries older than shieldon.audit.retention_days.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return $this->options()->connection;
    }

    public function up(): void
    {
        $this->schema()->create($this->options()->table('audit'), function (Blueprint $table): void {
            $table->id();
            $table->string('actor_type', 16);
            $table->string('actor_id', 64)->nullable();
            $table->string('actor_name', 191);
            $table->string('event', 64);
            $table->string('resource', 32);
            $table->string('target', 255)->nullable();
            $table->mediumText('before')->nullable();
            $table->mediumText('after')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->bigInteger('created_at')->index();
            $table->index(['resource', 'created_at']);
            $table->index(['event', 'created_at']);
        });
    }

    public function down(): void
    {
        $this->schema()->dropIfExists($this->options()->table('audit'));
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
