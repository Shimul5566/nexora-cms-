<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class TenantIsolation
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        if (! is_string($tenantId) || $tenantId === '') {
            return $next($request);
        }

        $tenantExists = DB::table('tenants')
            ->where('id', $tenantId)
            ->where('status', 'active')
            ->exists();
        if (! $tenantExists) {
            return response()->json(['message' => 'Tenant context is invalid or inactive.'], 403);
        }

        $response = $next($request);
        $response->headers->set('Vary', 'Authorization, X-Nexora-Tenant');
        $response->headers->set('Cache-Control', 'private, no-store');
        return $response;
    }
}
