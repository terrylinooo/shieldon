<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Illuminate\JsonSchema\JsonSchema;
use Shieldon\Laravel\Enums\BanRefusal;
use Shieldon\Laravel\Enums\McpTool;

/**
 * The MCP server described for the panel's API docs, from the server's
 * own definitions (McpTool): where it is and whether it is there, how a
 * client connects, the instructions it gives an agent, and each tool with
 * its title, description, input schema, scopes and whether it writes.
 *
 * It loads none of laravel/mcp, so it answers in full when the package is
 * missing and the server is not there. The input schemas are built with
 * Illuminate's JSON Schema builder (illuminate/json-schema, part of
 * Laravel 12.41 and later, which laravel/mcp requires); on an older
 * Laravel the tools are listed without them and "schemas" is false.
 */
final readonly class McpCatalog
{
    /** The MCP transport the server speaks. */
    public const TRANSPORT = 'streamable-http';

    /**
     * @param  bool  $schemas  whether Illuminate's JSON Schema builder is there
     */
    public function __construct(private McpEndpoint $endpoint, private bool $schemas) {}

    /**
     * @return array{
     *     status: string,
     *     url: string,
     *     installed: bool,
     *     transport: string,
     *     instructions: string,
     *     schemas: bool,
     *     tools: list<array{name: string, title: string, description: string, scopes: list<string>, writes: bool, dry_run: bool, approval: bool, input_schema: array<string, mixed>|null}>,
     *     hard_limits: list<string>
     * }
     */
    public function toArray(): array
    {
        return [
            'status' => $this->endpoint->status()->value,
            'url' => $this->endpoint->url(),
            'installed' => $this->endpoint->installed(),
            'transport' => self::TRANSPORT,
            'instructions' => McpTool::INSTRUCTIONS,
            'schemas' => $this->schemas,
            'tools' => array_map(fn (McpTool $tool): array => [
                'name' => $tool->value,
                'title' => $tool->title(),
                'description' => $tool->description(),
                'scopes' => $tool->permissions(),
                'writes' => $tool->write() !== null,
                // Every write goes through AgentRequests: dry_run, and a
                // person's approval when the key's writes need one.
                'dry_run' => $tool->write() !== null,
                'approval' => $tool->write() !== null,
                'input_schema' => $this->schemas ? self::inputSchema($tool) : null,
            ], McpTool::cases()),
            // What BanGuard refuses for every ban made with a key.
            'hard_limits' => array_map(static fn (BanRefusal $refusal): string => $refusal->value, BanRefusal::cases()),
        ];
    }

    /**
     * The tool's inputSchema, as laravel/mcp builds it for tools/list:
     * "properties" is always there, an object even when it is empty.
     *
     * @return array<string, mixed>
     */
    private static function inputSchema(McpTool $tool): array
    {
        $schema = JsonSchema::object($tool->schema(...))->toArray();
        $schema['properties'] ??= (object) [];

        return $schema;
    }
}
