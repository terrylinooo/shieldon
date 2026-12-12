<?php

declare(strict_types=1);

namespace Shieldon\Laravel\System;

use Closure;
use Shieldon\Core\Alerts\InvalidAlertSetting;
use Shieldon\Core\Edge\InvalidEdgeSetting;
use Shieldon\Core\Settings\InvalidSetting;
use Shieldon\Core\Settings\UnreadableSecret;
use Shieldon\Laravel\Enums\HealthStatus;
use Shieldon\Laravel\Support\InvalidConfig;
use Throwable;

/**
 * The lines of one run of the doctor, in the order they were checked.
 *
 * Text from outside (an exception's message, a provider's error) can
 * quote a credential, so it goes through quote(): with a redaction set,
 * the secrets in it are replaced. The doctor's own words (fixed text,
 * names, numbers, HealthFailure messages and the messages of a setting
 * that does not validate) are never touched, so a
 * password that is an ordinary word ("shieldon") neither garbles them
 * nor gives itself away by where it was replaced.
 */
final class HealthReport
{
    /** @var list<HealthCheck> */
    private array $checks = [];

    /**
     * @param  (Closure(string): string)|null  $redact
     */
    public function __construct(private readonly ?Closure $redact = null) {}

    /**
     * Text from outside the doctor, redacted when a redaction is set.
     */
    public function quote(string $text): string
    {
        return $this->redact === null ? $text : ($this->redact)($text);
    }

    /**
     * What $e says: as is when it is the doctor's own words (a
     * HealthFailure) or a setting's validation message (InvalidConfig,
     * InvalidSetting, InvalidEdgeSetting, InvalidAlertSetting,
     * UnreadableSecret), which names the setting and never quotes a
     * credential; quoted otherwise.
     */
    public function says(Throwable $e): string
    {
        $own = $e instanceof HealthFailure
            || $e instanceof InvalidConfig
            || $e instanceof InvalidSetting
            || $e instanceof InvalidEdgeSetting
            || $e instanceof InvalidAlertSetting
            || $e instanceof UnreadableSecret;

        return $own ? $e->getMessage() : $this->quote($e->getMessage());
    }

    public function add(string $label, HealthStatus $status, string $detail): void
    {
        $this->checks[] = new HealthCheck($label, $status, $detail);
    }

    /**
     * Run a check and add its line. A check that needs something already
     * failed is skipped with $skip as the reason. A failure's message is
     * shown as says() reads it.
     *
     * @param  Closure(): string  $check  Returns a short detail; throws on failure.
     */
    public function check(string $label, Closure $check, ?string $skip = null): bool
    {
        if ($skip !== null) {
            $this->add($label, HealthStatus::Skip, $skip);

            return false;
        }

        try {
            $this->add($label, HealthStatus::Ok, $check());

            return true;
        } catch (Throwable $e) {
            $this->add($label, HealthStatus::Fail, $this->says($e));

            return false;
        }
    }

    /**
     * @return list<HealthCheck>
     */
    public function checks(): array
    {
        return $this->checks;
    }

    public function failed(): bool
    {
        foreach ($this->checks as $check) {
            if ($check->status === HealthStatus::Fail) {
                return true;
            }
        }

        return false;
    }

    /**
     * How many lines have each status, every status listed.
     *
     * @return array<string, int>
     */
    public function counts(): array
    {
        $counts = array_fill_keys(array_map(static fn (HealthStatus $status): string => $status->value, HealthStatus::cases()), 0);

        foreach ($this->checks as $check) {
            $counts[$check->status->value]++;
        }

        return $counts;
    }
}
