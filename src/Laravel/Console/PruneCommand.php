<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Contracts\Config\Repository as Config;
use InvalidArgumentException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\CounterStore;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Storage\Pdo\PdoCounterStore;
use Shieldon\Laravel\Shieldon;
use Shieldon\Laravel\Storage\ApprovalStore;
use Shieldon\Laravel\Storage\AuditStore;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * Schedule it in routes/console.php, on one server when there are several:
 *
 *     Schedule::command('shieldon:prune')->daily()->onOneServer();
 */
final class PruneCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:prune
        {--log-days= : Days of logs to keep, instead of shieldon.logs.retention_days}
        {--audit-days= : Days of the audit log to keep, instead of shieldon.audit.retention_days}';

    /** @var string */
    protected $description = 'Delete expired rules, old log entries, old audit log entries and old requests for approval (schedule it daily)';

    /** @var string */
    protected $help = <<<'HELP'
        Schedule it in routes/console.php. The rules, logs and audit log are in the database, so with
        several servers run it on one of them only (see docs/3.x/several-servers.md):

            Schedule::command('shieldon:prune')->daily()->onOneServer();
        HELP;

    public function handle(Shieldon $shieldon, Settings $settings, CounterStore $counters, AuditStore $audit, ApprovalStore $approvals, Config $config, Clock $clock): int
    {
        $option = $this->option('log-days');
        $auditOption = $this->option('audit-days');

        foreach (['--log-days' => $option, '--audit-days' => $auditOption] as $name => $value) {
            if ($value !== null && (! is_string($value) || preg_match('/^[1-9]\d{0,5}\z/', $value) !== 1)) {
                $this->components->error($name.' must be a whole number of at least 1.');

                return self::FAILURE;
            }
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

        $audited = $this->pruneAudit($audit, $config, $auditOption === null ? null : (int) $auditOption, $clock);
        $approved = $this->pruneApprovals($approvals, $config, $clock);

        return $audited === self::SUCCESS && $approved === self::SUCCESS ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The agents' requests for approval decided or expired more than
     * shieldon.mcp.approval_retention_days ago: the audit log keeps the
     * decisions.
     */
    private function pruneApprovals(ApprovalStore $approvals, Config $config, Clock $clock): int
    {
        try {
            $days = Options::from($config, 'mcp')->int('approval_retention_days', 30);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($days < 1) {
            $this->components->error('shieldon.mcp.approval_retention_days must be at least 1.');

            return self::FAILURE;
        }

        try {
            $deleted = $approvals->prune($clock->now()->getTimestamp() - $days * 86400);
        } catch (Throwable $e) {
            $this->components->error('The requests for approval could not be pruned: '.$e->getMessage().' Run "php artisan migrate" if their table is missing.');

            return self::FAILURE;
        }

        $this->components->info(sprintf('Deleted %d %s for approval decided or expired more than %d %s ago.', $deleted, $deleted === 1 ? 'request' : 'requests', $days, $days === 1 ? 'day' : 'days'));

        return self::SUCCESS;
    }

    /**
     * The audit log is the panel's (AuditStore), not Core's, so it is
     * pruned here rather than by Shieldon::prune().
     */
    private function pruneAudit(AuditStore $audit, Config $config, ?int $option, Clock $clock): int
    {
        try {
            $days = $option ?? Options::from($config, 'audit')->nullableInt('retention_days', 365);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        if ($days === null) {
            return self::SUCCESS;
        }

        if ($days < 1) {
            $this->components->error('shieldon.audit.retention_days must be at least 1, or null to keep the audit log.');

            return self::FAILURE;
        }

        try {
            $deleted = $audit->prune($clock->now()->getTimestamp() - $days * 86400);
        } catch (Throwable $e) {
            $this->components->error('The audit log could not be pruned: '.$e->getMessage().' Run "php artisan migrate" if its table is missing.');

            return self::FAILURE;
        }

        $this->components->info(sprintf('Deleted %d audit log %s older than %d %s.', $deleted, $deleted === 1 ? 'entry' : 'entries', $days, $days === 1 ? 'day' : 'days'));

        return self::SUCCESS;
    }
}
