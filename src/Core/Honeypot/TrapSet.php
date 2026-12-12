<?php

declare(strict_types=1);

namespace Shieldon\Core\Honeypot;

use DateTimeImmutable;
use DateTimeInterface;
use Exception;
use JsonException;
use Shieldon\Core\Inspection\Visitor;

/**
 * The decoy URLs of one site, as the trap file holds them (TrapFile):
 *
 *     {
 *         "version": 1,
 *         "generated_at": "2026-12-13T08:00:00+00:00",
 *         "traps": [
 *             {"path": "/api/v2/payments/apple-pay/validate-merchant/7f3a9c2e", "family": "apple-pay", "name": "paymentsApplePayValidateMerchant"}
 *         ]
 *     }
 *
 * The server matches requests against it (match()), and the front-end
 * build (resources/vite/honeypot.js) puts the same paths in the site's
 * scripts, so the file is committed with the app and both read the
 * same one.
 *
 * A request matches a trap when either reading of its path (the
 * router's or the resolved one, see RequestPath) is the trap's path,
 * without regard to letter case, whatever the method. Both readings
 * have the query string and a trailing "/" dropped and are decoded
 * once, so "/API/V2/Payments%2Fapple-pay/.../?x=1" matches too, where
 * the request reaches the stage. In Laravel a trap is reached through
 * its own route, which matches the path in its letter case, so a case
 * variant reaches the firewall only where the shieldon middleware runs
 * on every request. Each request costs two lookups in an array.
 */
final readonly class TrapSet
{
    public const VERSION = 1;

    public const MAX_TRAPS = 500;

    /**
     * How deep the JSON may nest, as json_decode() counts: the file needs 4.
     */
    public const MAX_DEPTH = 8;

    /**
     * "generated_at": an ISO 8601 date and time with its offset, as
     * toJson() writes it. Relative words ("now") are refused, as the
     * Vite plugin refuses them.
     */
    public const GENERATED_AT = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:Z|[+-]\d{2}:\d{2})\z/';

    /**
     * @var array<string, Trap> By Trap::key().
     */
    private array $byKey;

    /**
     * @var list<Trap>
     */
    public array $traps;

    /**
     * @param  iterable<Trap>  $traps
     *
     * @throws InvalidTrapFile when there is no trap, too many, or two with the same path.
     */
    public function __construct(iterable $traps, public DateTimeImmutable $generatedAt)
    {
        $byKey = [];

        foreach ($traps as $trap) {
            if (isset($byKey[$trap->key()])) {
                throw new InvalidTrapFile(sprintf('The trap "%s" is listed twice.', $trap->path));
            }

            $byKey[$trap->key()] = $trap;
        }

        if ($byKey === [] || count($byKey) > self::MAX_TRAPS) {
            throw new InvalidTrapFile(sprintf('A trap file holds from 1 to %d traps, %d given.', self::MAX_TRAPS, count($byKey)));
        }

        $this->byKey = $byKey;
        $this->traps = array_values($byKey);
    }

    /**
     * The trap the visitor asked for, or null.
     */
    public function match(Visitor $visitor): ?Trap
    {
        return $this->byKey[strtolower($visitor->routerPath)] ?? $this->byKey[strtolower($visitor->normalizedPath)] ?? null;
    }

    /**
     * Whether $path is one of the traps, without regard to letter case.
     */
    public function has(string $path): bool
    {
        return isset($this->byKey[strtolower($path)]);
    }

    /**
     * @throws InvalidTrapFile when the JSON is not a trap file of this version.
     */
    public static function fromJson(string $json): self
    {
        try {
            $data = json_decode($json, true, self::MAX_DEPTH, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InvalidTrapFile('The trap file is not valid JSON: '.$e->getMessage());
        }

        // 1.0 is 1 to JavaScript, so the Vite plugin reads it: read it too.
        $version = is_array($data) ? ($data['version'] ?? null) : null;

        if (! is_array($data) || ! in_array($version, [self::VERSION, (float) self::VERSION], true)) {
            throw new InvalidTrapFile(sprintf('The trap file must be an object with "version": %d.', self::VERSION));
        }

        $generatedAt = $data['generated_at'] ?? null;

        try {
            $time = is_string($generatedAt) && preg_match(self::GENERATED_AT, $generatedAt) === 1 ? new DateTimeImmutable($generatedAt) : null;
        } catch (Exception) {
            $time = null;
        }

        if ($time === null) {
            throw new InvalidTrapFile('The trap file needs "generated_at", a date and time such as "2026-12-13T08:00:00+00:00".');
        }

        $list = $data['traps'] ?? null;

        if (! is_array($list) || ! array_is_list($list)) {
            throw new InvalidTrapFile('The trap file needs "traps", a list.');
        }

        $traps = [];

        foreach ($list as $index => $entry) {
            $path = is_array($entry) ? ($entry['path'] ?? null) : null;
            $family = is_array($entry) ? ($entry['family'] ?? null) : null;
            $name = is_array($entry) ? ($entry['name'] ?? null) : null;

            if (! is_string($path) || ! is_string($family) || ! is_string($name)) {
                throw new InvalidTrapFile(sprintf('Trap %d needs a "path", a "family" and a "name", each a string.', $index + 1));
            }

            $traps[] = new Trap($path, $family, $name);
        }

        return new self($traps, $time);
    }

    public function toJson(): string
    {
        return json_encode([
            'version' => self::VERSION,
            'generated_at' => $this->generatedAt->format(DateTimeInterface::ATOM),
            'traps' => array_map(static fn (Trap $trap): array => $trap->toArray(), $this->traps),
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }
}
