<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use Illuminate\Console\Command;
use Shieldon\Laravel\Enums\HealthStatus;
use Shieldon\Laravel\System\Doctor;

/**
 * Prints the doctor's checks (Doctor, which the panel's System page runs
 * too): the tables, the settings, the stages, the counter store, the
 * CAPTCHA driver, alerts, the edge firewalls and the panel. Fails when
 * any check fails.
 */
final class DoctorCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:doctor
        {--edge : Also ask each edge firewall for its list, to check that it answers and the credentials may read it}';

    /** @var string */
    protected $description = 'Check that the Shieldon tables, settings, stages, counters, CAPTCHA, alerts, edge firewalls and panel work';

    /**
     * Days after which the edge ranges in use are called old.
     */
    public const RANGES_MAX_AGE_DAYS = Doctor::RANGES_MAX_AGE_DAYS;

    public function handle(Doctor $doctor): int
    {
        $report = $doctor->run((bool) $this->option('edge'));

        foreach ($report->checks() as $check) {
            $color = match ($check->status) {
                HealthStatus::Ok => 'green',
                HealthStatus::Warn, HealthStatus::Skip => 'yellow',
                HealthStatus::Fail => 'red',
            };

            $this->components->twoColumnDetail(
                $check->label === '' ? '  '.$check->detail : sprintf('%s <fg=gray>%s</>', $check->label, $check->detail),
                sprintf('<fg=%s;options=bold>%s</>', $color, $check->status->label()),
            );
        }

        $this->newLine();

        if ($report->failed()) {
            $this->components->error('Shieldon is not ready. Fix the failures above.');

            return self::FAILURE;
        }

        $this->components->info('Shieldon is ready.');

        return self::SUCCESS;
    }
}
