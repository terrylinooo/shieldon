<?php

declare(strict_types=1);

namespace Shieldon\Core\Edge;

/**
 * An edge provider's answer, as EdgeHttp returns it, whatever its status.
 */
final readonly class EdgeResponse
{
    /**
     * @param  array<string, string>  $headers  Lower-case names; repeated headers joined with ", ".
     */
    public function __construct(
        public int $status,
        public string $body = '',
        public array $headers = [],
    ) {}

    public function isSuccessful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /**
     * The body decoded as a JSON object or array, or null when it is not one.
     *
     * @return array<array-key, mixed>|null
     */
    public function json(): ?array
    {
        $json = json_decode($this->body, true);

        return is_array($json) ? $json : null;
    }

    public function header(string $name): ?string
    {
        return $this->headers[strtolower($name)] ?? null;
    }
}
