<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * What an AI agent's key asked to change through the MCP server and a
 * person must approve first (ApprovalStore). "api_key_id" is the key's
 * row and "key_id" its public id, so a key revoked and a later one
 * given the same row id are told apart; the key's name is copied so the
 * request still reads after it is revoked. "status" is pending,
 * approved, rejected or failed; a pending request past "expires_at" is
 * expired. Times are Unix seconds.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return $this->options()->connection;
    }

    public function up(): void
    {
        $this->schema()->create($this->options()->table('approvals'), function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('api_key_id')->index();
            $table->string('key_id', 32);
            $table->string('key_name', 100);
            $table->unsignedBigInteger('user_id');
            $table->string('tool', 32);
            $table->text('arguments');
            $table->string('note', 500)->nullable();
            $table->string('status', 16)->index();
            $table->text('result')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent', 512)->nullable();
            $table->string('decided_by_id', 64)->nullable();
            $table->string('decided_by_name', 191)->nullable();
            $table->bigInteger('decided_at')->nullable();
            $table->bigInteger('expires_at');
            $table->bigInteger('created_at')->index();
        });
    }

    public function down(): void
    {
        $this->schema()->dropIfExists($this->options()->table('approvals'));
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
