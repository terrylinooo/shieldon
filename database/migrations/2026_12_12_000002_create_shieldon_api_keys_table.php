<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * The REST API's keys (ApiKeyStore). A key is "shd_<key_id>_<secret>":
 * only the SHA-256 hash of the secret is kept, so the key cannot be read
 * back. "user_id" is the panel account that made it; its permissions are
 * checked again on every request. Times are Unix seconds.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return $this->options()->connection;
    }

    public function up(): void
    {
        $this->schema()->create($this->options()->table('api_keys'), function (Blueprint $table): void {
            $table->id();
            $table->string('key_id', 32)->unique();
            $table->string('name', 100);
            $table->unsignedBigInteger('user_id')->index();
            $table->char('secret_hash', 64);
            $table->text('scopes');
            $table->text('allowed_ips')->nullable();
            $table->unsignedInteger('rate_limit')->nullable();
            $table->bigInteger('expires_at')->nullable();
            $table->bigInteger('last_used_at')->nullable();
            $table->string('last_used_ip', 45)->nullable();
            $table->bigInteger('created_at');
        });
    }

    public function down(): void
    {
        $this->schema()->dropIfExists($this->options()->table('api_keys'));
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
