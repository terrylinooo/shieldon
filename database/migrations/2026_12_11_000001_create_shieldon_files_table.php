<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Database\Schema\Builder;
use Illuminate\Support\Facades\Schema;
use Shieldon\Laravel\Storage\DatabaseOptions;

/**
 * Files the admin panel keeps, such as its custom logo (LogoStore). The
 * content is base64 text: MEDIUMTEXT on MySQL holds the largest logo,
 * which TEXT would not.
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
        $collation = match ($schema->getConnection()->getDriverName()) {
            'pgsql' => 'C',
            'mysql', 'mariadb' => 'utf8mb4_bin',
            default => null,
        };

        $schema->create($this->options()->table('files'), function (Blueprint $table) use ($collation): void {
            $name = $table->string('name', 191);

            if ($collation !== null) {
                $name->collation($collation);
            }

            $name->primary();
            $table->string('type', 32);
            $table->mediumText('content');
            $table->bigInteger('updated_at');
        });
    }

    public function down(): void
    {
        $this->schema()->dropIfExists($this->options()->table('files'));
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
