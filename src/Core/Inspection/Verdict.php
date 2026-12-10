<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

/**
 * The outcome of an inspection.
 *
 * `detail` is a short, human-readable note for logs (the matched pattern,
 * the bot name). `context` carries machine-readable facts a responder may
 * use, such as `retry_after` (seconds) or a queue `position`. Neither is
 * meant to be shown to visitors as is.
 */
final readonly class Verdict
{
    /**
     * @param  array<string, int|string>  $context
     */
    private function __construct(
        public Action $action,
        public ?Reason $reason = null,
        public ?string $detail = null,
        public array $context = [],
    ) {}

    public static function allow(?Reason $reason = null, ?string $detail = null): self
    {
        return new self(Action::Allow, $reason, $detail);
    }

    /**
     * @param  array<string, int|string>  $context
     */
    public static function deny(Reason $reason, ?string $detail = null, array $context = []): self
    {
        return new self(Action::Deny, $reason, $detail, $context);
    }

    /**
     * @param  array<string, int|string>  $context
     */
    public static function challenge(Reason $reason, ?string $detail = null, array $context = []): self
    {
        return new self(Action::Challenge, $reason, $detail, $context);
    }

    /**
     * @param  array<string, int|string>  $context
     */
    public static function queue(Reason $reason = Reason::OnlineLimitReached, array $context = []): self
    {
        return new self(Action::Queue, $reason, null, $context);
    }

    public function isAllowed(): bool
    {
        return $this->action === Action::Allow;
    }
}
