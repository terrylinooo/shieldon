<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * The admin panel's own accounts (AccountStore), apart from the app's
 * users. The password is a Laravel Hash, the TOTP secret is sealed with
 * APP_KEY, and the recovery codes are SHA-256 hashes: nothing here is a
 * secret in clear. Times are Unix seconds.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return $this->options()->connection;
    }

    public function up(): void
    {
        $this->schema()->create($this->options()->table('users'), function (Blueprint $table): void {
            $table->id();
            // Stored in lower case, so "Admin" and "admin" are one name.
            $table->string('username', 64)->unique();
            $table->string('name', 100);
            $table->string('password');
            $table->string('role', 16);
            $table->text('permissions');
            $table->text('two_factor_secret')->nullable();
            $table->bigInteger('two_factor_confirmed_at')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->bigInteger('two_factor_last_step')->nullable();
            $table->bigInteger('last_login_at')->nullable();
            $table->string('last_login_ip', 45)->nullable();
            $table->bigInteger('created_at');
            $table->bigInteger('updated_at');
        });
    }

    public function down(): void
    {
        $this->schema()->dropIfExists($this->options()->table('users'));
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
