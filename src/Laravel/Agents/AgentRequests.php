<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Events\Dispatcher as Events;
use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\PermissionDenied;
use Shieldon\Laravel\Enums\AgentWrite;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Events\ApprovalRequested;
use Shieldon\Laravel\Storage\ApprovalStore;
use Shieldon\Laravel\Support\Options;
use Throwable;

/**
 * A write tool called through the MCP server, with the key on the
 * request: the guardrails every agent's change goes through.
 *
 * 1. The key must hold the write's permission (PanelAuth::authorize()).
 * 2. The arguments are checked, and what the write would do is worked
 *    out (AgentWrites::preview()); a hard limit refuses a ban here.
 * 3. "dry_run" stops there and says what would happen.
 * 4. A ban counts against the key's bans for the hour.
 * 5. A key whose writes need approval leaves a request on the panel's
 *    Approvals screen instead; any other key's change is made now.
 *
 * Every refusal by a hard limit, every request for approval and every
 * change goes into the audit log, with the key as the actor.
 */
final readonly class AgentRequests
{
    /** The most requests one key may have waiting at once. */
    public const MAX_WAITING = 50;

    /** The start of a key's approval lock; its row id follows. */
    public const LOCK = 'shieldon:approvals:key:';

    public const MAX_NOTE = 500;

    public function __construct(
        private AgentWrites $writes,
        private BanGuard $guard,
        private ApprovalStore $approvals,
        private PanelAuth $auth,
        private AuditTrail $audit,
        private Validation $validation,
        private Clock $clock,
        private Config $config,
        private Events $events,
        private CacheFactory $caches,
        private ExceptionHandler $exceptions,
        /** Seconds a request waits for its key's approval lock. */
        private int $wait = 5,
    ) {}

    /**
     * @param  array<array-key, mixed>  $input  The tool's arguments: the write's own, "dry_run" and "note".
     * @return array<string, mixed>
     *
     * @throws PermissionDenied when the request has no key, or the key lacks the write's permission.
     * @throws ValidationException
     * @throws AgentRefused
     */
    public function submit(AgentWrite $write, array $input, Request $request): array
    {
        $key = $this->auth->authorize($request, $write->permission())->apiKey
            ?? throw new PermissionDenied($write->permission());

        $options = $this->validation->make($input, [
            'dry_run' => ['nullable', 'boolean'],
            'note' => ['nullable', 'string', 'max:'.self::MAX_NOTE],
        ])->validate();
        $dryRun = (bool) ($options['dry_run'] ?? false);
        $note = isset($options['note']) && trim((string) $options['note']) !== '' ? trim((string) $options['note']) : null;
        $arguments = $this->writes->arguments($write, $input);

        try {
            $preview = $this->writes->preview($write, $arguments);
        } catch (BanRefused $e) {
            if ($dryRun) {
                throw $e;
            }

            $this->guard->refuse($request, (string) $arguments['ip'], $e->refusal);
        }

        if ($dryRun) {
            return [
                'dry_run' => true,
                'tool' => $write->value,
                'would' => $preview,
                'needs_approval' => $key->requiresApproval,
                ...($write === AgentWrite::BanIp ? ['bans_left_this_hour' => $this->guard->left($key)] : []),
            ];
        }

        $now = $this->clock->now()->getTimestamp();

        if (! $key->requiresApproval) {
            if ($write === AgentWrite::BanIp) {
                $this->guard->take($request, $key, (string) $arguments['ip']);
            }

            return ['status' => 'done', 'tool' => $write->value, ...$this->writes->run($write, $arguments, $request)];
        }

        $expiresAt = $now + max(1, Options::from($this->config, 'mcp')->int('approval_minutes', 1440)) * 60;

        // Counted and stored under the key's lock, so requests sent at
        // once cannot each find room and together pass MAX_WAITING.
        $approval = $this->holding($key->id, function () use ($key, $write, $arguments, $note, $request, $now, $expiresAt): Approval {
            if ($this->approvals->waiting($key->id, $now) >= self::MAX_WAITING) {
                throw new AgentRefused(sprintf('This key has %d requests waiting for approval already; wait until a person decides them.', self::MAX_WAITING), 429);
            }

            if ($write === AgentWrite::BanIp) {
                $this->guard->take($request, $key, (string) $arguments['ip']);
            }

            return $this->approvals->create($key, $write, $arguments, $note, $request->ip(), $request->userAgent(), $now, $expiresAt);
        });
        $this->audit->record($request, AuditEvent::ApprovalRequested, '#'.$approval->id, after: [
            'tool' => $write->value,
            'arguments' => $arguments,
            'note' => $note,
            'expires_at' => gmdate(DATE_ATOM, $expiresAt),
        ]);

        // Held, so someone must hear of it: SendApprovalAlert tells the
        // alert routes, and an app may listen too. The request is stored
        // whatever a listener does: told it failed, the agent would ask again.
        try {
            $this->events->dispatch(new ApprovalRequested($approval));
        } catch (Throwable $e) {
            $this->exceptions->report($e);
        }

        return [
            'status' => 'pending',
            'tool' => $write->value,
            'approval' => ['id' => $approval->id, 'expires_at' => gmdate(DATE_ATOM, $expiresAt)],
            'would' => $preview,
            'message' => 'Nothing is done yet: a person must approve this on the panel\'s Approvals screen first.',
        ];
    }

    /**
     * Run $work holding key $apiKeyId's approval lock, in the settings
     * cache store, waiting up to $wait seconds for it. A store that cannot lock
     * runs it at once.
     *
     * @param  Closure(): Approval  $work
     *
     * @throws AgentRefused when another request of the key holds the lock too long.
     */
    private function holding(int $apiKeyId, Closure $work): Approval
    {
        $name = Options::from($this->config, 'settings')->nullableString('cache_store');
        $store = $this->caches->store($name === '' ? null : $name)->getStore();

        if (! $store instanceof LockProvider) {
            return $work();
        }

        try {
            return $store->lock(self::LOCK.$apiKeyId, 10)->block($this->wait, $work);
        } catch (LockTimeoutException) {
            throw new AgentRefused('This key\'s other requests are being stored; try again in a moment.', 429);
        }
    }
}
