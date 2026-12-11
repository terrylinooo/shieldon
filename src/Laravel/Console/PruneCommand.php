<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Laravel\Shieldon;

/**
 * Schedule it in routes/console.php, on one server when there are several:
 *
 *     Schedule::command('shieldon:prune')->daily()->onOneServer();
 */
final class PruneCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:prune
        {--log-days= : Days of logs to keep, instead of shieldon.logs.retention_days}';

    /** @var string */
    protected $description = 'Delete expired rules and old log entries (schedule it daily)';

    /** @var string */
    protected $help = <<<'HELP'
        Schedule it in routes/console.php. The rules and logs are in the database, so with
        several servers run it on one of them only (see docs/3.x/SCALING.md):

            Schedule::command('shieldon:prune')->daily()->onOneServer();
        HELP;

    public function handle(Shieldon $shieldon, Settings $settings, CounterStore $counters): int
    {
        $option = $this->option('log-days');

        if ($option !== null && (! is_string($option) || preg_match('/^[1-9]\d{0,5}\z/', $option) !== 1)) {
            $this->components->error('--log-days must be a whole number of at least 1.');

            return self::FAILURE;
        }

        $days = $option === null ? $settings->nullableInt('logs.retention_days', 30) : (int) $option;

        try {
            $pruned = $shieldon->prune($days);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Deleted %d expired %s and %d log %s%s.',
            $pruned->rules, $pruned->rules === 1 ? 'rule' : 'rules',
            $pruned->logs, $pruned->logs === 1 ? 'entry' : 'entries',
            $days === null ? '' : sprintf(' older than %d %s', $days, $days === 1 ? 'day' : 'days'),
        ));

        // The cache stores expire counters on their own; a database store
        // keeps its expired rows until they are deleted.
        if ($counters instanceof PdoCounterStore) {
            $this->components->info(sprintf('Deleted %d expired counter rows.', $counters->prune()));
        }

        return self::SUCCESS;
    }
}
