<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use DateTimeZone;
use Illuminate\Console\Command;
use InvalidArgumentException;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Http\Panel\RuleController;
use Shieldon\Laravel\Shieldon;

final class BanCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:ban
        {ip : The IP address to ban}
        {--seconds= : Ban for this many seconds instead of for good}';

    /** @var string */
    protected $description = 'Ban an IP address: the firewall refuses it, and a CAPTCHA cannot lift the ban';

    /**
     * The ban goes into the audit log, by "artisan shieldon:ban".
     */
    public function handle(Shieldon $shieldon, AuditTrail $audit): int
    {
        $seconds = $this->option('seconds');

        if ($seconds !== null && (! is_string($seconds) || preg_match('/^\d{1,10}\z/', $seconds) !== 1)) {
            $this->components->error('--seconds must be a whole number of seconds.');

            return self::FAILURE;
        }

        $ip = $this->argument('ip');

        try {
            $before = $shieldon->rule(is_string($ip) ? $ip : '');
            $rule = $shieldon->ban(is_string($ip) ? $ip : '', $seconds === null ? null : (int) $seconds);
        } catch (InvalidArgumentException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $audit->console(
            'shieldon:ban',
            $before === null ? AuditEvent::RuleCreated : AuditEvent::RuleUpdated,
            $rule->ip,
            $before === null ? null : RuleController::audited($before),
            RuleController::audited($rule),
        );

        $this->components->info($rule->expiresAt === null
            ? sprintf('%s is banned for good.', $rule->ip)
            : sprintf('%s is banned until %s.', $rule->ip, $rule->expiresAt->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s T')));

        return self::SUCCESS;
    }
}
