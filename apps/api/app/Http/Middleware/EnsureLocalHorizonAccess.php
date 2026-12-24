<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Horizon is an operations-only page, never a public CRM endpoint.
 * Authenticated operator access is enforced separately by auth:web.
 */
final class EnsureLocalHorizonAccess
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(app()->environment('local'), 404);

        return $next($request);
    }
}
