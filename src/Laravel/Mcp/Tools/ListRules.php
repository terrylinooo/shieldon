<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Mcp\Tools;

use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Http\Request;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;
use Shieldon\Core\Enums\RuleType;
use Shieldon\Laravel\Http\Panel\RuleController;
use Shieldon\Laravel\Mcp\ShieldonTool;

#[IsReadOnly]
final class ListRules extends ShieldonTool
{
    protected string $name = 'list_rules';

    protected string $title = 'List the rules';

    protected string $description = 'The stored rules, newest first: allows, bans and the firewall\'s temporary bans, each with its reason, expiry and where it stands at the edge firewalls. Needs rules:view.';

    public function __construct(private readonly Container $app) {}

    public function permissions(): array
    {
        return ['rules:view'];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'ip' => $schema->string()->description('Only the rule of this IP address.'),
            'type' => $schema->string()->enum(array_map(static fn (RuleType $type): string => $type->value, RuleType::cases()))->description('Only rules of this type.'),
            'page' => $schema->integer()->min(1)->description('The page, from 1.'),
            'per_page' => $schema->integer()->min(1)->max(RuleController::MAX_PER_PAGE)->description('Rules a page, 25 by default.'),
        ];
    }

    protected function answer(array $arguments, Request $request): array
    {
        return self::data($this->app->make(RuleController::class)->index(self::query($arguments, ['ip', 'type', 'page', 'per_page'])));
    }
}
