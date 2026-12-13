<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

use LogicException;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;

/**
 * The outcome of an inspection.
 *
 * `detail` is a short, human-readable note for logs (the matched pattern,
 * the bot name). `context` carries machine-readable facts a responder may
 * use, such as `retry_after` (seconds) or a queue `position`. Neither is
 * meant to be shown to visitors as is: responders show only
 * visibleContext(). `ban` is the ban a deny asks the Firewall to store
 * (BanRequest), or null. `undecided` marks the allow of a pipeline no
 * stage returned a verdict to (undecided()), as opposed to a stage's own
 * allow, with or without a reason.
 */
final readonly class Verdict
{
    /**
     * The context keys a visitor may see: `retry_after` (seconds until the
     * block ends) and `position` (place in the queue). Every other key, such
     * as RuleListRule::STORED_RULE or a filter's `limit`, stays internal.
     */
    public const VISIBLE_CONTEXT = ['retry_after', 'position'];

    /**
     * @param  array<string, int|string>  $context
     */
    private function __construct(
        public Action $action,
        public ?Reason $reason = null,
        public ?string $detail = null,
        public array $context = [],
        public ?BanRequest $ban = null,
        public bool $undecided = false,
    ) {
        if ($ban !== null && $action !== Action::Deny) {
            throw new LogicException(sprintf('Only a deny verdict asks for a ban, not %s.', $action->value));
        }
    }

    /**
     * The allow of a pipeline every stage passed: no stage decided, so a
     * stage looking again later (Firewall::inspectWith()) may.
     */
    public static function undecided(): self
    {
        return new self(Action::Allow, undecided: true);
    }

    public static function allow(?Reason $reason = null, ?string $detail = null): self
    {
        return new self(Action::Allow, $reason, $detail);
    }

    /**
     * @param  array<string, int|string>  $context
     * @param  BanRequest|null  $ban  The ban the Firewall should store for the visitor (RequestedBans), if any.
     */
    public static function deny(Reason $reason, ?string $detail = null, array $context = [], ?BanRequest $ban = null): self
    {
        return new self(Action::Deny, $reason, $detail, $context, $ban);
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

    /**
     * This verdict with $context merged over its own.
     *
     * @param  array<string, int|string>  $context
     */
    public function withContext(array $context): self
    {
        return new self($this->action, $this->reason, $this->detail, $context + $this->context, $this->ban, $this->undecided);
    }

    /**
     * The part of the context a responder may show to the visitor.
     *
     * @return array<string, int|string>
     */
    public function visibleContext(): array
    {
        return array_intersect_key($this->context, array_flip(self::VISIBLE_CONTEXT));
    }

    public function isAllowed(): bool
    {
        return $this->action === Action::Allow;
    }
}
