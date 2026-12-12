<?php

declare(strict_types=1);

namespace Shieldon\Core\Inspection;

use InvalidArgumentException;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\StageCost;
use Shieldon\Core\Enums\StageKind;

/**
 * What a stage of the inspection pipeline is: its id, its name and an
 * explanation for people, and what the order judge needs to know about
 * it (its kind, the verdicts it can return and its cost).
 *
 * A stage that does not describe itself (a plain Stage) gets forClass():
 * its class name as id and name, and nothing known about what it does.
 */
final readonly class StageDescription
{
    /**
     * The id a DescribedStage may take: lower case letters, digits, "_",
     * "." and "-", starting with a letter. Class names and "component:"
     * ids stay apart from it.
     */
    public const ID = '/^[a-z][a-z0-9_.-]{0,63}\z/';

    /** Any id of the pipeline: a DescribedStage's, a class name, or "component:<n>". */
    public const ANY_ID = '/^[A-Za-z_][A-Za-z0-9_.:\\\\-]{0,190}\z/';

    public const MAX_NAME = 100;

    public const MAX_DESCRIPTION = 2000;

    /**
     * @var list<Action>
     */
    public array $verdicts;

    /**
     * @param  iterable<Action>  $verdicts  The verdicts the stage can return.
     * @param  list<string>  $settings  The settings the stage reads, as prefixes of their keys ("rules.ip."); the panel shows them on the stage's card.
     * @param  array<string, array{name?: string, description?: string}>  $translations  The name and description in other languages, by locale ("zh_TW").
     * @param  bool  $described  False for a plain Stage: nothing is known about its verdicts and cost.
     * @param  bool  $bans  Whether its denies may ask the Firewall to ban the visitor (Verdict::deny(ban: ...)), which the order check warns about below a stage that can allow.
     *
     * @throws InvalidArgumentException when the id, the name or the description does not fit.
     */
    public function __construct(
        public string $id,
        public string $name,
        public string $description = '',
        public StageKind $kind = StageKind::Custom,
        iterable $verdicts = [],
        public ?StageCost $cost = null,
        public array $settings = [],
        public array $translations = [],
        public bool $described = true,
        public bool $bans = false,
    ) {
        if (preg_match(self::ANY_ID, $id) !== 1) {
            throw new InvalidArgumentException(sprintf('"%s" is not a stage id: use letters, digits, "_", ".", ":", "\\" and "-".', $id));
        }

        if (trim($name) === '' || mb_strlen($name) > self::MAX_NAME || mb_strlen($description) > self::MAX_DESCRIPTION) {
            throw new InvalidArgumentException(sprintf(
                'Stage "%s" needs a name of at most %d characters and a description of at most %d.', $id, self::MAX_NAME, self::MAX_DESCRIPTION,
            ));
        }

        $list = [];

        foreach ($verdicts as $verdict) {
            if (! in_array($verdict, $list, true)) {
                $list[] = $verdict;
            }
        }

        $this->verdicts = $list;
    }

    /**
     * What is known of a plain Stage: its class name.
     *
     * @param  class-string  $class
     */
    public static function forClass(string $class): self
    {
        return new self($class, self::shortName($class), described: false);
    }

    /**
     * The class name without its namespace.
     */
    public static function shortName(string $class): string
    {
        $position = strrpos($class, '\\');

        return $position === false ? $class : substr($class, $position + 1);
    }

    public function can(Action $action): bool
    {
        return in_array($action, $this->verdicts, true);
    }

    /**
     * Whether it can deny, challenge or queue a visitor.
     */
    public function blocks(): bool
    {
        return $this->can(Action::Deny) || $this->can(Action::Challenge) || $this->can(Action::Queue);
    }

    /**
     * The name and the description in $locale, falling back to their own.
     *
     * @return array{name: string, description: string}
     */
    public function localized(string $locale): array
    {
        $translation = $this->translations[$locale] ?? [];

        return [
            'name' => $translation['name'] ?? $this->name,
            'description' => $translation['description'] ?? $this->description,
        ];
    }
}
