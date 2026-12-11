<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule as Valid;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Laravel\Agents\AgentRefused;
use Shieldon\Laravel\Agents\AgentWrites;
use Shieldon\Laravel\Agents\Approval;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\PanelActor;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Enums\ApprovalStatus;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Storage\ApprovalStore;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * shieldon.panel.api.approvals.*: what AI agents asked to change through
 * the MCP server with a key whose writes need a person's approval.
 *
 * Listing them takes approvals:view. Approving or rejecting one takes
 * approvals:update, and approving one also the permission the change
 * needs (rules:create for a ban, ...): approving does it, so no one
 * approves what they could not do themselves.
 *
 * Before an approved request runs, it is checked again: the key that
 * asked must still exist, not have expired, and hold the permission, and the change must
 * still be possible (the hard limits on bans included). If not, the
 * request fails and nothing is done. A request is decided once, and one
 * past its expiry cannot be. Every decision goes into the audit log.
 */
final readonly class ApprovalController
{
    public const MAX_PER_PAGE = 100;

    public function __construct(
        private ApprovalStore $approvals,
        private AgentWrites $writes,
        private ApiKeys $keys,
        private Accounts $accounts,
        private PanelAuth $auth,
        private AuditTrail $audit,
        private Clock $clock,
        private ExceptionHandler $exceptions,
    ) {}

    /**
     * GET approvals?status=pending|all&page=&per_page=: those still
     * waiting (the default) or every one, newest first, with how many
     * wait.
     */
    public function index(Request $request, Validation $validation): JsonResponse
    {
        $input = $validation->make($request->query(), [
            'status' => ['nullable', Valid::in(['pending', 'all'])],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ])->validate();

        $pending = ($input['status'] ?? 'pending') === 'pending';
        $page = (int) ($input['page'] ?? 1);
        $perPage = (int) ($input['per_page'] ?? 25);
        $now = $this->now();
        $actor = $this->auth->actor($request);

        return new JsonResponse([
            'data' => array_map(fn (Approval $approval): array => $this->json($approval, $actor), $this->approvals->list($pending, $now, $perPage, ($page - 1) * $perPage)),
            'meta' => [...Json::paging($this->approvals->count($pending, $now), $page, $perPage), 'waiting' => $this->approvals->count(true, $now)],
        ]);
    }

    /**
     * POST approvals/{id}/approve: do what the agent asked, now.
     */
    public function approve(Request $request, string $id): JsonResponse
    {
        $approval = $this->find($id);
        $actor = $this->auth->authorize($request, $approval->write->permission());

        if (! $this->claim($request, $approval, ApprovalStatus::Approved)) {
            return $this->decided();
        }

        $summary = ['tool' => $approval->write->value, 'arguments' => $approval->arguments, 'key' => ApiKeys::PREFIX.$approval->keyId];

        try {
            $this->checkKey($approval);
            $this->writes->preview($approval->write, $approval->arguments);
            $result = $this->writes->run($approval->write, $approval->arguments, $request, $approval->id);
        } catch (AgentRefused $e) {
            return $this->failed($request, $approval, $actor, $summary, $e->getMessage());
        } catch (Throwable $e) {
            // Claimed already: mark it failed rather than leave it
            // approved with nothing done, and keep the details in the log.
            $this->exceptions->report($e);

            return $this->failed($request, $approval, $actor, $summary, 'it failed on the server; the application log has the details.');
        }

        $this->approvals->finish($approval->id, ApprovalStatus::Approved, $result);
        $this->audit->record($request, AuditEvent::ApprovalApproved, '#'.$approval->id, after: $summary);

        return new JsonResponse(['data' => $this->json($this->fresh($approval), $actor)]);
    }

    /**
     * POST approvals/{id}/reject: nothing is done.
     */
    public function reject(Request $request, string $id): JsonResponse
    {
        $approval = $this->find($id);

        if (! $this->claim($request, $approval, ApprovalStatus::Rejected)) {
            return $this->decided();
        }

        $this->audit->record($request, AuditEvent::ApprovalRejected, '#'.$approval->id, after: [
            'tool' => $approval->write->value,
            'arguments' => $approval->arguments,
            'key' => ApiKeys::PREFIX.$approval->keyId,
        ]);

        return new JsonResponse(['data' => $this->json($this->fresh($approval), $this->auth->actor($request))]);
    }

    /**
     * An approved request that could not be made: failed, nothing done.
     *
     * @param  array<string, mixed>  $summary
     */
    private function failed(Request $request, Approval $approval, PanelActor $actor, array $summary, string $error): JsonResponse
    {
        $this->approvals->finish($approval->id, ApprovalStatus::Failed, ['error' => $error]);
        $this->audit->record($request, AuditEvent::ApprovalFailed, '#'.$approval->id, after: [...$summary, 'error' => $error]);

        return new JsonResponse([
            'message' => 'Nothing was done: '.$error,
            'data' => $this->json($this->fresh($approval), $actor),
        ], 422);
    }

    /**
     * The key that asked must still exist, be the same key, not have
     * expired, and hold the permission today.
     *
     * @throws AgentRefused
     */
    private function checkKey(Approval $approval): void
    {
        $key = $this->keys->find($approval->apiKeyId);

        if ($key === null || $key->keyId !== $approval->keyId) {
            throw new AgentRefused('the key that asked for it has been revoked.', 422);
        }

        if ($key->expired($this->now())) {
            throw new AgentRefused('the key that asked for it has expired.', 422);
        }

        $account = $this->accounts->find($key->userId);

        if (! $this->keys->effective($key, $account)->has($approval->write->permission())) {
            throw new AgentRefused(sprintf('the key that asked for it no longer holds %s.', $approval->write->permission()), 422);
        }
    }

    private function claim(Request $request, Approval $approval, ApprovalStatus $status): bool
    {
        return $this->approvals->decide($approval->id, $status, $this->audit->actor($request), $this->now());
    }

    private function decided(): JsonResponse
    {
        return new JsonResponse(['message' => 'This request was decided already, or it has expired.'], 409);
    }

    private function find(string $id): Approval
    {
        return $this->approvals->find((int) $id) ?? throw new NotFoundHttpException;
    }

    private function fresh(Approval $approval): Approval
    {
        return $this->approvals->find($approval->id) ?? $approval;
    }

    /**
     * @return array<string, mixed>
     */
    private function json(Approval $approval, ?PanelActor $actor): array
    {
        $state = $approval->state($this->now());

        return [
            'id' => $approval->id,
            'tool' => $approval->write->value,
            'permission' => $approval->write->permission(),
            'arguments' => (object) $approval->arguments,
            'note' => $approval->note,
            'status' => $state->value,
            'result' => $approval->result === null ? null : (object) $approval->result,
            'key' => ['prefix' => ApiKeys::PREFIX.$approval->keyId, 'name' => $approval->keyName, 'account_id' => $approval->userId],
            'ip' => $approval->ip,
            'user_agent' => $approval->userAgent,
            'decided_by' => $approval->decidedByName,
            'decided_at' => Json::timestamp($approval->decidedAt),
            'expires_at' => Json::timestamp($approval->expiresAt),
            'created_at' => Json::timestamp($approval->createdAt),
            // Whether the person reading may approve it: the panel shows the buttons only then.
            'can_approve' => $state === ApprovalStatus::Pending && $actor !== null && $actor->can('approvals:update') && $actor->can($approval->write->permission()),
        ];
    }

    private function now(): int
    {
        return $this->clock->now()->getTimestamp();
    }
}
