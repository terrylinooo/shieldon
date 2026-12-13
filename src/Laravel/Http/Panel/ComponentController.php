<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Panel;

use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Validation\Factory as Validation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Shieldon\Core\Actions\ArrangePipeline;
use Shieldon\Core\Actions\UpdateSettings;
use Shieldon\Core\Components\Component;
use Shieldon\Core\Components\ComponentStage;
use Shieldon\Core\Components\Condition;
use Shieldon\Core\Components\InvalidComponent;
use Shieldon\Core\Contracts\ComponentRepository;
use Shieldon\Core\Enums\ConditionField;
use Shieldon\Core\Enums\ConditionOperator;
use Shieldon\Core\Inspection\Stage;
use Shieldon\Core\Inspection\Visitor;
use Shieldon\Core\Net\IpAddress;
use Shieldon\Core\Pipeline\OrderFinding;
use Shieldon\Core\Pipeline\OrderJudge;
use Shieldon\Core\Pipeline\PipelineEntry;
use Shieldon\Core\Pipeline\PipelineLayout;
use Shieldon\Core\Pipeline\PipelineRefused;
use Shieldon\Core\Pipeline\PipelineTrial;
use Shieldon\Core\Rules\RequestedBans;
use Shieldon\Core\Settings\Settings;
use Shieldon\Core\Settings\SettingsSchema;
use Shieldon\Laravel\Audit\AuditTrail;
use Shieldon\Laravel\Auth\PanelAuth;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Http\Middleware\RequireConfirmation;
use Shieldon\Laravel\Inspection\PipelineCatalog;
use Shieldon\Laravel\Inspection\PipelineChanges;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * shieldon.panel.api.components.*: the inspection pipeline (every stage
 * in order, switched on or off, with what the order judge finds) and the
 * components built in the panel.
 *
 * - GET components: the pipeline, the components and the findings; a
 *   stored component that does not fit (a row edited by hand) is listed
 *   under "broken", so it can be deleted.
 * - PUT components/pipeline {order, disabled, version?}: a new order and
 *   switches (ArrangePipeline); an order the judge refuses answers 422
 *   with the findings, and nothing is stored. An order that brings in a
 *   finding that loosens the firewall (OrderProblem::needsConfirmation():
 *   every stage off, the stored rules off while bans are on, an allow
 *   that skips the bans or the IP deny list) needs a recent password
 *   confirmation (423 otherwise; inside the confirmation window there is
 *   no prompt, and the findings still say what it loosens).
 * - DELETE components/pipeline {version?}: back to the configuration
 *   alone, which switches off every component switched on here; it
 *   needs a confirmation the same way.
 * - "version" (from GET) is the pipeline the change was made against:
 *   when someone has changed it since, the change answers 409 and
 *   nothing is stored. The panel always sends it; a script may leave it
 *   out and take the last word.
 * - POST components/pipeline/check {order, disabled}: the findings for
 *   an order, without storing it, as the page shows them while editing.
 * - POST components, PUT components/{id} and DELETE components/{id}
 *   (version? too): a component. A new one starts switched off, so it
 *   can be tried first; a change to one that is on is judged like an
 *   order, and needs a confirmation the same way.
 * - POST components/trial: a dry run of a sample request (PipelineTrial).
 *   A ban the deciding stage asks for is shown with the requests it
 *   waits for ("after" within "within" seconds); none is stored.
 *
 * A stage's options are settings (PUT settings, settings:update); only
 * the order, the switches and the components are here. Every change runs
 * under the pipeline's lock and is judged against the state read inside
 * it (PipelineChanges). The audit log records each change, with the
 * order or the component before and after.
 */
final readonly class ComponentController
{
    public function __construct(
        private PipelineCatalog $catalog,
        private PipelineChanges $changes,
        private ComponentRepository $components,
        private Validation $validation,
        private AuditTrail $audit,
        private OrderJudge $judge,
        private SettingsSchema $schema,
        private PanelAuth $auth,
    ) {}

    /**
     * GET components
     */
    public function index(): JsonResponse
    {
        return $this->state();
    }

    /**
     * PUT components/pipeline {order: [id], disabled: [id]}
     */
    public function arrange(Request $request, ArrangePipeline $arrange): JsonResponse
    {
        [$order, $disabled] = $this->arrangement($request);

        return $this->exclusively(function () use ($request, $arrange, $order, $disabled): JsonResponse {
            [$settings, $current] = $this->changes->current();

            if ($this->stale($request, $settings)) {
                return self::conflict();
            }

            $bans = PipelineChanges::temporaryBans($settings);

            try {
                $preview = $this->judge->judge($current->rearranged($order, $disabled), $bans);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['order' => $e->getMessage()]);
            }

            if (self::opensUp($this->judge->judge($current, $bans), $preview) && ! $this->auth->confirmed($request)) {
                return RequireConfirmation::refuse();
            }

            try {
                [$next] = $arrange($current, $order, $disabled, $bans);
            } catch (PipelineRefused $e) {
                return self::refused($e);
            }

            $before = PipelineChanges::audited($current);
            $after = PipelineChanges::audited($next);

            if ($before !== $after) {
                $this->audit->record($request, AuditEvent::PipelineArranged, 'pipeline', $before, $after);
            }

            return $this->state();
        });
    }

    /**
     * DELETE components/pipeline {version?}: forget the stored order and
     * switches, so the configuration alone decides them again. Every
     * component switched on here goes off, which may leave the stored
     * rules off while bans are on: judged like an order.
     */
    public function reset(Request $request, UpdateSettings $update): JsonResponse
    {
        return $this->exclusively(function () use ($request, $update): JsonResponse {
            [$settings, $current] = $this->changes->current();

            if ($this->stale($request, $settings)) {
                return self::conflict();
            }

            $bans = PipelineChanges::temporaryBans($settings);

            if (self::opensUp($this->judge->judge($current, $bans), $this->judge->judge($current->reset(), $bans)) && ! $this->auth->confirmed($request)) {
                return RequireConfirmation::refuse();
            }

            [$before, $after] = $this->changes->reset($update);

            if ($before->stored) {
                $this->audit->record($request, AuditEvent::PipelineReset, 'pipeline', PipelineChanges::audited($before), PipelineChanges::audited($after));
            }

            return $this->state();
        });
    }

    /**
     * POST components/pipeline/check {order: [id], disabled: [id]}
     */
    public function check(Request $request): JsonResponse
    {
        [$order, $disabled] = $this->arrangement($request);
        [$settings, $current] = $this->changes->current();

        try {
            $layout = $current->rearranged($order, $disabled);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['order' => $e->getMessage()]);
        }

        return new JsonResponse(['findings' => array_map(self::finding(...), $this->judge->judge($layout, PipelineChanges::temporaryBans($settings)))]);
    }

    /**
     * POST components {name, description, match, action, conditions}
     */
    public function store(Request $request): JsonResponse
    {
        $component = $this->component($request, null);

        return $this->exclusively(function () use ($request, $component): JsonResponse {
            if ($this->components->count() >= Component::MAX_COMPONENTS) {
                throw ValidationException::withMessages(['name' => sprintf('A site may build at most %d components; delete one first.', Component::MAX_COMPONENTS)]);
            }

            $component = $this->components->add($component);
            $this->audit->record($request, AuditEvent::ComponentCreated, $component->name, after: self::audited($component));

            return new JsonResponse(['data' => $this->componentJson($component, false)], 201);
        });
    }

    /**
     * PUT components/{id} {name, description, match, action, conditions}
     */
    public function update(Request $request, string $id): JsonResponse
    {
        if ((int) $id < 1) {
            throw new NotFoundHttpException;
        }

        $component = $this->component($request, (int) $id);

        return $this->exclusively(function () use ($request, $component): JsonResponse {
            [$settings, $current, $broken] = $this->changes->current();
            $stageId = $component->stageId();

            if ($this->stale($request, $settings)) {
                return self::conflict();
            }

            if (isset($broken[(int) $component->id])) {
                throw ValidationException::withMessages(['name' => 'This component\'s stored row does not fit, so it cannot be changed; delete it and build it again.']);
            }

            $before = $current->find($stageId)->component ?? throw new NotFoundHttpException;
            $enabled = $current->isEnabled($stageId);

            if ($enabled) {
                // Judged as it would stand: a component that is on and now
                // allows before the stored rules is refused like such an order.
                $others = array_values(array_filter(
                    array_map(static fn (PipelineEntry $entry): ?Component => $entry->component, $current->entries),
                    static fn (?Component $other): bool => $other !== null && $other->id !== $component->id,
                ));
                $bans = PipelineChanges::temporaryBans($settings);
                $findings = $this->judge->judge($this->catalog->layout($settings, [...$others, $component]), $bans);
                $mine = array_filter($findings, static fn (OrderFinding $finding): bool => $finding->isError()
                    && in_array($stageId, [$finding->stage, $finding->other], true));

                if ($mine !== []) {
                    return self::refused(new PipelineRefused(array_values($mine)));
                }

                // A deny turned into an allow above the stored rules lets
                // in what the bans kept out: confirmed like such an order.
                if (self::opensUp($this->judge->judge($current, $bans), $findings) && ! $this->auth->confirmed($request)) {
                    return RequireConfirmation::refuse();
                }
            }

            if (! $this->components->update($component)) {
                throw new NotFoundHttpException;
            }

            $this->audit->record($request, AuditEvent::ComponentUpdated, $component->name, self::audited($before), self::audited($component));

            return new JsonResponse(['data' => $this->componentJson($component, $enabled)]);
        });
    }

    /**
     * DELETE components/{id}: the component, one whose stored row does
     * not fit included, and its place in the stored order and switches,
     * so they name no stage that is gone.
     */
    public function destroy(Request $request, string $id, UpdateSettings $update): HttpResponse
    {
        return $this->exclusively(function () use ($request, $id, $update): HttpResponse {
            [$settings, $current, $broken] = $this->changes->current();

            if ($this->stale($request, $settings)) {
                return self::conflict();
            }

            $stageId = Component::ID_PREFIX.(int) $id;
            $deleted = $current->find($stageId)->component ?? null;
            $problem = $broken[(int) $id] ?? null;

            if (($deleted === null && $problem === null) || ! $this->components->delete((int) $id)) {
                throw new NotFoundHttpException;
            }

            $values = [];
            $forget = [];

            foreach (PipelineChanges::KEYS as $key) {
                $ids = $settings->strings($key);

                if ($settings->isStored($key) && in_array($stageId, $ids, true)) {
                    $left = array_values(array_filter($ids, static fn (string $other): bool => $other !== $stageId));
                    $left === [] ? $forget[] = $key : $values[$key] = $left;
                }
            }

            if ($values !== [] || $forget !== []) {
                $update($values, $forget);
            }

            // Without it, the stored order may be the default again: then
            // it is forgotten, so the configuration decides it once more.
            [$left, $layout] = $this->changes->current();

            if ($left->isStored('pipeline.order') && ! $layout->moved()) {
                $update([], ['pipeline.order']);
            }

            $this->audit->record(
                $request,
                AuditEvent::ComponentDeleted,
                $deleted->name ?? $stageId,
                $deleted !== null ? self::audited($deleted) : ['id' => (int) $id, 'broken' => $problem],
            );

            return new Response('', 204);
        });
    }

    /**
     * POST components/trial {ip, method?, path?, user_agent?, headers?, order?, disabled?}:
     * which stage would decide a request like this, and why. With
     * "order" and "disabled", the order being edited is tried instead of
     * the stored one.
     */
    public function trial(Request $request, Container $app): JsonResponse
    {
        $input = $this->validation->make($request->all(), [
            'ip' => ['required', 'string', 'max:45'],
            'method' => ['nullable', 'string', 'in:'.implode(',', Condition::METHODS)],
            'path' => ['nullable', 'string', 'max:2048', 'starts_with:/'],
            'user_agent' => ['nullable', 'string', 'max:1024'],
            'headers' => ['nullable', 'array', 'max:30'],
            'headers.*' => ['string', 'max:1024'],
            'order' => ['nullable', 'array', 'max:500'],
            'order.*' => ['string'],
            'disabled' => ['nullable', 'array', 'max:500'],
            'disabled.*' => ['string'],
        ])->validate();

        $ip = IpAddress::canonical((string) $input['ip'])
            ?? throw ValidationException::withMessages(['ip' => sprintf('"%s" is not a valid IP address.', $input['ip'])]);
        $headers = [];

        /** @var array<array-key, string> $given */
        $given = $input['headers'] ?? [];

        foreach ($given as $name => $value) {
            if (! is_string($name) || preg_match(Condition::HEADER_NAME, $name) !== 1) {
                throw ValidationException::withMessages(['headers' => 'Header names are letters, digits and "-" (at most 64).']);
            }

            $headers[strtolower($name)] = $value;
        }

        // One user agent, as a request has: the field wins over a
        // User-Agent header, and either fills the other.
        $userAgent = (string) ($input['user_agent'] ?? '');

        if ($userAgent !== '') {
            $headers['user-agent'] = $userAgent;
        } else {
            $userAgent = $headers['user-agent'] ?? '';
        }

        [, $layout] = $this->changes->current();

        if (isset($input['order'])) {
            try {
                /** @var list<string> $order */
                $order = array_values($input['order']);
                /** @var list<string> $disabled */
                $disabled = array_values($input['disabled'] ?? []);
                $layout = $layout->rearranged($order, $disabled);
            } catch (InvalidArgumentException $e) {
                throw ValidationException::withMessages(['order' => $e->getMessage()]);
            }
        }

        $visitor = new Visitor($ip, $userAgent, $headers, null, (string) ($input['method'] ?? 'GET'), (string) ($input['path'] ?? '/'));
        $trial = new PipelineTrial(static function (PipelineEntry $entry) use ($app): Stage {
            $stage = $entry->component !== null ? new ComponentStage($entry->component) : $app->make((string) $entry->class);

            return $stage instanceof Stage ? $stage : throw new InvalidArgumentException(sprintf('%s is not a stage.', $entry->id()));
        });
        $result = $trial->run($layout, $visitor);

        return new JsonResponse([
            'verdict' => [
                'action' => $result['verdict']->action->value,
                'reason' => $result['verdict']->reason?->value,
                'detail' => $result['verdict']->detail,
                // The ban the deciding stage would ask for; the trial stores none.
                // None where the Firewall would not store it (an internal address, say).
                'ban' => $result['verdict']->ban === null || ! $app->make(RequestedBans::class)->asks($visitor, $result['verdict'])
                    ? null
                    : ['seconds' => $result['verdict']->ban->seconds, 'after' => $result['verdict']->ban->after, 'within' => $result['verdict']->ban->within],
            ],
            'stage' => $result['stage'],
            'skipped' => $result['skipped'],
            'steps' => array_map(static fn ($step): array => [
                'stage' => $step->stage,
                'outcome' => $step->outcome->value,
                'action' => $step->verdict?->action->value,
                'reason' => $step->verdict?->reason?->value,
                'detail' => $step->verdict?->detail,
            ], $result['steps']),
        ]);
    }

    /**
     * @return array{list<mixed>, list<mixed>}
     */
    private function arrangement(Request $request): array
    {
        $input = $this->validation->make($request->all(), [
            'order' => ['present', 'array', 'max:500'],
            'order.*' => ['string'],
            'disabled' => ['present', 'array', 'max:500'],
            'disabled.*' => ['string'],
        ])->validate();

        return [array_values((array) $input['order']), array_values((array) $input['disabled'])];
    }

    /**
     * The component in the request, checked by Component itself; a field
     * that does not fit answers 422 under its name ("conditions.0.value").
     */
    private function component(Request $request, ?int $id): Component
    {
        $input = $this->validation->make($request->all(), [
            'name' => ['required', 'string', 'max:'.Component::MAX_NAME],
            'description' => ['nullable', 'string', 'max:'.Component::MAX_DESCRIPTION],
            'match' => ['required', 'string'],
            'action' => ['required', 'string'],
            'conditions' => ['required', 'array', 'list', 'min:1', 'max:'.Component::MAX_CONDITIONS],
            'conditions.*' => ['array'],
        ])->validate();

        try {
            // Only the fields Component reads are passed on: nothing else
            // in the request can reach the store.
            return Component::fromArray([
                'name' => $input['name'],
                'description' => $input['description'] ?? '',
                'match' => $input['match'],
                'action' => $input['action'],
                'conditions' => $input['conditions'],
            ], $id);
        } catch (InvalidComponent $e) {
            throw ValidationException::withMessages([$e->field ?? 'name' => $e->getMessage()]);
        }
    }

    /**
     * The pipeline as it stands now, read afresh, with what the judge
     * finds and the version a change is to be sent back with.
     */
    private function state(): JsonResponse
    {
        [$settings, $layout, $broken] = $this->changes->current();

        return new JsonResponse($this->payload($layout, $this->judge->judge($layout, PipelineChanges::temporaryBans($settings)), $broken, $settings));
    }

    /**
     * Whether the request was made against a version of the pipeline
     * that someone has changed since.
     */
    private function stale(Request $request, Settings $settings): bool
    {
        $version = $this->validation->make($request->only('version'), ['version' => ['nullable', 'string', 'max:64']])->validate()['version'] ?? null;

        return is_string($version) && ! hash_equals($this->changes->version($settings), $version);
    }

    private static function conflict(): JsonResponse
    {
        return new JsonResponse(['message' => 'Someone else changed the pipeline meanwhile. Reload it and try again.', 'stale' => true], 409);
    }

    /**
     * @param  list<OrderFinding>  $findings
     * @param  array<int, string>  $broken  Why each stored component that does not fit is left out, by id.
     * @return array<string, mixed>
     */
    private function payload(PipelineLayout $layout, array $findings, array $broken, Settings $settings): array
    {
        $schema = array_keys($this->schema->all());
        $on = array_flip($this->catalog->componentsOn($settings));
        $brokenIds = array_map(static fn (int $id): string => Component::ID_PREFIX.$id, array_keys($broken));

        return [
            'stages' => array_map(static fn (PipelineEntry $entry): array => self::stageJson($entry, $schema), $layout->entries),
            'components' => array_map(
                fn (Component $component): array => $this->componentJson($component, $layout->isEnabled($component->stageId())),
                array_values(array_filter(array_map(static fn (PipelineEntry $entry): ?Component => $entry->component, $layout->entries))),
            ),
            'findings' => array_map(self::finding(...), $findings),
            'stored' => $layout->stored,
            'differs' => $layout->differsFromDefault(),
            'moved' => $layout->moved(),
            'overrides' => $layout->overrides(),
            'unknown' => array_values(array_diff($layout->unknown, $brokenIds)),
            'broken' => array_map(static fn (int $id, string $message): array => [
                'id' => $id,
                'stage' => Component::ID_PREFIX.$id,
                'message' => $message,
                'enabled' => isset($on[$id]),
            ], array_keys($broken), array_values($broken)),
            'conditions' => self::conditionRules(),
            'version' => $this->changes->version($settings),
        ];
    }

    /**
     * @param  list<string>  $schema  The keys of every setting.
     * @return array<string, mixed>
     */
    private static function stageJson(PipelineEntry $entry, array $schema): array
    {
        $stage = $entry->stage;

        return [
            'id' => $stage->id,
            'name' => $stage->name,
            'description' => $stage->description,
            'kind' => $stage->kind->value,
            'source' => $entry->source->value,
            'class' => $entry->class,
            'component' => $entry->component?->id,
            'enabled' => $entry->enabled,
            'described' => $stage->described,
            'verdicts' => array_map(static fn ($verdict): string => $verdict->value, $stage->verdicts),
            'cost' => $stage->cost?->value,
            // The settings that are this stage's options, for its card.
            'settings' => array_values(array_filter($schema, static function (string $key) use ($stage): bool {
                foreach ($stage->settings as $prefix) {
                    if (str_starts_with($key, $prefix)) {
                        return true;
                    }
                }

                return false;
            })),
            'translations' => (object) $stage->translations,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function componentJson(Component $component, bool $enabled): array
    {
        return ['id' => $component->id, 'stage' => $component->stageId(), ...$component->toArray(), 'enabled' => $enabled];
    }

    /**
     * @return array{problem: string, severity: string, stage: string|null, other: string|null}
     */
    private static function finding(OrderFinding $finding): array
    {
        return [
            'problem' => $finding->problem->value,
            'severity' => $finding->severity()->value,
            'stage' => $finding->stage,
            'other' => $finding->other,
        ];
    }

    /**
     * What a form needs to build conditions: each field's operators, the
     * methods, and the limits Component and Condition hold them to.
     *
     * @return array<string, mixed>
     */
    private static function conditionRules(): array
    {
        $fields = [];

        foreach (ConditionField::cases() as $field) {
            $fields[$field->value] = array_map(static fn (ConditionOperator $operator): string => $operator->value, $field->operators());
        }

        return [
            'fields' => $fields,
            'methods' => Condition::METHODS,
            'limits' => [
                'name' => Component::MAX_NAME,
                'description' => Component::MAX_DESCRIPTION,
                'conditions' => Component::MAX_CONDITIONS,
                'value' => Condition::MAX_VALUE,
                'stars' => Condition::MAX_STARS,
                'components' => Component::MAX_COMPONENTS,
            ],
        ];
    }

    private static function refused(PipelineRefused $e): JsonResponse
    {
        return new JsonResponse([
            'message' => $e->getMessage(),
            'errors' => ['order' => [$e->getMessage()]],
            'findings' => array_map(self::finding(...), $e->findings),
        ], 422);
    }

    /**
     * Whether $after brings in a finding that loosens the firewall
     * (OrderProblem::needsConfirmation()) that $before did not have, the
     * same problem with the same stages: such a save needs a recent
     * password confirmation.
     *
     * @param  list<OrderFinding>  $before
     * @param  list<OrderFinding>  $after
     */
    private static function opensUp(array $before, array $after): bool
    {
        $key = static fn (OrderFinding $finding): string => $finding->problem->value.'|'.$finding->stage.'|'.$finding->other;
        $had = array_flip(array_map($key, $before));

        foreach ($after as $finding) {
            if ($finding->problem->needsConfirmation() && ! isset($had[$key($finding)])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Run a change holding the pipeline's lock; another change that holds
     * it too long answers 409.
     *
     * @template T of HttpResponse
     *
     * @param  Closure(): T  $work
     * @return T|JsonResponse
     */
    private function exclusively(Closure $work): HttpResponse
    {
        try {
            return $this->changes->locked($work);
        } catch (LockTimeoutException) {
            return new JsonResponse(['message' => 'Another change to the pipeline is being saved. Try again.'], 409);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private static function audited(Component $component): array
    {
        return ['id' => $component->id, ...$component->toArray()];
    }
}
