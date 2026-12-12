<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * The components built in the panel's Components page (ComponentStore):
 * a name, a description, whether all or any condition must hold, the
 * action, and the conditions as JSON. Where each runs in the pipeline,
 * and whether it is on, are the settings pipeline.order and
 * pipeline.disabled, like every other stage. Times are Unix seconds.
 */
return new class extends Migration
{
    public function getConnection(): ?string
    {
        return $this->options()->connection;
    }

    public function up(): void
    {
        $this->schema()->create($this->options()->table('components'), function (Blueprint $table): void {
            $table->id();
            $table->string('name', 100);
            $table->string('description', 500)->default('');
            $table->string('match', 8);
            $table->string('action', 16);
            $table->text('conditions');
            $table->bigInteger('created_at');
            $table->bigInteger('updated_at');
        });
    }

    public function down(): void
    {
        $this->schema()->dropIfExists($this->options()->table('components'));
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
