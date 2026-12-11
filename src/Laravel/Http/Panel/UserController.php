<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule as Valid;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Shieldon\Core\Access\Permissions;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Enums\AccessResource;
use Shieldon\Core\Enums\Role;
use Shieldon\Laravel\Audit\AuditedValues;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\Account;
use Shieldon\Laravel\Auth\AccountException;
use Shieldon\Laravel\Auth\Accounts;
use Shieldon\Laravel\Auth\ApiKey;
use Shieldon\Laravel\Auth\TwoFactor;
use Shieldon\Laravel\Auth\TwoFactorPolicy;
use Shieldon\Laravel\Enums\AuditEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * shieldon.panel.api.users.*: the panel's accounts, which only Owners
 * manage (users:*). Every change needs a recent confirmation (sudo mode);
 * the last Owner cannot be demoted or deleted. The audit log records each
 * change, with the name, role and permissions before and after.
 */
final readonly class UserController
{
    public function __construct(
        private Accounts $accounts,
        private TwoFactor $twoFactor,
        private TwoFactorPolicy $policy,
        private Validation $validation,
        private Clock $clock,
        private AuditTrail $audit,
    ) {}

    /**
     * GET users: the accounts, the matrix with each role's preset, and the
     * two-factor policy.
     */
    public function index(): JsonResponse
    {
        $matrix = [];

        foreach (AccessResource::cases() as $resource) {
            $matrix[] = [
                'resource' => $resource->value,
                'actions' => array_map(static fn ($action): string => $action->value, $resource->actions()),
                'owner_only' => $resource === AccessResource::Users,
            ];
        }

        $presets = [];

        foreach (Role::cases() as $role) {
            $presets[$role->value] = $role->grant()->toArray();
        }

        return new JsonResponse([
            'data' => array_map(Json::account(...), $this->accounts->all()),
            'matrix' => $matrix,
            'roles' => $presets,
            'policy' => ['roles' => $this->policyRoles()],
        ]);
    }

    /**
     * POST users {username, name, password, role, permissions?}
     */
    public function store(Request $request): JsonResponse
    {
        $input = $this->validation->make($request->all(), [
            'username' => ['required', 'string', 'max:64'],
            'name' => ['nullable', 'string'],
            'password' => ['required', 'string'],
            ...$this->accessRules(),
        ])->validate();

        $account = $this->guard(fn (): Account => $this->accounts->create(
            (string) $input['username'],
            (string) ($input['name'] ?? ''),
            (string) $input['password'],
            Role::from((string) $input['role']),
            $this->permissions($input),
        ));
        $this->audit->record($request, AuditEvent::UserCreated, $account->username, after: AuditedValues::account($account));

        return new JsonResponse(['data' => Json::account($account)], 201);
    }

    /**
     * PUT users/{id} {name, role, permissions?}
     */
    public function update(Request $request, string $id): JsonResponse
    {
        $account = $this->find($id);
        $input = $this->validation->make($request->all(), [
            'name' => ['nullable', 'string'],
            ...$this->accessRules(),
        ])->validate();

        $updated = $this->guard(fn (): Account => $this->accounts->update(
            $account,
            (string) ($input['name'] ?? ''),
            Role::from((string) $input['role']),
            $this->permissions($input),
        ));
        $before = AuditedValues::account($account);
        $after = AuditedValues::account($updated);

        // Saved without a change: nothing for the log.
        if ($before !== $after) {
            $this->audit->record($request, AuditEvent::UserUpdated, $updated->username, $before, $after);
        }

        return new JsonResponse(['data' => Json::account($updated)]);
    }

    /**
     * PUT users/{id}/password {password}: the account's sessions end.
     */
    public function password(Request $request, string $id): JsonResponse
    {
        $account = $this->find($id);
        $input = $this->validation->make($request->all(), ['password' => ['required', 'string']])->validate();

        $this->guard(fn () => $this->accounts->setPassword($account, (string) $input['password']));
        $this->audit->record($request, AuditEvent::UserPasswordSet, $account->username);

        return new JsonResponse(null, 204);
    }

    /**
     * DELETE users/{id}/two-factor: for an account that lost its phone and
     * its recovery codes.
     */
    public function resetTwoFactor(Request $request, string $id): JsonResponse
    {
        $account = $this->find($id);
        $this->twoFactor->disable($account);
        $this->audit->record($request, AuditEvent::UserTwoFactorReset, $account->username, ['two_factor' => $account->twoFactor], ['two_factor' => false]);

        return new JsonResponse(null, 204);
    }

    /**
     * DELETE users/{id}: the account and the API keys it made, each
     * key in the audit log as revoked.
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $account = $this->find($id);

        /** @var list<ApiKey> $revoked */
        $revoked = $this->guard(fn (): array => $this->accounts->delete($account));
        $this->audit->record($request, AuditEvent::UserDeleted, $account->username, before: AuditedValues::account($account));

        foreach ($revoked as $key) {
            $this->audit->record($request, AuditEvent::ApiKeyRevoked, $key->prefix(), AuditedValues::apiKey($key));
        }

        return new JsonResponse(null, 204);
    }

    /**
     * PUT users/two-factor-policy {roles: [role]}: the roles that must use
     * two-factor authentication.
     */
    public function policy(Request $request): JsonResponse
    {
        $input = $this->validation->make($request->all(), [
            'roles' => ['present', 'array'],
            'roles.*' => ['string', Valid::in(array_map(static fn (Role $role): string => $role->value, Role::cases()))],
        ])->validate();

        /** @var list<string> $roles */
        $roles = array_values($input['roles']);
        $before = $this->policyRoles();
        $this->policy->put(array_map(Role::from(...), $roles), $this->clock->now()->getTimestamp());
        $after = $this->policyRoles();

        if ($before !== $after) {
            $this->audit->record($request, AuditEvent::TwoFactorPolicyChanged, null, ['roles' => $before], ['roles' => $after]);
        }

        return new JsonResponse(['policy' => ['roles' => $after]]);
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function accessRules(): array
    {
        return [
            'role' => ['required', 'string', Valid::in(array_map(static fn (Role $role): string => $role->value, Role::cases()))],
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['string'],
        ];
    }

    /**
     * @param  array<array-key, mixed>  $input
     */
    private function permissions(array $input): ?Permissions
    {
        if (! isset($input['permissions']) || ! is_array($input['permissions'])) {
            return null;
        }

        try {
            return Permissions::of($input['permissions']);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['permissions' => $e->getMessage()]);
        }
    }

    /**
     * @return list<string>
     */
    private function policyRoles(): array
    {
        return array_map(static fn (Role $role): string => $role->value, $this->policy->roles());
    }

    private function find(string $id): Account
    {
        return (ctype_digit($id) ? $this->accounts->find((int) $id) : null) ?? throw new NotFoundHttpException;
    }

    /**
     * @template T
     *
     * @param  callable(): T  $change
     * @return T
     */
    private function guard(callable $change): mixed
    {
        try {
            return $change();
        } catch (AccountException $e) {
            throw ValidationException::withMessages([$e->field => $e->getMessage()]);
        }
    }
}
