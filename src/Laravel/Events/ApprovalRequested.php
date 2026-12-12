<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Events;

use Shieldon\Laravel\Agents\Approval;

/**
 * An API key whose writes need a person's approval asked for one through
 * the MCP server; the request is stored and waits on the Approvals page.
 * Dispatched through Laravel's event dispatcher once it is stored and
 * audited. SendApprovalAlert tells the alert routes; listen for it to
 * tell anyone else. What a listener throws is reported, not passed to the
 * agent: the request is stored either way.
 */
final readonly class ApprovalRequested
{
    public function __construct(
        public Approval $approval,
    ) {}
}
