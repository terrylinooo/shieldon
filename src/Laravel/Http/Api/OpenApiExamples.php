<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Api;

use Shieldon\Laravel\Captcha\CaptchaManager;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Http\Panel\Json;

/**
 * The examples of the OpenAPI document (OpenApi): one answer of each
 * endpoint and each shared error, as the API writes them, told as one
 * story at 2026-12-01T08:30:00Z. A key named "deploy-bot" has just banned
 * 203.0.113.7 for a sqlmap probe; Cloudflare held 40 bans after its last
 * sync and Azure was just switched on with a bad subscription id. The
 * counts agree across endpoints: 41 permanent bans (40 pushed, one in
 * never_block), 57 rules in all, the daily counts adding up to the week's.
 * No address banned or challenged here is in the allow list
 * (2001:db8:1::/48); never_block holds 192.0.2.10, the one ban kept off
 * the edge.
 *
 * Addresses are those set aside for documentation (RFC 5737, RFC 3849).
 * Each example matches its schema and the shape the endpoint answers
 * with; tests check both (ApiDocsTest, RestApiTest).
 */
final class OpenApiExamples
{
    public const NOW = '2026-12-01T08:30:00+00:00';

    /** Why Azure cannot be used, as EdgeSetup::describe() says it. */
    private const AZURE_PROBLEM = 'The Azure subscription id must be a GUID. (shieldon.edge.providers.azure.subscription_id)';

    /**
     * @return array<string, mixed>
     */
    public static function key(): array
    {
        $scopes = ['dashboard:view', 'rules:view', 'rules:create', 'logs:view', 'edge:view'];

        return ['data' => [
            'id' => 'k3v9x2m8q4w7p1z6',
            'name' => 'deploy-bot',
            'account' => ['id' => 1, 'username' => 'admin'],
            'scopes' => $scopes,
            'permissions' => $scopes,
            'allowed_ips' => ['198.51.100.0/24'],
            'rate_limit' => 60,
            'requires_approval' => false,
            'bans_per_hour' => 20,
            'expires_at' => '2027-01-31T09:15:00+00:00',
            'created_at' => '2026-11-02T09:15:00+00:00',
        ]];
    }

    /**
     * The start of the document, its sections shortened.
     *
     * @return array<string, mixed>
     */
    public static function openApi(): array
    {
        return [
            'openapi' => '3.1.0',
            'info' => ['title' => 'Shieldon REST API', 'version' => OpenApi::VERSION],
            'servers' => [['url' => 'https://example.com/shieldon/api/v1']],
            'security' => [['apiKey' => []]],
            'tags' => [['name' => 'key', 'description' => 'The key in use.']],
            'paths' => ['/key' => ['get' => ['tags' => ['key'], 'operationId' => 'getKey']]],
            'components' => ['securitySchemes' => ['apiKey' => ['type' => 'http', 'scheme' => 'bearer']]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function dashboard(): array
    {
        $daily = [198, 241, 305, 276, 233, 275, 252];

        return [
            'stats' => [
                'generated_at' => self::NOW,
                'days' => 7,
                'rules' => ['allow' => 4, 'deny' => 41, 'temporary_deny' => 12],
                'last_day' => ['allow' => 0, 'deny' => 38, 'challenge' => 214, 'queue' => 0],
                'period' => ['allow' => 0, 'deny' => 263, 'challenge' => 1517, 'queue' => 0],
                'daily' => array_map(static fn (int $day, int $count): array => [
                    'since' => sprintf('2026-11-%02dT08:30:01+00:00', 24 + $day),
                    'count' => $count,
                ], array_keys($daily), $daily),
            ],
            'status' => [
                'enabled' => true,
                'stages' => ['IpRule', 'RuleListRule', 'TrustedBotRule', 'UserAgentRule', 'HeaderRule', 'FrequencyFilter'],
                'captcha_driver' => 'image',
                'temporary_ban_seconds' => 3600,
                'escalation' => true,
                'logs' => true,
            ],
        ];
    }

    /**
     * The ban the key just made, as it is stored.
     *
     * @return array<string, mixed>
     */
    public static function ban(): array
    {
        return self::rule('203.0.113.7', 'deny', 'manual_ban', self::NOW);
    }

    /**
     * @return array<string, mixed>
     */
    public static function rules(): array
    {
        return [
            'data' => [
                [...self::ban(), 'edge' => ['state' => 'pending', 'reason' => null, 'providers' => ['cloudflare' => 'pending', 'azure' => 'pending']]],
                [
                    ...self::rule('198.51.100.24', 'temporary_deny', 'minutely_limit', '2026-12-01T08:12:40+00:00', '2026-12-01T09:12:40+00:00', 2560, 3, '2026-12-01T08:27:15+00:00'),
                    'edge' => null,
                ],
                [...self::rule('2001:db8::1', 'allow', 'ip_allowed', '2026-11-18T03:05:00+00:00'), 'edge' => null],
            ],
            'meta' => self::paging(57, 1, 3),
        ];
    }

    /**
     * POST rules: a ban for a day.
     *
     * @return array<string, mixed>
     */
    public static function createdRule(): array
    {
        return ['data' => self::rule('203.0.113.7', 'deny', 'manual_ban', self::NOW, '2026-12-02T08:30:00+00:00', 86400)];
    }

    /**
     * @return array<string, mixed>
     */
    public static function logs(): array
    {
        return [
            'data' => [
                [
                    'id' => 48213,
                    'ip' => '198.51.100.24',
                    'action' => 'challenge',
                    'reason' => 'minutely_limit',
                    'detail' => null,
                    'method' => 'GET',
                    'path' => '/search',
                    'user_agent' => 'Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0',
                    'occurred_at' => '2026-12-01T08:12:40+00:00',
                ],
                [
                    'id' => 48212,
                    'ip' => '203.0.113.7',
                    'action' => 'deny',
                    'reason' => 'user_agent_denied',
                    'detail' => 'sqlmap',
                    'method' => 'POST',
                    'path' => '/login',
                    'user_agent' => 'sqlmap/1.8.11#stable (https://sqlmap.org)',
                    'occurred_at' => '2026-12-01T08:05:31+00:00',
                ],
            ],
            'meta' => self::paging(1284, 1, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function edge(): array
    {
        return [
            'drivers' => ['cloudflare', 'azure'],
            'dry_run' => false,
            'max_entries' => 1000,
            'problems' => ['azure' => self::AZURE_PROBLEM],
            'syncs' => [self::sync()],
            'trusted_proxy' => 'cloudflare',
        ];
    }

    /**
     * Cloudflare read, and Azure, whose settings are wrong.
     *
     * @return array<string, array{summary: string, value: array<string, mixed>}>
     */
    public static function edgeTests(): array
    {
        return [
            'ok' => ['summary' => 'The provider\'s list was read.', 'value' => ['ok' => true, 'provider' => EdgeSetup::DRIVERS['cloudflare'], 'held' => 40]],
            'failed' => ['summary' => 'It could not be read.', 'value' => ['ok' => false, 'provider' => EdgeSetup::DRIVERS['azure'], 'message' => self::AZURE_PROBLEM]],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function edgeSync(): array
    {
        return ['queued' => true, 'dry_run' => false];
    }

    /**
     * Cloudflare's held entries, two a page: one the next sync keeps, one
     * it takes off because its ban was lifted.
     *
     * @return array<string, mixed>
     */
    public static function blocklist(): array
    {
        return [
            'data' => [
                [
                    'cidr' => '198.51.100.77/32',
                    'address' => '198.51.100.77',
                    'status' => 'kept',
                    'reason' => null,
                    'rule' => self::rule('198.51.100.77', 'deny', 'manual_ban', '2026-11-28T16:41:09+00:00'),
                ],
                ['cidr' => '192.0.2.15/32', 'address' => '192.0.2.15', 'status' => 'removing', 'reason' => 'no_ban', 'rule' => null],
            ],
            'meta' => [
                ...self::paging(40, 1, 2),
                'name' => 'cloudflare',
                'provider' => EdgeSetup::DRIVERS['cloudflare'],
                'view' => 'held',
                'counts' => ['held' => 40, 'pending' => 1, 'excluded' => 1, 'removing' => 1],
                'over_cap' => 0,
                'max_entries' => 1000,
                'dry_run' => false,
                'sync_on_change' => true,
                'sync_queued' => false,
                'sync' => self::sync(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public static function edgeBan(): array
    {
        return ['data' => self::ban(), 'sync_on_change' => true];
    }

    /**
     * With keep_ban false: one ban lifted, one address that had none. With
     * keep_ban true: the ban kept, the address added to never_block after
     * the one address it held.
     *
     * @return array<string, array{summary: string, value: array<string, mixed>}>
     */
    public static function edgeRemoves(): array
    {
        return [
            'lifted' => ['summary' => 'With keep_ban false: the bans lifted.', 'value' => ['lifted' => ['198.51.100.77'], 'missing' => ['192.0.2.15'], 'sync_on_change' => true]],
            'kept_off' => ['summary' => 'With keep_ban true: the addresses kept off the edge.', 'value' => [
                'kept_off' => ['198.51.100.77'],
                'never_block' => ['192.0.2.10', '198.51.100.77'],
                'sync_on_change' => true,
            ]],
        ];
    }

    /**
     * Some of the settings; the endpoint lists every one a key may see,
     * by key.
     *
     * @return array<string, mixed>
     */
    public static function settings(): array
    {
        $setting = static fn (string $key, string $type, mixed $value, mixed $default, bool $stored, ?int $min = null, array $choices = [], array $suggestions = [], ?string $stage = null): array => [
            'key' => $key,
            'type' => $type,
            'min' => $min,
            'max' => null,
            'choices' => $choices,
            'suggestions' => $suggestions,
            'value' => $value,
            'default' => $default,
            'stored' => $stored,
            'stage' => $stage,
        ];

        return ['settings' => [
            $setting('bans.temporary_seconds', 'nullable_int', 3600, 3600, false, 1, stage: 'rule_list'),
            $setting('captcha.driver', 'string', 'image', 'image', false, null, CaptchaManager::BUILT_IN),
            $setting('edge.drivers', 'names', ['cloudflare', 'azure'], [], true, null, [], array_keys(EdgeSetup::DRIVERS)),
            $setting('rules.ip.allow', 'ip_ranges', ['2001:db8:1::/48'], [], true, stage: 'ip'),
        ]];
    }

    /**
     * @return array<string, mixed>
     */
    public static function audit(): array
    {
        return [
            'data' => [
                [
                    'id' => 312,
                    'actor' => ['type' => 'api_key', 'id' => 'k3v9x2m8q4w7p1z6', 'name' => 'deploy-bot (admin)'],
                    'event' => 'rules.create',
                    'resource' => 'rules',
                    'target' => '203.0.113.7',
                    'before' => null,
                    'after' => ['type' => 'deny', 'reason' => 'manual_ban', 'expires_at' => null],
                    'ip' => '198.51.100.4',
                    'user_agent' => 'curl/8.11.1',
                    'created_at' => self::NOW,
                ],
                [
                    'id' => 311,
                    'actor' => ['type' => 'account', 'id' => '1', 'name' => 'admin'],
                    'event' => 'settings.update',
                    'resource' => 'settings',
                    'target' => 'edge.drivers',
                    'before' => ['edge.drivers' => ['cloudflare']],
                    'after' => ['edge.drivers' => ['cloudflare', 'azure']],
                    'ip' => '192.0.2.44',
                    'user_agent' => 'Mozilla/5.0 (Macintosh; Intel Mac OS X 14_7) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Safari/605.1.15',
                    'created_at' => '2026-12-01T07:58:02+00:00',
                ],
            ],
            'meta' => self::paging(312, 1, 2),
        ];
    }

    /**
     * A few rows of each section.
     *
     * @return array<string, mixed>
     */
    public static function system(): array
    {
        $row = static fn (string $id, mixed $value, string $kind = 'text', ?string $config = null, ?string $env = null, ?string $page = null, bool $stored = false, ?string $command = null): array => [
            'id' => $id,
            'value' => $value,
            'kind' => $kind,
            'config' => $config,
            'env' => $env,
            'page' => $page,
            'stored' => $stored,
            'command' => $command,
        ];

        return [
            'install' => [
                $row('shieldon', '3.0.0'),
                $row('php', '8.4.15'),
                $row('app_key', true, 'secret', 'app.key', 'APP_KEY'),
                $row('routes_cached', true, 'bool', command: 'php artisan route:cache'),
            ],
            'features' => [
                $row('rest_api', 'available', 'status', 'shieldon.api.enabled', 'SHIELDON_API_ENABLED'),
                $row('captcha_driver', 'image', 'text', 'shieldon.captcha.driver', 'SHIELDON_CAPTCHA_DRIVER', 'settings'),
                $row('pipeline', '6 of 11', 'text', 'shieldon.stages', page: 'components', stored: true),
                $row('pipeline_overrides', 'on: session_limit; off: rdns', 'text', 'shieldon.stages', page: 'components', stored: true, command: 'php artisan shieldon:pipeline --reset'),
                $row('edge_azure', 'incomplete', 'status', page: 'edge'),
            ],
            'variables' => [
                $row('SHIELDON_EDGE_DRIVERS', 'cloudflare, azure', 'text', 'shieldon.edge.drivers', 'SHIELDON_EDGE_DRIVERS', 'edge', true),
                $row('SHIELDON_EDGE_CLOUDFLARE_API_TOKEN', true, 'secret', 'shieldon.edge.providers.cloudflare.api_token', 'SHIELDON_EDGE_CLOUDFLARE_API_TOKEN', 'edge', true),
            ],
            'storage' => [
                ['id' => 'counters', 'type' => 'cache', 'store' => 'redis', 'driver' => 'redis', 'table' => null, 'class' => null, 'status' => 'shared', 'config' => 'shieldon.counters.cache_store'],
                ['id' => 'rules', 'type' => 'database', 'store' => 'mysql', 'driver' => 'mysql', 'table' => 'shieldon_rules', 'class' => null, 'status' => 'database', 'config' => 'shieldon.database.connection'],
            ],
            'health' => [
                'network' => false,
                'counts' => ['ok' => 14, 'warn' => 0, 'fail' => 1, 'skip' => 2],
                'checks' => [
                    ['label' => 'Settings (config/shieldon.php and stored settings)', 'status' => 'ok', 'detail' => 'valid'],
                    ['label' => 'Table shieldon_rules (rules)', 'status' => 'ok', 'detail' => 'ready'],
                    ['label' => 'Edge firewalls', 'status' => 'ok', 'detail' => 'cloudflare, azure'],
                    ['label' => 'Edge azure', 'status' => 'fail', 'detail' => self::AZURE_PROBLEM],
                ],
            ],
            'config_file' => 'config/shieldon.php',
        ];
    }

    /**
     * The shared errors, by the name of their response.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function errors(): array
    {
        $error = static fn (string $code, string $message, array $more = []): array => ['error' => ['code' => $code, 'message' => $message, ...$more]];

        return [
            'Unauthenticated' => $error('unauthenticated', 'A valid API key is needed: "Authorization: Bearer shd_...".'),
            'Forbidden' => $error('forbidden', 'You do not have permission to do this.', ['permission' => 'audit:view']),
            'NotFound' => $error('not_found', 'Not Found'),
            'Conflict' => $error('conflict', '203.0.113.7 already has a rule.'),
            'Invalid' => $error('invalid', 'The selected type is invalid. (and 1 more error)', ['fields' => [
                'type' => ['The selected type is invalid.'],
                'seconds' => ['The seconds field must be at least 1.'],
            ]]),
            'Throttled' => $error('throttled', 'Too many requests. Try again in 42 seconds.', ['retry_after' => 42]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function sync(): array
    {
        return [
            'name' => 'cloudflare',
            'provider' => EdgeSetup::DRIVERS['cloudflare'],
            'synced_at' => '2026-12-01T08:00:12+00:00',
            'succeeded' => true,
            'added' => 2,
            'removed' => 1,
            'unchanged' => 38,
            'duplicates' => 0,
            'excluded' => ['never_block' => 1],
            'over_cap' => 0,
            'held' => 40,
            'error' => null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function rule(
        string $ip,
        string $type,
        string $reason,
        string $createdAt,
        ?string $expiresAt = null,
        ?int $secondsLeft = null,
        int $attempts = 0,
        ?string $lastAttemptAt = null,
    ): array {
        return [
            'ip' => $ip,
            'type' => $type,
            'reason' => $reason,
            'created_at' => $createdAt,
            'expires_at' => $expiresAt,
            'seconds_left' => $secondsLeft,
            'attempts' => $attempts,
            'last_attempt_at' => $lastAttemptAt,
        ];
    }

    /**
     * @return array{total: int, page: int, per_page: int, last_page: int}
     */
    private static function paging(int $total, int $page, int $perPage): array
    {
        return Json::paging($total, $page, $perPage);
    }
}
