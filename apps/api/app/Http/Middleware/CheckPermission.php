<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class CheckPermission
{
    public function handle(Request $request, Closure $next, string $resource, string $action = 'read'): Response
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $membershipId = $request->attributes->get('nexora.membership_id');

        $allowed = DB::table('membership_roles')
            ->join('role_permissions', function ($join): void {
                $join->on('role_permissions.role_id', '=', 'membership_roles.role_id')
                    ->on('role_permissions.tenant_id', '=', 'membership_roles.tenant_id');
            })
            ->join('permissions', function ($join): void {
                $join->on('permissions.id', '=', 'role_permissions.permission_id')
                    ->on('permissions.tenant_id', '=', 'role_permissions.tenant_id');
            })
            ->where('membership_roles.tenant_id', $tenantId)
            ->where('membership_roles.membership_id', $membershipId)
            ->where('permissions.resource', $resource)
            ->where('permissions.action', $action)
            ->exists();

        if (! $allowed) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }

        return $next($request);
    }
}
