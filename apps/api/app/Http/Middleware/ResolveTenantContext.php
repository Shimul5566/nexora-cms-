<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = $request->header('X-Nexora-Tenant-Id');
        $tenantSlug = $request->header('X-Nexora-Tenant');

        $query = DB::table('tenants')->where('status', 'active');
        if (is_string($tenantId) && $tenantId !== '') {
            $query->where('id', $tenantId);
        } elseif (is_string($tenantSlug) && $tenantSlug !== '') {
            $query->where('slug', $tenantSlug);
        } else {
            return response()->json(['message' => 'A tenant context header is required.'], 400);
        }

        $tenant = $query->first(['id']);
        if (! $tenant) {
            return response()->json(['message' => 'Tenant not found.'], 404);
        }

        $request->attributes->set('nexora.tenant_id', $tenant->id);
        return $next($request);
    }
}
