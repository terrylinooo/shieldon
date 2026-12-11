<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule as Valid;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Actions\KeepOffEdge;
use Shieldon\Core\Actions\ResetCounters;
use Shieldon\Core\Actions\UnbanIp;
use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Laravel\Agents\BanGuard;
use Shieldon\Laravel\Audit\AuditedValues;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\AuditEvent;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * shieldon.panel.api.edge.blocklist.*: what each edge provider blocks,
 * and the changes an administrator makes to it.
 *
 * The site's permanent bans are the one source of what is pushed: the
 * sync takes anything else off the edge. So a change here is a change to
 * them, through the same actions as the Rules page: an address added is
 * a permanent ban (BanIp); an address removed has its ban lifted
 * (UnbanIp), or keeps it and goes into edge.never_block (KeepOffEdge).
 * Each queues a sync when sync_on_change is on, as any ban does, and
 * goes into the audit log.
 */
final readonly class EdgeBlocklistController
{
    public const MAX_PER_PAGE = 100;

    /**
     * The most addresses one change takes.
     */
    public const MAX_BATCH = 100;

    public function __construct(
        private EdgeSetup $setup,
        private Validation $validation,
        private AuditTrail $audit,
    ) {}

    /**
     * GET edge/blocklist/{provider}?view=held|pending|excluded&search=&page=&per_page=
     */
    public function show(Request $request, string $provider, EdgeBlocklistView $view): JsonResponse
    {
        $input = $this->validation->make($request->query(), [
            'view' => ['nullable', Valid::in(EdgeBlocklistView::VIEWS)],
            'search' => ['nullable', 'string', 'max:64', 'regex:~^[0-9A-Fa-f:./ ]*$~'],
            'page' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:'.self::MAX_PER_PAGE],
        ], [
            'search.regex' => 'Search by an address or a part of one: digits, a to f, dots, colons and a slash.',
        ])->validate();

        if (! in_array($provider, $this->setup->drivers(), true)) {
            throw new NotFoundHttpException;
        }

        return new JsonResponse($view->page(
            $provider,
            (string) ($input['view'] ?? 'held'),
            (string) ($input['search'] ?? ''),
            (int) ($input['page'] ?? 1),
            (int) ($input['per_page'] ?? 50),
        ));
    }

    /**
     * POST edge/blocklist {ip}: ban an address for good, which the next
     * sync pushes to every provider. A ban is for one address: the rules
     * hold no ranges. An address that has a rule already answers 409.
     */
    public function store(Request $request, BanIp $ban, RuleRepository $rules, Clock $clock, BanGuard $guard): JsonResponse
    {
        $input = $this->validation->make($request->all(), ['ip' => ['required', 'string', 'max:64']])->validate();
        $given = trim((string) $input['ip']);

        if (str_contains($given, '/')) {
            throw ValidationException::withMessages(['ip' => sprintf('"%s" is a range. Bans are kept for one address each, so add the addresses one by one; a range can be kept off the edge with never_block, but not banned.', $given)]);
        }

        $ip = IpAddress::canonical($given)
            ?? throw ValidationException::withMessages(['ip' => sprintf('"%s" is not a valid IP address.', $given)]);

        if ($rules->find($ip) !== null) {
            return new JsonResponse(['message' => sprintf('%s already has a rule; change it on the Rules page.', $ip)], 409);
        }

        // A key's ban is held to the hard limits; a person's is not.
        $guard->check($request, $ip);
        $rule = $ban($ip);
        $this->audit->record($request, AuditEvent::BlocklistAdded, $ip, after: AuditedValues::rule($rule));

        return new JsonResponse([
            'data' => Json::rule($rule, $clock->now()),
            'sync_on_change' => $this->setup->syncOnChange(),
        ], 201);
    }

    /**
     * POST edge/blocklist/remove {addresses: [...], keep_ban: bool}: take
     * addresses off every edge firewall at the next sync. Without
     * keep_ban their bans are lifted (and their filter counts start over,
     * as on the Rules page); with it the bans stay and the addresses go
     * into edge.never_block.
     */
    public function remove(Request $request, UnbanIp $unban, ResetCounters $reset, KeepOffEdge $keepOff): JsonResponse
    {
        $input = $this->validation->make($request->all(), [
            'addresses' => ['required', 'array', 'min:1', 'max:'.self::MAX_BATCH],
            'addresses.*' => ['required', 'string', 'max:64', 'distinct'],
            'keep_ban' => ['required', 'boolean'],
        ])->validate();

        $addresses = [];

        foreach (array_values($input['addresses']) as $i => $address) {
            $addresses[] = IpAddress::canonical((string) $address)
                ?? throw ValidationException::withMessages(['addresses.'.$i => sprintf('"%s" is not a valid IP address.', $address)]);
        }

        if ((bool) $input['keep_ban']) {
            try {
                $neverBlock = $keepOff($addresses);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages([$e instanceof InvalidSetting && $e->key !== null ? $e->key : 'addresses' => $e->getMessage()]);
            }

            $this->audit->record($request, AuditEvent::BlocklistRemoved, implode(', ', $addresses), after: ['kept_off' => $addresses]);

            return new JsonResponse(['kept_off' => $addresses, 'never_block' => $neverBlock, 'sync_on_change' => $this->setup->syncOnChange()]);
        }

        $lifted = [];
        $missing = [];

        foreach ($addresses as $ip) {
            if ($unban($ip) === null) {
                $missing[] = $ip;

                continue;
            }

            $reset($ip);
            $lifted[] = $ip;
        }

        if ($lifted !== []) {
            $this->audit->record($request, AuditEvent::BlocklistRemoved, implode(', ', $lifted), after: ['lifted' => $lifted]);
        }

        return new JsonResponse(['lifted' => $lifted, 'missing' => $missing, 'sync_on_change' => $this->setup->syncOnChange()]);
    }
}
