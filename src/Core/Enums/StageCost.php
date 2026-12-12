<?php

declare(strict_types=1);

namespace Shieldon\Core\Enums;

/**
 * What running a stage costs on each request it sees, from cheapest to
 * dearest. The order judge (OrderJudge) and the panel's dry run
 * (PipelineTrial) read it.
 */
enum StageCost: string
{
    /**
     * Reads the request only, in memory, and keeps nothing: no store, no
     * network. Such a stage has no side effect, so a dry run may run it.
     */
    case Memory = 'memory';

    /** One lookup in the database per request (RuleListRule). */
    case Database = 'database';

    /** Writes to the counter store per request (the filters). */
    case Counters = 'counters';

    /** May make DNS lookups, which can block for the resolver's timeout. */
    case Dns = 'dns';

    /**
     * How dear it is next to the others: a stage with a higher rank
     * placed before a cheaper one that could have decided first costs
     * for nothing.
     */
    public function rank(): int
    {
        return match ($this) {
            self::Memory => 0,
            self::Database => 1,
            self::Counters => 2,
            self::Dns => 3,
        };
    }
}
