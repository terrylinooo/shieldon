<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Enums;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Shieldon\Core\Actions\BanIp as BanAction;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Laravel\Agents\AgentRequests;
use Shieldon\Laravel\Http\Panel\LogController;
use Shieldon\Laravel\Http\Panel\RuleController;
use Shieldon\Laravel\Mcp\ShieldonTool;
use Shieldon\Laravel\Mcp\Tools;

/**
 * The tools of the MCP server, in the order it lists them: the one list
 * the server (ShieldonServer), the panel's "Connect an AI agent" card and
 * its API docs read, so a tool, its title, description, input schema and
 * scopes are written once. The value is the tool's name.
 *
 * Naming a class here loads nothing, so the panel can list the tools and
 * their schemas even when laravel/mcp, which the tool classes extend, is
 * not installed.
 */
enum McpTool: string
{
    /** What the server tells an agent when it connects. */
    public const INSTRUCTIONS = <<<'MARKDOWN'
        Shieldon is the web application firewall of this site. Use these tools to see what it
        blocks and why, and, when the key allows, to ban or unban an address or push the bans to
        the edge firewalls.

        - Read first: get_dashboard, search_logs, list_rules, check_ip, explain_ip, get_edge_status.
        - Every write tool (ban_ip, unban_ip, sync_edge) takes "dry_run": true to show what it
          would do without doing it. Use it before a real call, and give a "note" saying why.
        - Some keys need a person's approval for every write: the answer is then "pending", and
          nothing happens until someone approves it in the panel. Do not ask again.
        - Some addresses can never be banned with a key: private and reserved ranges, the
          server's own addresses, allowed addresses and verified search engine crawlers. Each key
          also has a limit of bans an hour. A refusal says which; do not try to work around it.
        MARKDOWN;

    case GetDashboard = 'get_dashboard';
    case SearchLogs = 'search_logs';
    case ListRules = 'list_rules';
    case CheckIp = 'check_ip';
    case ExplainIp = 'explain_ip';
    case GetEdgeStatus = 'get_edge_status';
    case BanIp = 'ban_ip';
    case UnbanIp = 'unban_ip';
    case SyncEdge = 'sync_edge';

    /**
     * The scopes a key needs for it.
     *
     * @return list<string>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::GetDashboard => ['dashboard:view'],
            self::SearchLogs => ['logs:view'],
            self::ListRules, self::CheckIp => ['rules:view'],
            self::ExplainIp => ['rules:view', 'logs:view'],
            self::GetEdgeStatus => ['edge:view'],
            self::BanIp => [AgentWrite::BanIp->permission()],
            self::UnbanIp => [AgentWrite::UnbanIp->permission()],
            self::SyncEdge => [AgentWrite::SyncEdge->permission()],
        };
    }

    /**
     * The change it makes, or null for a tool that only reads.
     */
    public function write(): ?AgentWrite
    {
        return AgentWrite::tryFrom($this->value);
    }

    /**
     * @return class-string<ShieldonTool>
     */
    public function tool(): string
    {
        return match ($this) {
            self::GetDashboard => Tools\GetDashboard::class,
            self::SearchLogs => Tools\SearchLogs::class,
            self::ListRules => Tools\ListRules::class,
            self::CheckIp => Tools\CheckIp::class,
            self::ExplainIp => Tools\ExplainIp::class,
            self::GetEdgeStatus => Tools\GetEdgeStatus::class,
            self::BanIp => Tools\BanIp::class,
            self::UnbanIp => Tools\UnbanIp::class,
            self::SyncEdge => Tools\SyncEdge::class,
        };
    }

    public function title(): string
    {
        return match ($this) {
            self::GetDashboard => 'Get the dashboard',
            self::SearchLogs => 'Search the firewall log',
            self::ListRules => 'List the rules',
            self::CheckIp => 'Check an IP address',
            self::ExplainIp => 'Explain why an IP address is blocked',
            self::GetEdgeStatus => 'Get the edge firewalls\' status',
            self::BanIp => 'Ban an IP address',
            self::UnbanIp => 'Lift the ban of an IP address',
            self::SyncEdge => 'Sync the edge firewalls',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::GetDashboard => 'How much the firewall blocked in the last day and the last days, the rules it holds, and how it is set up (its switch, stages, CAPTCHA, ban length). Needs dashboard:view.',
            self::SearchLogs => 'What the firewall did to visitors, newest first: the address, the action (deny, challenge, queue), the reason, the request and when, with filters and pages. Needs logs:view.',
            self::ListRules => 'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.',
            self::CheckIp => 'Where an IP address stands: allowed, banned, banned for a while by the firewall, or no rule; and whether a key may ban it at all (private and reserved ranges, the server\'s own addresses, allowed addresses and verified crawlers never are). Needs rules:view.',
            self::ExplainIp => 'Why an IP address was blocked: its rule (a ban by a person, or the firewall\'s own temporary ban and the filter that set it), since when and until when, and the most recent log entries for it, summed up in a sentence. Needs rules:view and logs:view.',
            self::GetEdgeStatus => 'The edge firewalls (Cloudflare, AWS WAF, Google Cloud Armor, Azure WAF) the permanent bans are pushed to: which are on, whether they only rehearse (dry run), problems with their setup, and what the last sync of each added, removed and kept off. Never a credential. Needs edge:view.',
            self::BanIp => 'Ban an IP address: every request from it is refused, for "seconds" or for good, and the ban is pushed to the edge firewalls. Only an address with no rule yet. Never a private or reserved range, the server\'s own addresses, an allowed address or a verified crawler, and only so many bans an hour per key. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:create.',
            self::UnbanIp => 'Lift the ban of an IP address, a person\'s or the firewall\'s own, and start its filter counts over unless reset_counters is false. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs rules:delete.',
            self::SyncEdge => 'Queue a sync of the permanent bans to the edge firewalls now, as the panel\'s Sync button does, unless one is queued already. Try it with dry_run first. With a key whose writes need approval, it waits for a person to approve it. Needs edge:sync.',
        };
    }

    /**
     * Its input: what laravel/mcp turns into the tool's inputSchema, and
     * what the panel's API docs show.
     *
     * @return array<string, Type>
     */
    public function schema(JsonSchema $schema): array
    {
        $ip = static fn () => $schema->string()->description('The IPv4 or IPv6 address.');
        $note = static fn () => $schema->string()->max(AgentRequests::MAX_NOTE)->description('Why: shown to the person who approves it.');
        $dryRun = static fn () => $schema->boolean()->description('Only say what would happen.');

        return match ($this) {
            self::GetDashboard, self::GetEdgeStatus => [],
            self::SearchLogs => [
                'ip' => $schema->string()->description('Only this IP address.'),
                'action' => $schema->string()->enum(array_map(static fn (Action $action): string => $action->value, Action::cases()))->description('Only this action.'),
                'reason' => $schema->string()->enum(array_map(static fn (Reason $reason): string => $reason->value, Reason::cases()))->description('Only this reason.'),
                'since' => $schema->string()->description('From this ISO 8601 time on, such as 2026-12-01T00:00:00Z.'),
                'until' => $schema->string()->description('Before this ISO 8601 time.'),
                'page' => $schema->integer()->min(1)->description('The page, from 1.'),
                'per_page' => $schema->integer()->min(1)->max(LogController::MAX_PER_PAGE)->description('Entries a page, 25 by default.'),
            ],
            self::ListRules => [
                'ip' => $schema->string()->description('Only the rule of this IP address.'),
                'type' => $schema->string()->enum(array_map(static fn (RuleType $type): string => $type->value, RuleType::cases()))->description('Only rules of this type.'),
                'page' => $schema->integer()->min(1)->description('The page, from 1.'),
                'per_page' => $schema->integer()->min(1)->max(RuleController::MAX_PER_PAGE)->description('Rules a page, 25 by default.'),
            ],
            self::CheckIp, self::ExplainIp => ['ip' => $ip()->required()],
            self::BanIp => [
                'ip' => $ip()->required(),
                'seconds' => $schema->integer()->min(1)->max(BanAction::MAX_SECONDS)->description('How long the ban lasts; leave it out for good.'),
                'note' => $note(),
                'dry_run' => $dryRun(),
            ],
            self::UnbanIp => [
                'ip' => $ip()->required(),
                'reset_counters' => $schema->boolean()->description('Start the filters\' counts for it over (the default), so it is not challenged again at once.'),
                'note' => $note(),
                'dry_run' => $dryRun(),
            ],
            self::SyncEdge => [
                'note' => $note(),
                'dry_run' => $dryRun(),
            ],
        };
    }
}
