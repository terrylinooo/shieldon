<?php

declare(strict_types=1);

namespace Shieldon\Core\Logs;

use DateTimeImmutable;
use InvalidArgumentException;
use Shieldon\Core\Clock\Timestamp;
use Shieldon\Core\Inspection\Action;
use Shieldon\Core\Inspection\Reason;
use Shieldon\Core\Inspection\Verdict;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;

/**
 * One thing the firewall did to one visitor.
 *
 * Text that comes from the request is visitor-controlled: it is made valid
 * UTF-8 (invalid sequences become U+FFFD) and cut to the column sizes every store
 * shares, so any request can be logged. Session ids are never logged.
 */
final readonly class LogEntry
{
    public const MAX_DETAIL = 255;

    public const MAX_METHOD = 16;

    public const MAX_PATH = 2048;

    public const MAX_USER_AGENT = 512;

    public string $ip;

    public DateTimeImmutable $occurredAt;

    public ?string $detail;

    public string $method;

    public string $path;

    public string $userAgent;

    /**
     * @param  int|null  $id  Assigned by the repository; null before the entry is stored.
     *
     * @throws InvalidArgumentException when the IP is not valid.
     */
    public function __construct(
        string $ip,
        public Action $action,
        public ?Reason $reason,
        DateTimeImmutable $occurredAt,
        ?string $detail = null,
        string $method = 'GET',
        string $path = '/',
        string $userAgent = '',
        public ?int $id = null,
    ) {
        $this->ip = IpAddress::canonical($ip)
            ?? throw new InvalidArgumentException(sprintf('"%s" is not a valid IP address.', $ip));

        $this->occurredAt = Timestamp::truncate($occurredAt);
        $this->detail = $detail === null ? null : self::clip($detail, self::MAX_DETAIL);
        $this->method = self::clip(strtoupper($method), self::MAX_METHOD);
        $this->path = self::clip($path, self::MAX_PATH);
        $this->userAgent = self::clip($userAgent, self::MAX_USER_AGENT);
    }

    public static function fromVerdict(Visitor $visitor, Verdict $verdict, DateTimeImmutable $occurredAt): self
    {
        return new self(
            $visitor->ip,
            $verdict->action,
            $verdict->reason,
            $occurredAt,
            $verdict->detail,
            $visitor->method,
            $visitor->path,
            $visitor->userAgent,
        );
    }

    public function withId(int $id): self
    {
        return new self(
            $this->ip, $this->action, $this->reason, $this->occurredAt,
            $this->detail, $this->method, $this->path, $this->userAgent, $id,
        );
    }

    /**
     * Valid UTF-8 of at most $bytes bytes, never ending in a cut character.
     */
    private static function clip(string $text, int $bytes): string
    {
        if (preg_match('//u', $text) !== 1) {
            // ENT_SUBSTITUTE turns each invalid sequence into U+FFFD; the
            // decode undoes exactly the escaping, leaving the text otherwise
            // as it was. Unlike mb_scrub() it needs no extension.
            $text = htmlspecialchars_decode(htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'), ENT_QUOTES);
        }

        if (strlen($text) <= $bytes) {
            return $text;
        }

        $text = substr($text, 0, $bytes);

        // Drop a trailing lead byte and the continuation bytes cut from it.
        return preg_match('//u', $text) === 1
            ? $text
            : (string) preg_replace('/[\xC0-\xFF][\x80-\xBF]*$/', '', $text);
    }
}
