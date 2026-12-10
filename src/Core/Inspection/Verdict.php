<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

/**
 * The outcome of an inspection.
 */
final readonly class Verdict
{
    private function __construct(
        public Action $action,
        public ?Reason $reason = null,
        public ?string $detail = null,
    ) {}

    public static function allow(?Reason $reason = null): self
    {
        return new self(Action::Allow, $reason);
    }

    public static function deny(Reason $reason, ?string $detail = null): self
    {
        return new self(Action::Deny, $reason, $detail);
    }

    public static function challenge(Reason $reason, ?string $detail = null): self
    {
        return new self(Action::Challenge, $reason, $detail);
    }

    public static function queue(Reason $reason = Reason::OnlineLimitReached): self
    {
        return new self(Action::Queue, $reason);
    }

    public function isAllowed(): bool
    {
        return $this->action === Action::Allow;
    }
}
