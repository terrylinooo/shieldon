<?php

declare(strict_types=1);

namespace Shieldon\Core\Alerts;

use Shieldon\Core\Enums\AlertKind;

/**
 * A message to administrators, already worded, for any channel.
 *
 * AlertComposer writes them from the firewall's events; each AlertSender
 * formats them for its channel.
 */
final readonly class Alert
{
    /**
     * @param  AlertKind|null  $kind  The kind of ban it is about; null for a test or another message of your own.
     * @param  string  $subject  One line that says what happened.
     * @param  string  $intro  A sentence or two of explanation.
     * @param  array<string, string>  $details  Labels and values, in order.
     * @param  string|null  $ip  The address the alert is about, if any.
     */
    public function __construct(
        public ?AlertKind $kind,
        public string $subject,
        public string $intro,
        public array $details = [],
        public ?string $ip = null,
    ) {}

    /**
     * The alert as plain text: the subject, the intro, then one
     * "label: value" line per detail.
     */
    public function text(): string
    {
        return implode("\n", [$this->subject, $this->intro, ...$this->detailLines()]);
    }

    /**
     * @return list<string>
     */
    public function detailLines(): array
    {
        $lines = [];

        foreach ($this->details as $label => $value) {
            $lines[] = $label.': '.$value;
        }

        return $lines;
    }
}
