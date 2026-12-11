<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use InvalidArgumentException;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Http\Panel\RuleController;
use Shieldon\Laravel\Shieldon;

final class UnbanCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:unban
        {ip : The IP address to unban}
        {--keep-counters : Keep what the filters counted, so a client still over a limit stays challenged}';

    /** @var string */
    protected $description = 'Lift the ban of an IP address and start its filter counts over';

    /**
     * A ban lifted goes into the audit log, by "artisan shieldon:unban".
     */
    public function handle(Shieldon $shieldon, AuditTrail $audit): int
    {
        $ip = $this->argument('ip');
        $ip = is_string($ip) ? $ip : '';

        try {
            $ban = $shieldon->unban($ip, ! $this->option('keep-counters'));
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $counters = $this->option('keep-counters') ? '' : ' Its filter counts start over.';

        if ($ban !== null) {
            $audit->console('shieldon:unban', AuditEvent::RuleDeleted, $ban->ip, RuleController::audited($ban), ['reset_counters' => ! $this->option('keep-counters')]);
        }

        $this->components->info($ban === null
            ? sprintf('%s was not banned.%s', $ip, $counters)
            : sprintf('The ban of %s is lifted.%s', $ban->ip, $counters));

        return self::SUCCESS;
    }
}
