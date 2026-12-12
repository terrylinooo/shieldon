<?php

declare(strict_types=1);

namespace Shieldon\Core\Components;

use LogicException;
use Shieldon\Core\Enums\ComponentAction;
use Shieldon\Core\Enums\ComponentMatch;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;
use Shieldon\Core\Inspection\StageDescription;
use Shieldon\Core\Inspection\Visitor;

/**
 * A component built in the panel without code: conditions on the
 * request, whether all or any of them must hold, and what to do with a
 * request that matches (allow, deny or challenge). ComponentStage runs
 * it as a stage of its own, at its own place in the pipeline, as
 * "component:<id>".
 *
 * The name and the description are plain text, shown escaped; neither
 * may hold control characters.
 */
final readonly class Component
{
    public const MAX_NAME = 100;

    public const MAX_DESCRIPTION = 500;

    public const MAX_CONDITIONS = 20;

    /** How many components a site may build. */
    public const MAX_COMPONENTS = 100;

    public const ID_PREFIX = 'component:';

    private const CONTROL = '/[\x00-\x08\x0B-\x1F\x7F]/';

    private const CONTROL_LINE = '/[\x00-\x1F\x7F]/';

    /**
     * @param  list<Condition>  $conditions
     *
     * @throws InvalidComponent when a field does not fit.
     */
    public function __construct(
        public ?int $id,
        public string $name,
        public string $description,
        public ComponentMatch $match,
        public ComponentAction $action,
        public array $conditions,
    ) {
        if (trim($name) === '' || mb_strlen($name) > self::MAX_NAME || preg_match(self::CONTROL_LINE, $name) === 1) {
            throw new InvalidComponent(sprintf('The name must be 1 to %d characters on one line.', self::MAX_NAME), 'name');
        }

        if (mb_strlen($description) > self::MAX_DESCRIPTION || preg_match(self::CONTROL, $description) === 1) {
            throw new InvalidComponent(sprintf('The description must be at most %d characters.', self::MAX_DESCRIPTION), 'description');
        }

        if ($conditions === [] || count($conditions) > self::MAX_CONDITIONS) {
            throw new InvalidComponent(sprintf('A component needs 1 to %d conditions.', self::MAX_CONDITIONS), 'conditions');
        }

        if ($id !== null && $id < 1) {
            throw new InvalidComponent('A component id is a positive number.', 'id');
        }
    }

    /**
     * @param  array<array-key, mixed>  $data  {name, description?, match, action, conditions: [{field, operator, value?, header?, negate?}]}
     *
     * @throws InvalidComponent when it does not fit, naming the field at fault ("conditions.2.value").
     */
    public static function fromArray(array $data, ?int $id = null): self
    {
        $name = $data['name'] ?? null;
        $description = $data['description'] ?? '';
        $match = is_string($data['match'] ?? null) ? ComponentMatch::tryFrom($data['match']) : null;
        $action = is_string($data['action'] ?? null) ? ComponentAction::tryFrom($data['action']) : null;
        $conditions = $data['conditions'] ?? null;

        if (! is_string($name)) {
            throw new InvalidComponent('The name must be text.', 'name');
        }

        if (! is_string($description)) {
            throw new InvalidComponent('The description must be text.', 'description');
        }

        if ($match === null) {
            throw new InvalidComponent('Choose whether all conditions must hold, or any.', 'match');
        }

        if ($action === null) {
            throw new InvalidComponent('Choose what to do: allow, deny or challenge.', 'action');
        }

        if (! is_array($conditions) || ! array_is_list($conditions) || count($conditions) > self::MAX_CONDITIONS) {
            throw new InvalidComponent(sprintf('A component needs 1 to %d conditions.', self::MAX_CONDITIONS), 'conditions');
        }

        $list = [];

        foreach ($conditions as $index => $condition) {
            try {
                $list[] = Condition::fromArray(is_array($condition) ? $condition : []);
            } catch (InvalidComponent $e) {
                throw $e->under('conditions.'.$index);
            }
        }

        return new self($id, trim($name), trim($description), $match, $action, $list);
    }

    /**
     * The definition without the id, as it is stored.
     *
     * @return array{name: string, description: string, match: string, action: string, conditions: list<array{field: string, operator: string, value: string, header: string|null, negate: bool}>}
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'description' => $this->description,
            'match' => $this->match->value,
            'action' => $this->action->value,
            'conditions' => array_map(static fn (Condition $condition): array => $condition->toArray(), $this->conditions),
        ];
    }

    public function withId(int $id): self
    {
        return new self($id, $this->name, $this->description, $this->match, $this->action, $this->conditions);
    }

    /**
     * Its id in the pipeline, "component:<id>".
     *
     * @throws LogicException when it has no id yet (it is not stored).
     */
    public function stageId(): string
    {
        return self::ID_PREFIX.($this->id ?? throw new LogicException('A component has no stage id before it is stored.'));
    }

    /**
     * The component id a stage id names, or null when it names no component.
     */
    public static function idOf(string $stageId): ?int
    {
        if (! str_starts_with($stageId, self::ID_PREFIX)) {
            return null;
        }

        $id = substr($stageId, strlen(self::ID_PREFIX));

        return preg_match('/^[1-9][0-9]{0,17}\z/', $id) === 1 ? (int) $id : null;
    }

    /**
     * How the pipeline shows and judges it. Checking a component reads
     * the request alone, in memory.
     */
    public function describe(): StageDescription
    {
        return new StageDescription(
            id: $this->stageId(),
            name: $this->name,
            description: $this->description,
            kind: StageKind::Custom,
            verdicts: [$this->action->verdict()],
            cost: StageCost::Memory,
        );
    }

    /**
     * Whether a request meets the conditions, read the safe way for what
     * the component does. A path with "//", "." or ".." inside reads
     * two ways (RequestPath): the router may send "/x/../webhooks" to a
     * route of its own, while the resolved path is "/webhooks". So:
     *
     * - a component that allows lets a request through only when its
     *   conditions hold on both readings, so "/x/../webhooks" cannot
     *   borrow an allow written for "/webhooks";
     * - one that denies or challenges blocks it when they hold on
     *   either, so "/x/../admin" is still blocked by a deny on "/admin".
     *
     * A negated path condition follows: a deny on "POST and not /api/*"
     * blocks "POST /login/../api/x", which reads "/login/../api/x" to the
     * router. A path that reads one way is checked once.
     */
    public function matches(Visitor $visitor): bool
    {
        $resolved = $this->meets($visitor, $visitor->normalizedPath);

        if ($visitor->routerPath === $visitor->normalizedPath) {
            return $resolved;
        }

        return $this->action === ComponentAction::Allow
            ? $resolved && $this->meets($visitor, $visitor->routerPath)
            : $resolved || $this->meets($visitor, $visitor->routerPath);
    }

    private function meets(Visitor $visitor, string $path): bool
    {
        foreach ($this->conditions as $condition) {
            $holds = $condition->matches($visitor, $path);

            if ($this->match === ComponentMatch::Any && $holds) {
                return true;
            }

            if ($this->match === ComponentMatch::All && ! $holds) {
                return false;
            }
        }

        return $this->match === ComponentMatch::All;
    }
}
