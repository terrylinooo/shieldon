<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Auth;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Whoever is using the panel lacks $permission ("resource:action").
 * Laravel answers it as 403 JSON with reason "forbidden".
 */
final class PermissionDenied extends AccessDeniedHttpException
{
    public function __construct(public readonly string $permission)
    {
        parent::__construct('You do not have permission to do this.');
    }

    public function render(): JsonResponse
    {
        return new JsonResponse([
            'message' => $this->getMessage(),
            'reason' => 'forbidden',
            'permission' => $this->permission,
        ], 403);
    }
}
