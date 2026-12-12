<?php

declare(strict_types=1);

namespace Shieldon\Core\Pipeline;

use InvalidArgumentException;

/**
 * An order of the pipeline the order judge refuses: it holds at least one
 * error. $findings has every finding, the warnings too.
 */
final class PipelineRefused extends InvalidArgumentException
{
    /**
     * @param  list<OrderFinding>  $findings
     */
    public function __construct(public readonly array $findings)
    {
        $problems = array_map(
            static fn (OrderFinding $finding): string => $finding->problem->value.($finding->stage === null ? '' : ' ('.$finding->stage.')'),
            array_values(array_filter($findings, static fn (OrderFinding $finding): bool => $finding->isError())),
        );

        parent::__construct('This order of the pipeline is refused: '.implode(', ', $problems).'.');
    }
}
