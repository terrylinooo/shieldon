<?php

declare(strict_types=1);

namespace Shieldon\Core\Actions;

use InvalidArgumentException;
use Shieldon\Core\Pipeline\OrderFinding;
use Shieldon\Core\Pipeline\OrderJudge;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Pipeline\PipelineRefused;

/**
 * An administrator puts the stages of the pipeline in another order or
 * switches some on or off (the panel's Rule components page).
 *
 * The new layout is judged first (OrderJudge): an order with an error is
 * refused and nothing is stored. Otherwise only what differs from the
 * configuration is stored, through UpdateSettings (PipelineLayout::
 * toSettings(): the order when it moved, the stages switched on or off
 * against the configuration), so every server reads it from the next
 * request on and the configuration still decides everything else.
 */
final readonly class ArrangePipeline
{
    public function __construct(
        private UpdateSettings $settings,
        private OrderJudge $judge = new OrderJudge,
    ) {}

    /**
     * @param  list<mixed>  $order  Every stage id, once, in the new order.
     * @param  list<mixed>  $disabled  The ids of the stages to switch off.
     * @param  bool  $temporaryBans  Whether temporary bans are on (for OrderProblem::StoredRulesOff).
     * @return array{PipelineLayout, list<OrderFinding>} The layout now in force, and the judge's warnings.
     *
     * @throws PipelineRefused when the judge finds an error.
     * @throws InvalidArgumentException when the order does not name every stage once, or a setting cannot be stored.
     */
    public function __invoke(PipelineLayout $current, array $order, array $disabled, bool $temporaryBans = false): array
    {
        $next = $current->rearranged($order, $disabled);
        $findings = $this->judge->judge($next, $temporaryBans);

        foreach ($findings as $finding) {
            if ($finding->isError()) {
                throw new PipelineRefused($findings);
            }
        }

        $settings = $next->toSettings();
        ($this->settings)($settings['values'], $settings['forget']);

        return [$next, $findings];
    }
}
