<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\AccessResource;
use Shieldon\Laravel\Agents\McpEndpoint;
use Shieldon\Laravel\Audit\AuditedValues;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\Account;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKey;
use Shieldon\Laravel\Auth\ApiKeyException;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Auth\PermissionDenied;
use Shieldon\Laravel\Enums\AuditEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * shieldon.panel.api.api-keys.*: the REST API's keys.
 *
 * Every key is listed (api_keys:view), never with its secret. A new key
 * (api_keys:create, in sudo mode) holds scopes the person making it
 * holds, read only unless more are ticked; its token is in the answer
 * once and never again. Any key can be revoked at once (api_keys:delete).
 * Making and revoking go into the audit log.
 */
final readonly class ApiKeyController
{
    public function __construct(
        private ApiKeys $keys,
        private Accounts $accounts,
        private PanelAuth $auth,
        private Validation $validation,
        private AuditTrail $audit,
        private Clock $clock,
        private McpEndpoint $mcp,
    ) {}

    /**
     * GET api-keys: the keys, the scopes the signed-in account may give
     * one, as rows of the matrix, the limits on expiry and rate, and how
     * to connect an AI agent to the MCP server: its URL, whether it is
     * there and its tools with their scopes.
     */
    public function index(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $grantable = $this->keys->grantable($account);
        $matrix = [];

        foreach (AccessResource::cases() as $resource) {
            $actions = [];

            foreach ($resource->actions() as $action) {
                if ($grantable->allows($resource, $action)) {
                    $actions[] = $action->value;
                }
            }

            if ($actions !== []) {
                $matrix[] = ['resource' => $resource->value, 'actions' => $actions, 'owner_only' => false];
            }
        }

        $owners = [];

        foreach ($this->accounts->all() as $known) {
            $owners[$known->id] = $known;
        }

        return new JsonResponse([
            'data' => array_map(fn (ApiKey $key): array => $this->json($key, $owners[$key->userId] ?? null), $this->keys->all()),
            'matrix' => $matrix,
            'limits' => [
                'default_days' => $this->keys->defaultDays(),
                'max_days' => $this->keys->maxDays(),
                'never' => $this->keys->mayNeverExpire($account),
                'default_rate_limit' => $this->keys->defaultRateLimit(),
                'max_rate_limit' => $this->keys->maxRateLimit(),
                'max_allowed_ips' => ApiKeys::MAX_ALLOWED_IPS,
                'default_bans_per_hour' => $this->keys->defaultBansPerHour(),
                'max_bans_per_hour' => ApiKeys::MAX_BANS_PER_HOUR,
            ],
            'mcp' => $this->mcp->toArray(),
        ]);
    }

    /**
     * POST api-keys {name, scopes, expires_in_days, never_expires?,
     * allowed_ips?, rate_limit?, requires_approval?, bans_per_hour?}: the
     * key and its token, shown once.
     */
    public function store(Request $request): JsonResponse
    {
        $account = $this->account($request);
        $input = $this->validation->make($request->all(), [
            'name' => ['required', 'string', 'max:'.ApiKeys::MAX_NAME],
            'scopes' => ['required', 'array'],
            'scopes.*' => ['string'],
            'never_expires' => ['nullable', 'boolean'],
            'expires_in_days' => ['nullable', 'integer'],
            'allowed_ips' => ['nullable', 'array'],
            'allowed_ips.*' => ['nullable', 'string', 'max:64'],
            'rate_limit' => ['nullable', 'integer'],
            'requires_approval' => ['nullable', 'boolean'],
            'bans_per_hour' => ['nullable', 'integer'],
        ])->validate();

        try {
            $scopes = Permissions::of((array) $input['scopes']);
            [$key, $token] = $this->keys->create(
                $account,
                (string) $input['name'],
                $scopes,
                (bool) ($input['never_expires'] ?? false) ? null : (int) ($input['expires_in_days'] ?? $this->keys->defaultDays()),
                (array) ($input['allowed_ips'] ?? []),
                isset($input['rate_limit']) ? (int) $input['rate_limit'] : null,
                (bool) ($input['requires_approval'] ?? false),
                isset($input['bans_per_hour']) ? (int) $input['bans_per_hour'] : null,
            );
        } catch (ApiKeyException $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['scopes' => $e->getMessage()]);
        }

        $this->audit->record($request, AuditEvent::ApiKeyCreated, $key->prefix(), after: AuditedValues::apiKey($key));

        return new JsonResponse(['data' => $this->json($key, $account), 'token' => $token], 201);
    }

    /**
     * DELETE api-keys/{id}: revoke a key; it stops working at once.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $key = $this->keys->find((int) $id) ?? throw new NotFoundHttpException;
        $this->keys->revoke($key);
        $this->audit->record($request, AuditEvent::ApiKeyRevoked, $key->prefix(), AuditedValues::apiKey($key));

        return new JsonResponse(null, 204);
    }

    /**
     * @return array<string, mixed>
     */
    private function json(ApiKey $key, ?Account $account): array
    {
        return [
            'id' => $key->id,
            'prefix' => $key->prefix(),
            'name' => $key->name,
            'account' => $account === null ? null : ['id' => $account->id, 'username' => $account->username, 'name' => $account->name],
            'scopes' => $key->scopes->toArray(),
            // What it may do today: its scopes cut to its account's permissions.
            'permissions' => $this->keys->effective($key, $account)->toArray(),
            'allowed_ips' => $key->allowedIps,
            'rate_limit' => $key->rateLimit,
            'requires_approval' => $key->requiresApproval,
            'bans_per_hour' => $key->bansPerHour,
            'expires_at' => Json::timestamp($key->expiresAt),
            'expired' => $key->expired($this->clock->now()->getTimestamp()),
            'last_used_at' => Json::timestamp($key->lastUsedAt),
            'last_used_ip' => $key->lastUsedIp,
            'created_at' => Json::timestamp($key->createdAt),
        ];
    }

    private function account(Request $request): Account
    {
        // RequireAccounts keeps these routes to the panel's own accounts.
        $actor = $this->auth->actor($request);

        if ($actor?->account === null) {
            throw new PermissionDenied('api_keys:view');
        }

        return $actor->account;
    }
}
