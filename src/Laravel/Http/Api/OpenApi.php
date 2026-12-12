<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http\Api;

use Shieldon\Core\Actions\BanIp;
use Shieldon\Core\Enums\Action;
use Shieldon\Core\Enums\Reason;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Laravel\Auth\ApiKeys;
use Shieldon\Laravel\Edge\EdgeSetup;
use Shieldon\Laravel\Enums\AuditEvent;
use Shieldon\Laravel\Enums\BanRefusal;
use Shieldon\Laravel\Enums\HealthStatus;
use Shieldon\Laravel\Enums\StorageStatus;
use Shieldon\Laravel\Http\Middleware\ApiResponses;
use Shieldon\Laravel\Http\Panel\EdgeBlocklistController;
use Shieldon\Laravel\Http\Panel\EdgeBlocklistView;

/**
 * The OpenAPI 3.1 document of the REST API v1, served at
 * {panel.path}/api/v1/openapi.json with the site's own server URL and
 * committed as docs/3.x/openapi.json (a test keeps the two equal).
 *
 * Each operation names the permission it needs in
 * "x-shieldon-permission"; a key holds it when it has the scope and its
 * account still holds the permission.
 */
final class OpenApi
{
    public const VERSION = '1.0.0';

    /**
     * @return array<string, mixed>
     */
    public static function document(string $server = '/shieldon/api/v1'): array
    {
        return [
            'openapi' => '3.1.0',
            'info' => [
                'title' => 'Shieldon REST API',
                'version' => self::VERSION,
                'summary' => 'The firewall\'s rules, logs, edge firewalls and audit log, for scripts and agents.',
                'description' => implode("\n\n", [
                    'Every request carries an API key made on the panel\'s API keys screen: `Authorization: Bearer shd_...`. '
                    .'A key holds scopes ("resource:action") its account holds itself, and is checked again on every request: '
                    .'it stops working when revoked, expired, used from an address outside its allow list, or when its account is deleted, '
                    .'and loses a scope as soon as its account does.',
                    'Errors share one shape: `{"error": {"code", "message"}}`, with `fields` on 422, `permission` on 403 and `retry_after` on 429. '
                    .'Each key has a rate limit a minute (`X-RateLimit-Limit`, `X-RateLimit-Remaining`); past it the answer is 429 with `Retry-After`.',
                    'A ban made with a key is refused (422, `refusal` says why) for a private or reserved address, the server\'s own addresses (edge `never_block`), an allowed address or a verified search engine crawler, '
                    .'and past the key\'s bans an hour (429, `refusal`: `limit`). A key whose writes need a person\'s approval only reads here; its writes go through the MCP server, which holds them for approval.',
                    'Every change made with a key is recorded in the audit log under the key\'s name. Times are ISO 8601 in UTC.',
                ]),
                'license' => ['name' => 'MIT', 'identifier' => 'MIT'],
            ],
            'servers' => [['url' => $server]],
            'security' => [['apiKey' => []]],
            'tags' => [
                ['name' => 'key', 'description' => 'The key in use.'],
                ['name' => 'dashboard', 'description' => 'What the firewall stopped lately.'],
                ['name' => 'rules', 'description' => 'Stored allows and bans.'],
                ['name' => 'logs', 'description' => 'Blocked and challenged requests.'],
                ['name' => 'edge', 'description' => 'The edge firewalls: status, sync and blocklists.'],
                ['name' => 'settings', 'description' => 'The settings in force (read only; credentials never shown).'],
                ['name' => 'audit', 'description' => 'Who changed what.'],
                ['name' => 'system', 'description' => 'How the install is set up and whether it is healthy (read only; secrets only "set" or "not set").'],
            ],
            'paths' => self::paths(),
            'components' => [
                'securitySchemes' => [
                    'apiKey' => [
                        'type' => 'http',
                        'scheme' => 'bearer',
                        'description' => 'An API key: "shd_" followed by its id and secret.',
                    ],
                ],
                'parameters' => [
                    'page' => ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'default' => 1]],
                    'per_page' => ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 100, 'default' => 25]],
                    'since' => ['name' => 'since', 'in' => 'query', 'description' => 'ISO 8601, inclusive.', 'schema' => ['type' => 'string', 'examples' => ['2026-12-01T00:00:00+08:00']]],
                    'until' => ['name' => 'until', 'in' => 'query', 'description' => 'ISO 8601, exclusive.', 'schema' => ['type' => 'string']],
                    'ip' => ['name' => 'ip', 'in' => 'path', 'required' => true, 'description' => 'An IPv4 or IPv6 address.', 'schema' => ['type' => 'string']],
                    'provider' => ['name' => 'provider', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string', 'enum' => array_keys(EdgeSetup::DRIVERS)]],
                ],
                'responses' => [
                    'Unauthenticated' => self::errorResponse('No key, or a key that is unknown, revoked, expired, used from an address it does not allow, or whose account is gone.'),
                    'Forbidden' => self::errorResponse('The key lacks the permission (error.permission), or its account does. A key whose writes need a person\'s approval only reads here: a write it holds answers with error.approval_required true; make it through the MCP server, or with a key without approval.'),
                    'NotFound' => self::errorResponse('Not found.'),
                    'Conflict' => self::errorResponse('The address has a rule already.'),
                    'Invalid' => self::errorResponse('The input is refused; error.fields has the messages by input, error.refusal why a ban may not be made with a key.'),
                    'Throttled' => self::errorResponse('Past the key\'s rate limit or its bans an hour (error.refusal "limit"), or too many refused keys from this address; see Retry-After.'),
                ],
                'schemas' => self::schemas(),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function paths(): array
    {
        $paging = [['$ref' => '#/components/parameters/page'], ['$ref' => '#/components/parameters/per_page']];
        $ipInput = ['type' => 'string', 'description' => 'An IPv4 or IPv6 address.'];
        $ruleInput = [
            'type' => ['type' => 'string', 'enum' => [RuleType::Allow->value, RuleType::Deny->value]],
            'seconds' => ['type' => ['integer', 'null'], 'minimum' => 1, 'maximum' => BanIp::MAX_SECONDS, 'description' => 'For how long; null or left out for good.'],
        ];

        return [
            '/key' => [
                'get' => self::operation('key', 'getKey', 'The key in use: its name, scopes and limits.', null, [
                    '200' => self::json(['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/Key']]]),
                ]),
            ],
            '/openapi.json' => [
                'get' => self::operation('key', 'getOpenApi', 'This document.', null, [
                    '200' => self::json(['type' => 'object']),
                ]),
            ],
            '/dashboard' => [
                'get' => self::operation('dashboard', 'getDashboard', 'The dashboard\'s figures and how the firewall is set up.', 'dashboard:view', [
                    '200' => self::json(['type' => 'object', 'properties' => [
                        'stats' => ['$ref' => '#/components/schemas/Stats'],
                        'status' => ['type' => 'object'],
                    ]]),
                ]),
            ],
            '/rules' => [
                'get' => self::operation('rules', 'listRules', 'The stored rules, newest first; ?ip= for one address.', 'rules:view', [
                    '200' => self::page('Rule'),
                ], [
                    ['name' => 'ip', 'in' => 'query', 'schema' => ['type' => 'string']],
                    ['name' => 'type', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => array_map(static fn (RuleType $type): string => $type->value, RuleType::cases())]],
                    ...$paging,
                ]),
                'post' => self::operation('rules', 'createRule', 'Allow or ban an address, for good or for a number of seconds. 409 when it has a rule already.', 'rules:create', [
                    '201' => self::json(['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/Rule']]]),
                    '409' => ['$ref' => '#/components/responses/Conflict'],
                ], [], self::body(['ip' => $ipInput, ...$ruleInput], ['ip', 'type'])),
            ],
            '/rules/{ip}' => [
                'parameters' => [['$ref' => '#/components/parameters/ip']],
                'get' => self::operation('rules', 'getRule', 'The rule of one address.', 'rules:view', [
                    '200' => self::json(['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/Rule']]]),
                    '404' => ['$ref' => '#/components/responses/NotFound'],
                ]),
                'put' => self::operation('rules', 'putRule', 'Store a rule for the address, replacing any it has.', 'rules:update', [
                    '200' => self::json(['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/Rule']]]),
                    '404' => ['$ref' => '#/components/responses/NotFound'],
                ], [], self::body($ruleInput, ['type'])),
                'delete' => self::operation('rules', 'deleteRule', 'Lift a ban or take an allow back. Lifting a ban starts the address\'s filter counts over unless reset_counters is 0.', 'rules:delete', [
                    '204' => ['description' => 'Removed.'],
                    '404' => ['$ref' => '#/components/responses/NotFound'],
                ], [['name' => 'reset_counters', 'in' => 'query', 'schema' => ['type' => 'boolean', 'default' => true]]]),
            ],
            '/logs' => [
                'get' => self::operation('logs', 'listLogs', 'The log of blocked and challenged requests, newest first.', 'logs:view', [
                    '200' => self::page('LogEntry'),
                ], [
                    ['name' => 'ip', 'in' => 'query', 'schema' => ['type' => 'string']],
                    ['name' => 'action', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => array_map(static fn (Action $action): string => $action->value, Action::cases())]],
                    ['name' => 'reason', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => array_map(static fn (Reason $reason): string => $reason->value, Reason::cases())]],
                    ['$ref' => '#/components/parameters/since'],
                    ['$ref' => '#/components/parameters/until'],
                    ...$paging,
                ]),
            ],
            '/edge' => [
                'get' => self::operation('edge', 'getEdge', 'How the edge firewalls are set up and what the last sync of each did. Never a credential.', 'edge:view', [
                    '200' => self::json(['type' => 'object']),
                ]),
            ],
            '/edge/sync' => [
                'post' => self::operation('edge', 'syncEdge', 'Queue a sync of the edge firewalls now. 422 when none is switched on.', 'edge:sync', [
                    '200' => self::json(['type' => 'object', 'properties' => ['queued' => ['type' => 'boolean'], 'dry_run' => ['type' => 'boolean']]]),
                    '422' => ['$ref' => '#/components/responses/Invalid'],
                ]),
            ],
            '/edge/test/{provider}' => [
                'parameters' => [['$ref' => '#/components/parameters/provider']],
                'post' => self::operation('edge', 'testEdge', 'Read the provider\'s list with the saved settings; nothing is changed. A failure is "ok": false with a safe message.', 'edge:test', [
                    '200' => self::json(['type' => 'object', 'properties' => [
                        'ok' => ['type' => 'boolean'],
                        'provider' => ['type' => 'string'],
                        'held' => ['type' => 'integer'],
                        'message' => ['type' => 'string'],
                    ]]),
                    '404' => ['$ref' => '#/components/responses/NotFound'],
                ]),
            ],
            '/edge/blocklist/{provider}' => [
                'parameters' => [['$ref' => '#/components/parameters/provider']],
                'get' => self::operation('edge', 'getBlocklist', 'What the provider holds after its last sync, or the bans pending or kept off it.', 'edge:view', [
                    '200' => self::json(['type' => 'object', 'properties' => ['data' => ['type' => 'array', 'items' => ['type' => 'object']], 'meta' => ['type' => 'object']]]),
                    '404' => ['$ref' => '#/components/responses/NotFound'],
                ], [
                    ['name' => 'view', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => EdgeBlocklistView::VIEWS, 'default' => 'held']],
                    ['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string', 'maxLength' => 64]],
                    ...$paging,
                ]),
            ],
            '/edge/blocklist' => [
                'post' => self::operation('edge', 'banOnEdge', 'Ban an address for good; the next sync pushes it to every provider. 409 when it has a rule already.', 'edge:create', [
                    '201' => self::json(['type' => 'object', 'properties' => ['data' => ['$ref' => '#/components/schemas/Rule'], 'sync_on_change' => ['type' => 'boolean']]]),
                    '409' => ['$ref' => '#/components/responses/Conflict'],
                ], [], self::body(['ip' => $ipInput], ['ip'])),
            ],
            '/edge/blocklist/remove' => [
                'post' => self::operation('edge', 'removeFromEdge', 'Take addresses off the edge firewalls: lift their bans, or keep the bans and list the addresses in never_block.', 'edge:delete', [
                    '200' => self::json(['type' => 'object']),
                ], [], self::body([
                    'addresses' => ['type' => 'array', 'items' => $ipInput, 'minItems' => 1, 'maxItems' => EdgeBlocklistController::MAX_BATCH],
                    'keep_ban' => ['type' => 'boolean'],
                ], ['addresses', 'keep_ban'])),
            ],
            '/settings' => [
                'get' => self::operation('settings', 'getSettings', 'The settings in force, each with its value, default and whether it is stored.', 'settings:view', [
                    '200' => self::json(['type' => 'object', 'properties' => ['settings' => ['type' => 'array', 'items' => ['type' => 'object']]]]),
                ]),
            ],
            '/audit' => [
                'get' => self::operation('audit', 'listAudit', 'The audit log, newest first.', 'audit:view', [
                    '200' => self::page('AuditEntry'),
                ], [
                    ['name' => 'actor', 'in' => 'query', 'description' => 'Part of the name an entry was recorded under, in any case.', 'schema' => ['type' => 'string']],
                    ['name' => 'resource', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => AuditEvent::resources()]],
                    ['name' => 'event', 'in' => 'query', 'schema' => ['type' => 'string', 'enum' => array_map(static fn (AuditEvent $event): string => $event->value, AuditEvent::cases())]],
                    ['$ref' => '#/components/parameters/since'],
                    ['$ref' => '#/components/parameters/until'],
                    ...$paging,
                ]),
            ],
            '/system' => [
                'get' => self::operation('system', 'getSystem', 'How the install is set up (versions, environment, the switches of config/shieldon.php with the environment variable that sets each, cached configuration and routes) and the checks of shieldon:doctor without network calls. Credentials, APP_KEY, tokens and webhook URLs are only true (set) or false (not set).', 'system:view', [
                    '200' => self::json(['$ref' => '#/components/schemas/System']),
                ]),
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function schemas(): array
    {
        $time = ['type' => 'string', 'format' => 'date-time'];
        $nullableTime = ['type' => ['string', 'null'], 'format' => 'date-time'];

        return [
            'Error' => [
                'type' => 'object',
                'required' => ['error'],
                'properties' => [
                    'error' => [
                        'type' => 'object',
                        'required' => ['code', 'message'],
                        'properties' => [
                            'code' => ['type' => 'string', 'enum' => [...array_values(ApiResponses::CODES), 'server_error', 'error']],
                            'message' => ['type' => 'string'],
                            'fields' => ['type' => 'object', 'additionalProperties' => ['type' => 'array', 'items' => ['type' => 'string']]],
                            'permission' => ['type' => 'string'],
                            'approval_required' => ['type' => 'boolean', 'description' => 'The key holds the permission, but its writes need a person\'s approval: on the REST API it only reads.'],
                            'refusal' => ['type' => 'string', 'enum' => array_map(static fn (BanRefusal $refusal): string => $refusal->value, BanRefusal::cases()), 'description' => 'Why a hard limit refused a ban.'],
                            'retry_after' => ['type' => 'integer'],
                        ],
                    ],
                ],
            ],
            'SystemRow' => [
                'type' => 'object',
                'required' => ['id', 'value', 'kind'],
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'What the row is (mcp, rest_api, debug...), or the environment variable\'s name in "variables".'],
                    'value' => ['type' => ['string', 'integer', 'number', 'boolean', 'null'], 'description' => 'For kind "secret", only whether it is set.'],
                    'kind' => ['type' => 'string', 'enum' => ['text', 'number', 'bool', 'status', 'secret']],
                    'config' => ['type' => ['string', 'null'], 'description' => 'The config key, such as shieldon.mcp.enabled.'],
                    'env' => ['type' => ['string', 'null'], 'description' => 'The environment variable config/shieldon.php reads it from.'],
                    'page' => ['type' => ['string', 'null'], 'enum' => ['settings', 'edge', 'users', 'api_keys', null], 'description' => 'The panel page it can be changed on.'],
                    'stored' => ['type' => 'boolean', 'description' => 'A value stored from the panel is in force over the configuration.'],
                    'command' => ['type' => ['string', 'null'], 'description' => 'The command that changes it.'],
                ],
            ],
            'System' => [
                'type' => 'object',
                'properties' => [
                    'install' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/SystemRow']],
                    'features' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/SystemRow']],
                    'variables' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/SystemRow']],
                    'storage' => ['type' => 'array', 'description' => 'Where each kind of data is kept (counters, rules, logs, settings): its store or connection, driver and table, or the class the app bound in its place, and whether every server sees the same data.', 'items' => ['type' => 'object', 'properties' => [
                        'id' => ['type' => 'string', 'enum' => ['counters', 'rules', 'logs', 'settings', 'settings_cache']],
                        'type' => ['type' => 'string', 'enum' => ['cache', 'database']],
                        'store' => ['type' => ['string', 'null']],
                        'driver' => ['type' => ['string', 'null']],
                        'table' => ['type' => ['string', 'null']],
                        'class' => ['type' => ['string', 'null']],
                        'status' => ['type' => 'string', 'enum' => array_map(static fn (StorageStatus $status): string => $status->value, StorageStatus::cases())],
                        'config' => ['type' => 'string'],
                    ]]],
                    'health' => [
                        'type' => 'object',
                        'properties' => [
                            'network' => ['type' => 'boolean'],
                            'counts' => ['type' => 'object', 'additionalProperties' => ['type' => 'integer']],
                            'checks' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => [
                                'label' => ['type' => 'string', 'description' => 'Empty: it continues the check before it.'],
                                'status' => ['type' => 'string', 'enum' => array_map(static fn (HealthStatus $status): string => $status->value, HealthStatus::cases())],
                                'detail' => ['type' => 'string'],
                            ]]],
                        ],
                    ],
                    'config_file' => ['type' => ['string', 'null'], 'description' => 'The configuration file the variables were read from.'],
                ],
            ],
            'Meta' => [
                'type' => 'object',
                'properties' => [
                    'total' => ['type' => 'integer'],
                    'page' => ['type' => 'integer'],
                    'per_page' => ['type' => 'integer'],
                    'last_page' => ['type' => 'integer'],
                ],
            ],
            'Key' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'string', 'description' => 'The public id, after "shd_".'],
                    'name' => ['type' => 'string'],
                    'account' => ['type' => 'object', 'properties' => ['id' => ['type' => 'integer'], 'username' => ['type' => 'string']]],
                    'scopes' => ['type' => 'array', 'items' => ['type' => 'string', 'enum' => ApiKeys::SCOPES], 'description' => 'What the key was given.'],
                    'permissions' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'What it may do now: its scopes its account still holds.'],
                    'allowed_ips' => ['type' => 'array', 'items' => ['type' => 'string']],
                    'rate_limit' => ['type' => 'integer', 'description' => 'Requests a minute.'],
                    'requires_approval' => ['type' => 'boolean', 'description' => 'Its writes need a person\'s approval: it only reads on this API.'],
                    'bans_per_hour' => ['type' => 'integer', 'description' => 'The most bans it may make in an hour.'],
                    'expires_at' => $nullableTime,
                    'created_at' => $time,
                ],
            ],
            'Stats' => [
                'type' => 'object',
                'properties' => [
                    'generated_at' => $time,
                    'days' => ['type' => 'integer'],
                    'rules' => ['type' => 'object'],
                    'last_day' => ['type' => 'object'],
                    'period' => ['type' => 'object'],
                    'daily' => ['type' => 'array', 'items' => ['type' => 'object', 'properties' => ['since' => $time, 'count' => ['type' => 'integer']]]],
                ],
            ],
            'Rule' => [
                'type' => 'object',
                'properties' => [
                    'ip' => ['type' => 'string'],
                    'type' => ['type' => 'string', 'enum' => array_map(static fn (RuleType $type): string => $type->value, RuleType::cases())],
                    'reason' => ['type' => 'string'],
                    'created_at' => $time,
                    'expires_at' => $nullableTime,
                    'seconds_left' => ['type' => ['integer', 'null']],
                    'attempts' => ['type' => 'integer'],
                    'last_attempt_at' => $nullableTime,
                    'edge' => ['type' => ['object', 'null'], 'description' => 'Where the rule stands at the edge firewalls; null for a rule never pushed.'],
                ],
            ],
            'LogEntry' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'ip' => ['type' => 'string'],
                    'action' => ['type' => 'string'],
                    'reason' => ['type' => ['string', 'null']],
                    'detail' => ['type' => ['string', 'null']],
                    'method' => ['type' => ['string', 'null']],
                    'path' => ['type' => ['string', 'null']],
                    'user_agent' => ['type' => ['string', 'null']],
                    'occurred_at' => $time,
                ],
            ],
            'AuditEntry' => [
                'type' => 'object',
                'properties' => [
                    'id' => ['type' => 'integer'],
                    'actor' => ['type' => 'object', 'properties' => [
                        'type' => ['type' => 'string', 'enum' => ['account', 'app_user', 'api_key', 'console', 'guest']],
                        'id' => ['type' => ['string', 'null']],
                        'name' => ['type' => 'string'],
                    ]],
                    'event' => ['type' => 'string'],
                    'resource' => ['type' => 'string'],
                    'target' => ['type' => ['string', 'null']],
                    'before' => ['type' => ['object', 'array', 'null']],
                    'after' => ['type' => ['object', 'array', 'null']],
                    'ip' => ['type' => ['string', 'null']],
                    'user_agent' => ['type' => ['string', 'null']],
                    'created_at' => $time,
                ],
            ],
        ];
    }

    /**
     * @param  array<int|string, mixed>  $responses
     * @param  list<array<string, mixed>>  $parameters
     * @param  array<string, mixed>|null  $body
     * @return array<string, mixed>
     */
    private static function operation(string $tag, string $id, string $summary, ?string $permission, array $responses, array $parameters = [], ?array $body = null): array
    {
        $operation = ['tags' => [$tag], 'operationId' => $id, 'summary' => $summary];

        if ($permission !== null) {
            $operation['x-shieldon-permission'] = $permission;
        }

        if ($parameters !== []) {
            $operation['parameters'] = $parameters;
        }

        if ($body !== null) {
            $operation['requestBody'] = $body;
        }

        $errors = ['401' => ['$ref' => '#/components/responses/Unauthenticated']];

        if ($permission !== null) {
            $errors['403'] = ['$ref' => '#/components/responses/Forbidden'];
        }

        if ($body !== null || $parameters !== []) {
            $errors['422'] = ['$ref' => '#/components/responses/Invalid'];
        }

        $errors['429'] = ['$ref' => '#/components/responses/Throttled'];
        $operation['responses'] = $responses + $errors;

        return $operation;
    }

    /**
     * @param  array<string, mixed>  $properties
     * @param  list<string>  $required
     * @return array<string, mixed>
     */
    private static function body(array $properties, array $required): array
    {
        return [
            'required' => true,
            'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => $required, 'properties' => $properties]]],
        ];
    }

    /**
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private static function json(array $schema): array
    {
        return ['description' => 'OK.', 'content' => ['application/json' => ['schema' => $schema]]];
    }

    /**
     * @return array<string, mixed>
     */
    private static function page(string $item): array
    {
        return self::json([
            'type' => 'object',
            'properties' => [
                'data' => ['type' => 'array', 'items' => ['$ref' => '#/components/schemas/'.$item]],
                'meta' => ['$ref' => '#/components/schemas/Meta'],
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private static function errorResponse(string $description): array
    {
        return ['description' => $description, 'content' => ['application/json' => ['schema' => ['$ref' => '#/components/schemas/Error']]]];
    }
}
