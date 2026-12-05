<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class AuthController
{
    private const DEFAULT_PERMISSIONS = [
        ['resource' => 'tenant', 'action' => 'read'],
        ['resource' => 'tenant', 'action' => 'update'],
        ['resource' => 'role', 'action' => 'read'],
        ['resource' => 'membership', 'action' => 'read'],
        ['resource' => 'membership', 'action' => 'add'],
        ['resource' => 'membership', 'action' => 'role.update'],
        ['resource' => 'builder', 'action' => 'read'],
        ['resource' => 'builder', 'action' => 'update'],
        ['resource' => 'builder', 'action' => 'publish'],
        ['resource' => 'theme', 'action' => 'read'],
        ['resource' => 'theme', 'action' => 'update'],
        ['resource' => 'commerce.product', 'action' => 'read'],
        ['resource' => 'commerce.product', 'action' => 'update'],
        ['resource' => 'commerce.inventory', 'action' => 'read'],
        ['resource' => 'commerce.inventory', 'action' => 'update'],
        ['resource' => 'commerce.discount', 'action' => 'read'],
        ['resource' => 'commerce.discount', 'action' => 'update'],
        ['resource' => 'commerce.order', 'action' => 'read'],
        ['resource' => 'commerce.order', 'action' => 'update'],
        ['resource' => 'commerce.refund', 'action' => 'create'],
        ['resource' => 'cms.type', 'action' => 'read'],
        ['resource' => 'cms.type', 'action' => 'update'],
        ['resource' => 'cms.entry', 'action' => 'read'],
        ['resource' => 'cms.entry', 'action' => 'update'],
        ['resource' => 'cms.entry', 'action' => 'publish'],
        ['resource' => 'cms.block', 'action' => 'read'],
        ['resource' => 'cms.block', 'action' => 'update'],
        ['resource' => 'media.asset', 'action' => 'read'],
        ['resource' => 'media.asset', 'action' => 'update'],
        ['resource' => 'media.asset', 'action' => 'delete'],
        ['resource' => 'seo.metadata', 'action' => 'read'],
        ['resource' => 'seo.metadata', 'action' => 'update'],
        ['resource' => 'seo.audit', 'action' => 'read'],
        ['resource' => 'seo.audit', 'action' => 'run'],
        ['resource' => 'seo.redirect', 'action' => 'read'],
        ['resource' => 'seo.redirect', 'action' => 'update'],
        ['resource' => 'geo.profile', 'action' => 'read'],
        ['resource' => 'geo.profile', 'action' => 'update'],
        ['resource' => 'llmo.profile', 'action' => 'read'],
        ['resource' => 'llmo.profile', 'action' => 'update'],
        ['resource' => 'aio.assistant', 'action' => 'use'],
        ['resource' => 'plugin.manage', 'action' => 'read'],
        ['resource' => 'plugin.manage', 'action' => 'install'],
        ['resource' => 'plugin.manage', 'action' => 'update'],
        ['resource' => 'ai.builder', 'action' => 'read'],
        ['resource' => 'ai.builder', 'action' => 'generate'],
        ['resource' => 'ai.builder', 'action' => 'apply'],
    ];

    public function register(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'display_name' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'min:12', 'max:200'],
            'tenant_name' => ['required', 'string', 'max:200'],
            'tenant_slug' => ['required', 'string', 'max:63', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
        ]);

        if (strlen($data['password']) > 72) {
            return response()->json(['message' => 'Password must be no more than 72 bytes.'], 422);
        }

        if (DB::table('users')->where('email', $data['email'])->exists()) {
            return response()->json(['message' => 'Unable to create account with those details.'], 422);
        }

        if (DB::table('tenants')->where('slug', $data['tenant_slug'])->exists()) {
            return response()->json(['message' => 'That workspace slug is unavailable.'], 422);
        }

        $result = DB::transaction(function () use ($data, $request): array {
            $userId = (string) Str::uuid();
            $tenantId = (string) Str::uuid();
            $membershipId = (string) Str::uuid();
            $ownerRoleId = (string) Str::uuid();
            $editorRoleId = (string) Str::uuid();
            $now = now();

            DB::table('users')->insert([
                'id' => $userId,
                'email' => $data['email'],
                'display_name' => $data['display_name'],
                'password_hash' => Hash::make($data['password']),
                'status' => 'active',
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('tenants')->insert([
                'id' => $tenantId,
                'name' => $data['tenant_name'],
                'slug' => $data['tenant_slug'],
                'status' => 'active',
                'settings' => json_encode(new \stdClass(), JSON_THROW_ON_ERROR),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('roles')->insert([
                [
                    'id' => $ownerRoleId,
                    'tenant_id' => $tenantId,
                    'name' => 'Owner',
                    'slug' => 'owner',
                    'description' => 'Workspace owner role.',
                    'is_system' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'id' => $editorRoleId,
                    'tenant_id' => $tenantId,
                    'name' => 'Editor',
                    'slug' => 'editor',
                    'description' => 'Read workspace and membership data.',
                    'is_system' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);

            $permissionIds = [];
            foreach (self::DEFAULT_PERMISSIONS as $permission) {
                $permissionId = (string) Str::uuid();
                $permissionIds[$permission['resource'].'.'.$permission['action']] = $permissionId;
                DB::table('permissions')->insert([
                    'id' => $permissionId,
                    'tenant_id' => $tenantId,
                    'name' => ucfirst($permission['action']).' '.ucfirst($permission['resource']),
                    'action' => $permission['action'],
                    'resource' => $permission['resource'],
                    'created_at' => $now,
                ]);
            }

            $rolePermissions = [];
            foreach (self::DEFAULT_PERMISSIONS as $permission) {
                $permissionId = $permissionIds[$permission['resource'].'.'.$permission['action']];
                $rolePermissions[] = [
                    'tenant_id' => $tenantId,
                    'role_id' => $ownerRoleId,
                    'permission_id' => $permissionId,
                ];
                if ($permission['action'] === 'read') {
                    $rolePermissions[] = [
                        'tenant_id' => $tenantId,
                        'role_id' => $editorRoleId,
                        'permission_id' => $permissionId,
                    ];
                }
            }
            DB::table('role_permissions')->insert($rolePermissions);

            DB::table('memberships')->insert([
                'id' => $membershipId,
                'tenant_id' => $tenantId,
                'user_id' => $userId,
                'status' => 'active',
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('membership_roles')->insert([
                'tenant_id' => $tenantId,
                'membership_id' => $membershipId,
                'role_id' => $ownerRoleId,
            ]);

            return [
                'user' => ['id' => $userId, 'email' => $data['email'], 'display_name' => $data['display_name']],
                'tenant' => ['id' => $tenantId, 'name' => $data['tenant_name'], 'slug' => $data['tenant_slug']],
                'token' => $this->createSession($userId, $tenantId, $request),
            ];
        });

        return response()->json($result, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
            'password' => ['required', 'string', 'max:200'],
            'tenant_slug' => ['required', 'string', 'max:63'],
        ]);

        $user = DB::table('users')
            ->where('email', $data['email'])
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first(['id', 'email', 'display_name', 'password_hash']);

        if (! $user || ! is_string($user->password_hash) || ! Hash::check($data['password'], $user->password_hash)) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        $tenant = DB::table('tenants')
            ->join('memberships', 'memberships.tenant_id', '=', 'tenants.id')
            ->where('tenants.slug', $data['tenant_slug'])
            ->where('tenants.status', 'active')
            ->where('memberships.user_id', $user->id)
            ->where('memberships.status', 'active')
            ->whereNull('memberships.deleted_at')
            ->first(['tenants.id', 'tenants.name', 'tenants.slug']);

        if (! $tenant) {
            return response()->json(['message' => 'Invalid credentials.'], 401);
        }

        DB::table('users')->where('id', $user->id)->update(['last_login_at' => now()]);

        return response()->json([
            'user' => ['id' => $user->id, 'email' => $user->email, 'display_name' => $user->display_name],
            'tenant' => ['id' => $tenant->id, 'name' => $tenant->name, 'slug' => $tenant->slug],
            'token' => $this->createSession($user->id, $tenant->id, $request),
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => [
                'id' => $request->attributes->get('nexora.user_id'),
                'email' => $request->attributes->get('nexora.email'),
                'display_name' => $request->attributes->get('nexora.display_name'),
            ],
            'tenant_id' => $request->attributes->get('nexora.tenant_id'),
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        DB::table('sessions')
            ->where('id', $request->attributes->get('nexora.session_id'))
            ->whereNull('revoked_at')
            ->update(['revoked_at' => now()]);

        return response()->json(['message' => 'Signed out.']);
    }

    private function createSession(string $userId, string $tenantId, Request $request): string
    {
        $token = bin2hex(random_bytes(32));

        DB::table('sessions')->insert([
            'id' => (string) Str::uuid(),
            'user_id' => $userId,
            'tenant_id' => $tenantId,
            'token_hash' => hash('sha256', $token),
            'ip_address' => $request->ip(),
            'user_agent' => substr((string) $request->userAgent(), 0, 2000),
            'expires_at' => now()->addHours(24),
            'created_at' => now(),
        ]);

        return $token;
    }
}
