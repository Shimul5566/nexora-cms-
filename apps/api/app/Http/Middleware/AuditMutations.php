<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class AuditMutations
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (! in_array(strtoupper($request->method()), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            return $response;
        }

        $tenantId = $request->attributes->get('nexora.tenant_id');
        if (! is_string($tenantId) || $tenantId === '') {
            return $response;
        }

        $status = $response->getStatusCode();
        $action = strtolower($request->method()).':'.$request->path();
        $entityType = explode('/', trim($request->path(), '/'))[1] ?? 'unknown';
        DB::table('audit_logs')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'actor_user_id' => $request->attributes->get('nexora.user_id'),
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $request->route()?->parameter('pageId')
                ?? $request->route()?->parameter('entryId')
                ?? $request->route()?->parameter('orderId')
                ?? $request->route()?->parameter('productId')
                ?? null,
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            'before_data' => null,
            'after_data' => json_encode([
                'status' => $status,
                'method' => $request->method(),
                'successful' => $status >= 200 && $status < 400,
            ], JSON_THROW_ON_ERROR),
            'metadata' => json_encode([
                'path' => $request->path(),
                'query' => $request->query(),
            ], JSON_THROW_ON_ERROR),
            'created_at' => now(),
        ]);
        return $response;
    }
}
