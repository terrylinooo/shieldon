<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Whoever is using the panel lacks $permission ("resource:action").
 * Laravel answers it as 403 JSON with reason "forbidden".
 *
 * $needsApproval: an API key holds the permission, but its writes need a
 * person's approval, so on the REST API it only reads. The answer says
 * so (and "approval_required": true): otherwise the key's list of scopes
 * in the panel, which shows the permission, would leave it a puzzle.
 */
final class PermissionDenied extends AccessDeniedHttpException
{
    public function __construct(public readonly string $permission, public readonly bool $needsApproval = false)
    {
        parent::__construct($needsApproval
            ? "This key's writes need a person's approval, so on the REST API it only reads: make the change through the MCP server, or use a key without approval."
            : 'You do not have permission to do this.');
    }

    public function render(): JsonResponse
    {
        return new JsonResponse([
            'message' => $this->getMessage(),
            'reason' => 'forbidden',
            'permission' => $this->permission,
            ...($this->needsApproval ? ['approval_required' => true] : []),
        ], 403);
    }
}
