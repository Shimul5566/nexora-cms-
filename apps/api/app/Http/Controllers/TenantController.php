<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class TenantController
{
    public function show(Request $request): JsonResponse
    {
        $tenant = DB::table('tenants')
            ->where('id', $request->attributes->get('nexora.tenant_id'))
            ->first(['id', 'name', 'slug', 'status', 'settings', 'created_at']);
        if ($tenant) {
            $tenant->settings = json_decode($tenant->settings, false, 512, JSON_THROW_ON_ERROR);
        }

        return response()->json(['tenant' => $tenant]);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'settings' => ['sometimes', 'required', 'array'],
        ]);
        if (array_key_exists('settings', $data)) {
            $data['settings'] = json_encode($data['settings'], JSON_THROW_ON_ERROR);
        }

        DB::table('tenants')
            ->where('id', $request->attributes->get('nexora.tenant_id'))
            ->update(array_merge($data, ['updated_at' => now()]));

        return $this->show($request);
    }

    public function members(Request $request): JsonResponse
    {
        $members = DB::table('memberships')
            ->join('users', 'users.id', '=', 'memberships.user_id')
            ->where('memberships.tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->whereNull('memberships.deleted_at')
            ->orderBy('memberships.created_at')
            ->get([
                'memberships.id',
                'memberships.status',
                'memberships.joined_at',
                'users.email',
                'users.display_name',
            ]);

        return response()->json(['members' => $members]);
    }

    public function roles(Request $request): JsonResponse
    {
        $roles = DB::table('roles')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description', 'is_system']);

        return response()->json(['roles' => $roles]);
    }

    public function assignRole(Request $request, string $membershipId): JsonResponse
    {
        $data = $request->validate([
            'role_id' => ['required', 'uuid'],
        ]);
        $tenantId = $request->attributes->get('nexora.tenant_id');

        $membership = DB::table('memberships')
            ->where('id', $membershipId)
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first(['id']);
        if (! $membership) {
            return response()->json(['message' => 'Active workspace membership not found.'], 404);
        }

        $role = DB::table('roles')
            ->where('id', $data['role_id'])
            ->where('tenant_id', $tenantId)
            ->first(['id', 'slug']);
        if (! $role) {
            return response()->json(['message' => 'Workspace role not found.'], 404);
        }

        $updated = DB::transaction(function () use ($membershipId, $tenantId, $role): bool {
            DB::table('tenants')->where('id', $tenantId)->lockForUpdate()->first(['id']);
            $currentRoleIsOwner = DB::table('membership_roles')
                ->join('roles', function ($join): void {
                    $join->on('roles.id', '=', 'membership_roles.role_id')
                        ->on('roles.tenant_id', '=', 'membership_roles.tenant_id');
                })
                ->where('membership_roles.tenant_id', $tenantId)
                ->where('membership_roles.membership_id', $membershipId)
                ->where('roles.slug', 'owner')
                ->exists();
            if ($currentRoleIsOwner && $role->slug !== 'owner') {
                $ownerCount = DB::table('membership_roles')
                    ->join('roles', function ($join): void {
                        $join->on('roles.id', '=', 'membership_roles.role_id')
                            ->on('roles.tenant_id', '=', 'membership_roles.tenant_id');
                    })
                    ->join('memberships', function ($join): void {
                        $join->on('memberships.id', '=', 'membership_roles.membership_id')
                            ->on('memberships.tenant_id', '=', 'membership_roles.tenant_id');
                    })
                    ->where('membership_roles.tenant_id', $tenantId)
                    ->where('roles.slug', 'owner')
                    ->where('memberships.status', 'active')
                    ->whereNull('memberships.deleted_at')
                    ->distinct()
                    ->count('memberships.id');
                if ($ownerCount <= 1) {
                    return false;
                }
            }

            DB::table('membership_roles')
                ->where('tenant_id', $tenantId)
                ->where('membership_id', $membershipId)
                ->delete();
            DB::table('membership_roles')->insert([
                'tenant_id' => $tenantId,
                'membership_id' => $membershipId,
                'role_id' => $role->id,
            ]);
            return true;
        });

        if (! $updated) {
            return response()->json(['message' => 'A workspace must retain at least one active owner.'], 409);
        }

        return response()->json(['membership_id' => $membershipId, 'role_id' => $role->id]);
    }

    public function addMember(Request $request): JsonResponse
    {
        $data = $request->validate([
            'email' => ['required', 'email', 'max:254'],
        ]);
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $user = DB::table('users')
            ->where('email', $data['email'])
            ->where('status', 'active')
            ->whereNull('deleted_at')
            ->first(['id']);

        if (! $user) {
            return response()->json(['message' => 'An active Nexora account is required before adding a member.'], 404);
        }

        $existing = DB::table('memberships')
            ->where('tenant_id', $tenantId)
            ->where('user_id', $user->id)
            ->whereNull('deleted_at')
            ->first(['id']);

        if ($existing) {
            return response()->json(['message' => 'This user already has a workspace membership.'], 409);
        }

        $editorRole = DB::table('roles')
            ->where('tenant_id', $tenantId)
            ->where('slug', 'editor')
            ->first(['id']);

        if (! $editorRole) {
            return response()->json(['message' => 'Workspace editor role is not configured.'], 500);
        }

        $membershipId = (string) Str::uuid();
        $now = now();

        DB::transaction(function () use ($membershipId, $tenantId, $user, $editorRole, $request, $now): void {
            DB::table('memberships')->insert([
                'id' => $membershipId,
                'tenant_id' => $tenantId,
                'user_id' => $user->id,
                'status' => 'active',
                'invited_by' => $request->attributes->get('nexora.user_id'),
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('membership_roles')->insert([
                'tenant_id' => $tenantId,
                'membership_id' => $membershipId,
                'role_id' => $editorRole->id,
            ]);
        });

        return response()->json(['membership_id' => $membershipId, 'status' => 'active'], 201);
    }
}
