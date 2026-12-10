<?php

declare(strict_types=1);

namespace Shieldon\Laravel\Http;

use Illuminate\Http\Request;
use Shieldon\Core\Inspection\Visitor;

/**
 * Builds a core Visitor from an Illuminate request.
 *
 * The IP comes from Request::ip(), so the app's TrustProxies settings
 * decide which proxy headers are believed.
 */
final class VisitorFactory
{
    public function fromRequest(Request $request): Visitor
    {
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $headers[$name] = implode(', ', array_filter($values, 'is_string'));
        }

        return new Visitor(
            ip: $request->ip() ?? '0.0.0.0',
            userAgent: (string) $request->userAgent(),
            headers: $headers,
            sessionId: $request->hasSession() ? $request->session()->getId() : null,
            method: $request->getMethod(),
            path: '/'.ltrim($request->path(), '/'),
        );
    }
}
