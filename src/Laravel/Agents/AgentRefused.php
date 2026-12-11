<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Agents;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * A change asked for with an API key that cannot be made: the address
 * has a rule already or no ban to lift, no edge firewall is on, the key
 * has too many requests waiting, or a hard limit refuses it (BanRefused).
 * The message says why and is safe to show; the REST API answers it as
 * an error, an MCP tool as a tool error.
 */
class AgentRefused extends HttpException
{
    /**
     * @param  array<string, mixed>  $extra  More of the JSON answer.
     * @param  array<string, string>  $headers
     */
    public function __construct(string $message, int $status = 409, private readonly array $extra = [], array $headers = [])
    {
        parent::__construct($status, $message, null, $headers);
    }

    public function render(): JsonResponse
    {
        return new JsonResponse(['message' => $this->getMessage(), ...$this->extra], $this->getStatusCode(), $this->getHeaders());
    }
}
