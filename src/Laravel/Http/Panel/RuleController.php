<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use DateTimeImmutable;
use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule as Valid;
use Illuminate\Validation\ValidationException;
use Shieldon\Core\Actions\AllowIp;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\ResetCounters;
use Shieldon\Core\Actions\RevokeAllow;
use Shieldon\Core\Actions\UnbanIp;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Enums\AuditEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * shieldon.panel.api.rules.*: the stored rules.
 *
 * Reads go to the RuleRepository; changes go through the same actions as
 * the facade and the Artisan commands. An administrator stores an allow
 * (AllowIp) or a ban (BanIp), for good or for a number of seconds;
 * temporary bans are the firewall's own and can only be lifted here.
 * Each change goes into the audit log, with the rule before and after.
 */
final readonly class RuleController
{
    public const MAX_PER_PAGE = 100;

    public function __construct(
        private RuleRepository $rules,
        private Clock $clock,
        private Validation $validation,
        private EdgeStatus $edge,
        private AuditTrail $audit,
    ) {}

    /**
     * GET rules?type=&page=&per_page=, or rules?ip= for one address; an
     * address that is not valid answers 422, as the logs' filter does.
     */
    public function index(Request $request): JsonResponse
    {
        $input = $this->validation->make($request->query(), [
            'ip' => ['nullable', 'string'],
            'type' => ['nullable', Valid::enum(RuleType::class)],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ])->validate();

        $now = $this->clock->now();
        $type = isset($input['type']) ? RuleType::from((string) $input['type']) : null;
        $page = (int) ($input['page'] ?? 1);
        $perPage = (int) ($input['per_page'] ?? 25);

        if (isset($input['ip']) && $input['ip'] !== '') {
            $ip = IpAddress::canonical((string) $input['ip'])
                ?? throw $this->invalid('ip', sprintf('"%s" is not a valid IP address.', $input['ip']));
            $rule = $this->rules->find($ip);
            $rules = $rule === null || ($type !== null && $rule->type !== $type) ? [] : [$rule];

            return new JsonResponse([
                'data' => $this->withEdge($rules, $now),
                'meta' => Json::paging(count($rules), 1, $perPage),
            ]);
        }

        return new JsonResponse([
            'data' => $this->withEdge($this->rules->list($type, $perPage, ($page - 1) * $perPage), $now),
            'meta' => Json::paging($this->rules->count($type), $page, $perPage),
        ]);
    }

    /**
     * The rules as JSON, each with where it stands at the edge firewalls
     * ("edge", EdgeStatus); null for a rule that is never pushed. A
     * failure to read the edge state leaves "edge" out rather than the
     * rules.
     *
     * @param  list<Rule>  $rules
     * @return list<array<string, mixed>>
     */
    private function withEdge(array $rules, DateTimeImmutable $now): array
    {
        try {
            $edge = $this->edge->forRules($rules);
        } catch (Throwable) {
            $edge = [];
        }

        return array_map(static fn (Rule $rule): array => [
            ...Json::rule($rule, $now),
            'edge' => $edge[$rule->ip] ?? null,
        ], $rules);
    }

    /**
     * GET rules/{ip}
     */
    public function show(string $ip): JsonResponse
    {
        return new JsonResponse(['data' => Json::rule($this->find($ip), $this->clock->now())]);
    }

    /**
     * POST rules {ip, type: allow|deny, seconds?}: a new rule. An address
     * that has an active rule already is refused with 409; change that
     * rule with PUT instead.
     */
    public function store(Request $request, AllowIp $allow, BanIp $ban): JsonResponse
    {
        $input = $this->validate($request, withIp: true);
        $ip = IpAddress::canonical($input['ip'])
            ?? throw $this->invalid('ip', sprintf('"%s" is not a valid IP address.', $input['ip']));

        // Not atomic: two requests at once can both find no rule, and the
        // later save wins. Both are an administrator's own choice for the
        // same address, so the panel lives with it rather than locking.
        if ($this->rules->find($ip) !== null) {
            return new JsonResponse(['message' => sprintf('%s already has a rule.', $ip)], 409);
        }

        $rule = $this->save($ip, $input, $allow, $ban);
        $this->audit->record($request, AuditEvent::RuleCreated, $ip, after: self::audited($rule));

        return new JsonResponse(['data' => Json::rule($rule, $this->clock->now())], 201);
    }

    /**
     * PUT rules/{ip} {type: allow|deny, seconds?}: store a rule for the
     * address, replacing any it has.
     */
    public function update(Request $request, string $ip, AllowIp $allow, BanIp $ban): JsonResponse
    {
        $ip = IpAddress::canonical($ip) ?? throw new NotFoundHttpException;
        $input = $this->validate($request, withIp: false);
        $before = $this->rules->find($ip);
        $rule = $this->save($ip, $input, $allow, $ban);
        $this->audit->record(
            $request,
            $before === null ? AuditEvent::RuleCreated : AuditEvent::RuleUpdated,
            $ip,
            $before === null ? null : self::audited($before),
            self::audited($rule),
        );

        return new JsonResponse(['data' => Json::rule($rule, $this->clock->now())]);
    }

    /**
     * DELETE rules/{ip}?reset_counters=1: lift a ban (UnbanIp) or take an
     * allow back (RevokeAllow). Lifting a ban starts the address's filter
     * counts over too, as Shieldon::unban() does, unless reset_counters
     * is false.
     */
    public function destroy(Request $request, string $ip, UnbanIp $unban, RevokeAllow $revoke, ResetCounters $reset): Response
    {
        $rule = $this->find($ip);
        $resetCounters = $request->boolean('reset_counters', true);

        $deleted = $rule->type === RuleType::Allow ? $revoke($rule->ip) : $unban($rule->ip);

        if ($deleted === null) {
            // Replaced or lifted meanwhile.
            throw new NotFoundHttpException;
        }

        if ($deleted->type !== RuleType::Allow && $resetCounters) {
            $reset($deleted->ip);
        }

        $this->audit->record($request, AuditEvent::RuleDeleted, $deleted->ip, self::audited($deleted), ['reset_counters' => $deleted->type !== RuleType::Allow && $resetCounters]);

        return new Response('', 204);
    }

    /**
     * What the audit log keeps of a rule.
     *
     * @return array{type: string, reason: string, expires_at: ?string}
     */
    public static function audited(Rule $rule): array
    {
        return [
            'type' => $rule->type->value,
            'reason' => $rule->reason->value,
            'expires_at' => Json::time($rule->expiresAt),
        ];
    }

    /**
     * @param  array{ip?: string, type: string, seconds: int|null}  $input
     */
    private function save(string $ip, array $input, AllowIp $allow, BanIp $ban): Rule
    {
        // The address is canonical and validate() holds the seconds to the
        // range both actions take, so neither throws.
        return $input['type'] === RuleType::Allow->value
            ? $allow($ip, $input['seconds'])
            : $ban($ip, $input['seconds']);
    }

    /**
     * @return array{ip: string, type: string, seconds: int|null}
     */
    private function validate(Request $request, bool $withIp): array
    {
        $input = $this->validation->make($request->all(), [
            // The address itself is checked by IpAddress, not the "ip"
            // rule, so the panel accepts exactly what Core calls an address.
            'ip' => $withIp ? ['required', 'string'] : ['prohibited'],
            'type' => ['required', Valid::in([RuleType::Allow->value, RuleType::Deny->value])],
            'seconds' => ['nullable', 'integer', 'min:1', 'max:'.BanIp::MAX_SECONDS],
        ])->validate();

        return [
            'ip' => (string) ($input['ip'] ?? ''),
            'type' => (string) $input['type'],
            'seconds' => isset($input['seconds']) ? (int) $input['seconds'] : null,
        ];
    }

    private function find(string $ip): Rule
    {
        $ip = IpAddress::canonical($ip);

        return ($ip === null ? null : $this->rules->find($ip)) ?? throw new NotFoundHttpException;
    }

    private function invalid(string $field, string $message): ValidationException
    {
        return ValidationException::withMessages([$field => $message]);
    }
}
