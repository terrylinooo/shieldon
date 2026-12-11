<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Storage;

use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use InvalidArgumentException;
use Shieldon\Core\Branding\Logo;

/**
 * The admin panel's custom logo, in the "files" table (shieldon_files),
 * so every server sees the same one.
 *
 * Not a setting on purpose: the stored settings are read, and cached, on
 * every request through the firewall, and a logo of up to 256 KB has no
 * place on that path. The bytes are kept as base64 text, which every
 * database stores alike (MEDIUMTEXT on MySQL).
 */
final readonly class LogoStore
{
    public const NAME = 'panel.logo';

    public function __construct(
        private ConnectionResolverInterface $db,
        private ?string $connection = null,
        private string $table = 'shieldon_files',
    ) {}

    /**
     * The stored logo, checked again as it is read; null when none is
     * stored or the row is no longer a valid logo.
     */
    public function get(): ?Logo
    {
        $content = $this->query()->where('name', self::NAME)->value('content');
        $bytes = is_string($content) ? base64_decode($content, true) : false;

        if ($bytes === false) {
            return null;
        }

        try {
            return Logo::fromBytes($bytes);
        } catch (InvalidArgumentException) {
            return null;
        }
    }

    public function put(Logo $logo, int $now): void
    {
        $this->query()->upsert([[
            'name' => self::NAME,
            'type' => $logo->mimeType(),
            'content' => base64_encode($logo->bytes),
            'updated_at' => $now,
        ]], ['name'], ['type', 'content', 'updated_at']);
    }

    public function forget(): void
    {
        $this->query()->where('name', self::NAME)->delete();
    }

    private function query(): Builder
    {
        return $this->db->connection($this->connection)->table($this->table);
    }
}
