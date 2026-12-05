<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantSession
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        if (! is_string($token) || $token === '') {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $session = DB::table('sessions')
            ->join('users', 'users.id', '=', 'sessions.user_id')
            ->join('tenants', 'tenants.id', '=', 'sessions.tenant_id')
            ->where('sessions.token_hash', hash('sha256', $token))
            ->whereNull('sessions.revoked_at')
            ->where('sessions.expires_at', '>', now())
            ->where('users.status', 'active')
            ->whereNull('users.deleted_at')
            ->where('tenants.status', 'active')
            ->select([
                'sessions.id as session_id',
                'sessions.user_id',
                'sessions.tenant_id',
                'users.email',
                'users.display_name',
            ])
            ->first();

        if (! $session) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        $membership = DB::table('memberships')
            ->where('tenant_id', $session->tenant_id)
            ->where('user_id', $session->user_id)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first(['id']);

        if (! $membership) {
            return response()->json(['message' => 'Tenant membership is inactive.'], 403);
        }

        $request->attributes->set('nexora.session_id', $session->session_id);
        $request->attributes->set('nexora.user_id', $session->user_id);
        $request->attributes->set('nexora.tenant_id', $session->tenant_id);
        $request->attributes->set('nexora.membership_id', $membership->id);
        $request->attributes->set('nexora.email', $session->email);
        $request->attributes->set('nexora.display_name', $session->display_name);

        DB::table('sessions')
            ->where('id', $session->session_id)
            ->update(['last_used_at' => now()]);

        return $next($request);
    }
}
