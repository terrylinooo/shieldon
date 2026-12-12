<?php

declare(strict_types=1);

namespace Shieldon\Core\Pipeline;

use Shieldon\Core\Components\Component;
use Shieldon\Core\Enums\StageSource;
use Shieldon\Core\Inspection\StageDescription;

/**
 * One stage of the pipeline as the Rule components page shows it: what it is,
 * where it comes from, and whether it runs. A PHP stage has its $class;
 * a component built in the panel its $component.
 */
final readonly class PipelineEntry
{
    /**
     * @param  class-string|null  $class
     */
    public function __construct(
        public StageDescription $stage,
        public StageSource $source,
        public bool $enabled,
        public ?string $class = null,
        public ?Component $component = null,
    ) {}

    public function id(): string
    {
        return $this->stage->id;
    }

    public function switched(bool $enabled): self
    {
        return new self($this->stage, $this->source, $enabled, $this->class, $this->component);
    }
}
