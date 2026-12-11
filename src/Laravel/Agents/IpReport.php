<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Shieldon\Core\Contracts\Clock;
use Shieldon\Core\Contracts\LogRepository;
use Shieldon\Core\Contracts\RuleRepository;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Core\Logs\LogEntry;
use Shieldon\Core\Logs\LogQuery;
use Shieldon\Core\Rules\Rule;
use Shieldon\Laravel\Http\Panel\Json;

/**
 * Where an address stands, for the MCP tools check_ip and explain_ip:
 * its stored rule, whether a key may ban it (BanGuard), and, to explain
 * a block, what the log holds for it. Reads only.
 */
final readonly class IpReport
{
    /** Log entries explain() shows. */
    public const RECENT = 10;

    public function __construct(
        private RuleRepository $rules,
        private LogRepository $logs,
        private BanGuard $guard,
        private Clock $clock,
    ) {}

    /**
     * @param  string  $ip  Canonical.
     * @return array<string, mixed>
     */
    public function check(string $ip): array
    {
        $now = $this->clock->now();
        $rule = $this->rules->find($ip);
        $refusal = $this->guard->refusal($ip);

        return [
            'ip' => $ip,
            'state' => self::state($rule),
            'rule' => $rule === null ? null : Json::rule($rule, $now),
            // Why no key may ban it; null when one may.
            'never_banned_by_keys' => $refusal?->value,
            'never_banned_because' => $refusal?->message($ip),
        ];
    }

    /**
     * Why $ip is blocked, or why not: check() with the most recent log
     * entries for it and a sentence that sums them up.
     *
     * @param  string  $ip  Canonical.
     * @return array<string, mixed>
     */
    public function explain(string $ip): array
    {
        $rule = $this->rules->find($ip);
        $recent = $this->logs->query(new LogQuery(ip: $ip, limit: self::RECENT));
        $logged = $this->logs->count(new LogQuery(ip: $ip));

        return [
            ...$this->check($ip),
            'explanation' => self::sentence($ip, $rule, $recent[0] ?? null, $logged),
            'logged' => $logged,
            'recent' => array_map(Json::log(...), $recent),
        ];
    }

    /**
     * RuleRepository::find() returns active rules only.
     */
    private static function state(?Rule $rule): string
    {
        return match (true) {
            $rule === null => 'none',
            $rule->type === RuleType::Allow => 'allowed',
            $rule->type === RuleType::Deny => 'banned',
            default => 'temporarily_banned',
        };
    }

    private static function sentence(string $ip, ?Rule $rule, ?LogEntry $last, int $logged): string
    {
        $until = $rule?->expiresAt === null ? 'for good' : 'until '.Json::time($rule->expiresAt);
        $since = $rule === null ? '' : Json::time($rule->createdAt);

        $standing = match (self::state($rule)) {
            'none' => sprintf('%s has no stored rule: each request is judged by the lists and filters as it comes.', $ip),
            'allowed' => sprintf('%s is allowed since %s, %s: the firewall lets it through.', $ip, $since, $until),
            'banned' => sprintf('%s is banned (%s) since %s, %s: every request is refused.', $ip, $rule?->reason->value, $since, $until),
            default => sprintf('%s is banned for a while by the firewall itself (%s) since %s, %s; solving the CAPTCHA lifts it.', $ip, $rule?->reason->value, $since, $until),
        };

        if ($last === null) {
            return $standing.' The log holds nothing for it.';
        }

        return $standing.sprintf(
            ' The log holds %d %s for it; the last, at %s, was %s%s for %s %s.',
            $logged,
            $logged === 1 ? 'entry' : 'entries',
            Json::time($last->occurredAt),
            $last->action->value,
            $last->reason === null ? '' : ' ('.$last->reason->value.')',
            $last->method,
            $last->path,
        );
    }
}
