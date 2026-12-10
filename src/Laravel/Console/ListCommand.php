<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Console;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Console\Command;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Rules\Rule;
use Shieldon\Core\Rules\RuleType;
use Shieldon\Core\Storage\Paging;

final class ListCommand extends Command
{
    /** @var string */
    protected $signature = 'shieldon:list
        {--type= : Only rules of this type: allow, deny or temporary_deny}
        {--limit=50 : Rules per page}
        {--page=1 : The page to show}';

    /** @var string */
    protected $description = 'List the stored rules (bans and allows), newest first';

    public function handle(RuleRepository $rules): int
    {
        $type = $this->option('type');
        $type = is_string($type) && $type !== '' ? RuleType::tryFrom($type) : null;

        if ($type === null && is_string($this->option('type')) && $this->option('type') !== '') {
            $this->components->error('--type must be allow, deny or temporary_deny.');

            return self::FAILURE;
        }

        $limit = $this->number('limit');
        $page = $this->number('page');

        if ($limit === null || $limit > Paging::MAX_LIMIT || $page === null) {
            $this->components->error(sprintf('--limit must be between 1 and %d, and --page at least 1.', Paging::MAX_LIMIT));

            return self::FAILURE;
        }

        $total = $rules->count($type);
        $list = $rules->list($type, $limit, ($page - 1) * $limit);

        if ($list === []) {
            $this->components->info($total === 0 ? 'There are no rules.' : 'There are no rules on this page.');

            return self::SUCCESS;
        }

        $this->table(
            ['IP', 'Type', 'Reason', 'Created', 'Expires', 'Attempts'],
            array_map(static fn (Rule $rule): array => [
                $rule->ip,
                $rule->type->value,
                $rule->reason->value,
                self::time($rule->createdAt),
                $rule->expiresAt === null ? 'never' : self::time($rule->expiresAt),
                (string) $rule->attempts,
            ], $list),
        );

        $this->line(sprintf('Page %d: rules %d to %d of %d.', $page, ($page - 1) * $limit + 1, ($page - 1) * $limit + count($list), $total));

        return self::SUCCESS;
    }

    private function number(string $option): ?int
    {
        $value = $this->option($option);

        return is_string($value) && preg_match('/^[1-9]\d{0,8}\z/', $value) === 1 ? (int) $value : null;
    }

    /**
     * In the app's time zone, which Laravel makes PHP's default.
     */
    private static function time(DateTimeImmutable $time): string
    {
        return $time->setTimezone(new DateTimeZone(date_default_timezone_get()))->format('Y-m-d H:i:s T');
    }
}
