<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\ResetCounters;
use Shieldon\Core\Actions\UnbanIp;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Laravel\Audit\AuditedValues;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Http\Panel\Json;
use Shieldon\Laravel\Listeners\QueueEdgeSync;
use Throwable;

/**
 * What the MCP server's write tools do, in one place for the tool that
 * runs one now and the person who approves one later: the arguments
 * each takes, what it would do (a dry run, and the check made again
 * before an approved request runs), and doing it through the same Core
 * Actions as the panel, with the same audit entry.
 *
 * - ban_ip {ip, seconds?}: a new ban (BanIp), for good without seconds.
 *   An address that has a rule already is refused: lift or change it in
 *   the panel. So are the addresses BanGuard protects.
 * - unban_ip {ip, reset_counters?}: lift a ban (UnbanIp) and, unless
 *   reset_counters is false, start the filters' counts over.
 * - sync_edge {}: queue an edge firewall sync now, as the panel does.
 */
final readonly class AgentWrites
{
    public function __construct(
        private RuleRepository $rules,
        private BanGuard $guard,
        private EdgeSetup $setup,
        private AuditTrail $audit,
        private Clock $clock,
        private Validation $validation,
        private BanIp $ban,
        private UnbanIp $unban,
        private ResetCounters $reset,
        private QueueEdgeSync $queue,
        private ExceptionHandler $exceptions,
    ) {}

    /**
     * $write's arguments from what an agent sent: checked, the address
     * canonical, defaults filled in.
     *
     * @param  array<array-key, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function arguments(AgentWrite $write, array $input): array
    {
        $rules = match ($write) {
            AgentWrite::BanIp => ['ip' => ['required', 'string', 'max:64'], 'seconds' => ['nullable', 'integer', 'min:1', 'max:'.BanIp::MAX_SECONDS]],
            AgentWrite::UnbanIp => ['ip' => ['required', 'string', 'max:64'], 'reset_counters' => ['nullable', 'boolean']],
            AgentWrite::SyncEdge => [],
        };
        $valid = $this->validation->make($input, $rules)->validate();

        if ($write === AgentWrite::SyncEdge) {
            return [];
        }

        $ip = IpAddress::canonical((string) $valid['ip'])
            ?? throw ValidationException::withMessages(['ip' => sprintf('"%s" is not a valid IP address.', $valid['ip'])]);

        return $write === AgentWrite::BanIp
            ? ['ip' => $ip, 'seconds' => isset($valid['seconds']) ? (int) $valid['seconds'] : null]
            : ['ip' => $ip, 'reset_counters' => (bool) ($valid['reset_counters'] ?? true)];
    }

    /**
     * What $write would do now, without doing it.
     *
     * @param  array<string, mixed>  $arguments  From arguments().
     * @return array<string, mixed>
     *
     * @throws AgentRefused when it cannot be done now (a hard limit: BanRefused).
     */
    public function preview(AgentWrite $write, array $arguments): array
    {
        $now = $this->clock->now();

        if ($write === AgentWrite::SyncEdge) {
            try {
                $enabled = $this->setup->enabled();
                $drivers = $this->setup->drivers();
                $dryRun = $this->setup->dryRun();
            } catch (Throwable $e) {
                throw new AgentRefused('The edge firewalls are not set up right: '.EdgeSetup::describe($e), 422);
            }

            if (! $enabled) {
                throw new AgentRefused('No edge firewall is switched on.', 422);
            }

            return ['drivers' => $drivers, 'dry_run' => $dryRun];
        }

        $ip = (string) $arguments['ip'];
        $rule = $this->rules->find($ip);

        if ($write === AgentWrite::UnbanIp) {
            if ($rule === null || $rule->type === RuleType::Allow) {
                throw new AgentRefused(sprintf('%s has no ban to lift.', $ip), 404);
            }

            return ['ip' => $ip, 'ban' => Json::rule($rule, $now), 'reset_counters' => (bool) $arguments['reset_counters']];
        }

        $refusal = $this->guard->refusal($ip);

        if ($refusal !== null) {
            throw new BanRefused($refusal, $ip);
        }

        if ($rule !== null) {
            throw new AgentRefused(sprintf('%s already has a rule (%s, %s); a person can change it in the panel.', $ip, $rule->type->value, $rule->reason->value));
        }

        $seconds = is_int($arguments['seconds'] ?? null) ? $arguments['seconds'] : null;

        return [
            'ip' => $ip,
            'seconds' => $seconds,
            'expires_at' => $seconds === null ? null : Json::time($now->setTimestamp($now->getTimestamp() + $seconds)),
            'edge_sync' => $seconds === null && $this->pushesBans(),
        ];
    }

    /**
     * Whether a permanent ban goes on to the edge firewalls by itself.
     * The settings were read already: BanGuard refuses while they are
     * broken.
     */
    private function pushesBans(): bool
    {
        return $this->setup->enabled() && $this->setup->syncOnChange();
    }

    /**
     * Do $write now, as $request's actor (the key, or the person who
     * approved it: $approval names the request), and record it.
     *
     * @param  array<string, mixed>  $arguments  From arguments(), checked by preview() just before.
     * @return array<string, mixed> What was done.
     *
     * @throws AgentRefused when it cannot be done after all.
     */
    public function run(AgentWrite $write, array $arguments, Request $request, ?int $approval = null): array
    {
        $via = $approval === null ? [] : ['approval' => $approval];

        if ($write === AgentWrite::SyncEdge) {
            try {
                $queued = $this->queue->queue(0);
            } catch (Throwable $e) {
                $this->exceptions->report($e);

                throw new AgentRefused('The sync could not be queued: '.EdgeSetup::describe($e), 500);
            }

            $result = ['queued' => $queued, 'dry_run' => $this->setup->dryRun()];
            $this->audit->record($request, AuditEvent::EdgeSync, after: [...$result, ...$via]);

            return $result;
        }

        $ip = (string) $arguments['ip'];

        if ($write === AgentWrite::BanIp) {
            $rule = ($this->ban)($ip, is_int($arguments['seconds'] ?? null) ? $arguments['seconds'] : null);
            $this->audit->record($request, AuditEvent::RuleCreated, $ip, after: [...AuditedValues::rule($rule), ...$via]);

            return ['rule' => Json::rule($rule, $this->clock->now())];
        }

        $lifted = ($this->unban)($ip) ?? throw new AgentRefused(sprintf('%s has no ban to lift.', $ip), 404);
        $reset = (bool) $arguments['reset_counters'];

        if ($reset) {
            ($this->reset)($ip);
        }

        $this->audit->record($request, AuditEvent::RuleDeleted, $ip, AuditedValues::rule($lifted), ['reset_counters' => $reset, ...$via]);

        return ['lifted' => Json::rule($lifted, $this->clock->now()), 'reset_counters' => $reset];
    }
}
