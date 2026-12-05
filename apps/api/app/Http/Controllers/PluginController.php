<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PluginController
{
    private const WIDGET_PERMISSION = 'plugin.widget,';
    private const GATEWAY_PERMISSION = 'plugin.gateway,';

    public function index(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $plugins = DB::table('plugins')
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get();
        foreach ($plugins as $plugin) {
            $plugin->manifest = json_decode($plugin->manifest, true);
            $plugin->permissions = DB::table('plugin_permissions')
                ->where('tenant_id', $tenantId)
                ->where('plugin_id', $plugin->id)
                ->get();
            $plugin->widgets = DB::table('plugin_widgets')
                ->where('tenant_id', $tenantId)
                ->where('plugin_id', $plugin->id)
                ->where('status', 'registered')
                ->get();
            $plugin->gateways = DB::table('plugin_gateways')
                ->where('tenant_id', $tenantId)
                ->where('plugin_id', $plugin->id)
                ->get();
            $plugin->lifecycle = DB::table('plugin_lifecycle_events')
                ->where('tenant_id', $tenantId)
                ->where('plugin_id', $plugin->id)
                ->orderByDesc('created_at')
                ->limit(20)
                ->get();
        }
        return response()->json(['plugins' => $plugins]);
    }

    public function install(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'slug' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'name' => ['required', 'string', 'max:200'],
            'package_name' => ['required', 'string', 'max:250'],
            'version' => ['required', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:5000'],
            'manifest' => ['sometimes', 'array'],
            'permissions' => ['sometimes', 'array', 'max:100'],
            'permissions.*.key' => ['required_with:permissions', 'string', 'max:150', 'regex:/^[a-z][a-z0-9_.-]*$/'],
            'permissions.*.label' => ['required_with:permissions', 'string', 'max:200'],
            'widgets' => ['sometimes', 'array', 'max:100'],
            'widgets.*.key' => ['required_with:widgets', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_.-]*$/'],
            'widgets.*.name' => ['required_with:widgets', 'string', 'max:200'],
            'widgets.*.renderer' => ['required_with:widgets', 'string', 'max:250'],
            'gateways' => ['sometimes', 'array', 'max:50'],
            'gateways.*.key' => ['required_with:gateways', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_.-]*$/'],
            'gateways.*.name' => ['required_with:gateways', 'string', 'max:200'],
            'gateways.*.type' => ['required_with:gateways', 'in:payment,shipping,tax,notification,custom'],
        ]);

        if (DB::table('plugins')->where('tenant_id', $tenantId)->where('slug', $data['slug'])->exists()) {
            return response()->json(['message' => 'Plugin is already registered for this workspace.'], 409);
        }

        $pluginId = (string) Str::uuid();
        $now = now();
        DB::transaction(function () use ($tenantId, $pluginId, $data, $now, $request): void {
            DB::table('plugins')->insert([
                'id' => $pluginId,
                'tenant_id' => $tenantId,
                'slug' => $data['slug'],
                'name' => $data['name'],
                'package_name' => $data['package_name'],
                'version' => $data['version'],
                'description' => $data['description'] ?? null,
                'manifest' => json_encode($data['manifest'] ?? [], JSON_THROW_ON_ERROR),
                'status' => 'installed',
                'installed_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($data['permissions'] ?? [] as $permission) {
                DB::table('plugin_permissions')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'plugin_id' => $pluginId,
                    'permission_key' => $permission['key'],
                    'label' => $permission['label'],
                    'description' => $permission['description'] ?? null,
                    'granted_by_default' => $permission['granted_by_default'] ?? false,
                    'created_at' => $now,
                ]);
            }

            foreach ($data['widgets'] ?? [] as $widget) {
                DB::table('plugin_widgets')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'plugin_id' => $pluginId,
                    'widget_key' => $widget['key'],
                    'name' => $widget['name'],
                    'configuration_schema' => json_encode($widget['configuration_schema'] ?? ['type' => 'object'], JSON_THROW_ON_ERROR),
                    'renderer' => $widget['renderer'],
                    'status' => 'registered',
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            foreach ($data['gateways'] ?? [] as $gateway) {
                DB::table('plugin_gateways')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'plugin_id' => $pluginId,
                    'gateway_key' => $gateway['key'],
                    'name' => $gateway['name'],
                    'gateway_type' => $gateway['type'],
                    'configuration' => json_encode($gateway['configuration'] ?? [], JSON_THROW_ON_ERROR),
                    'active' => false,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            DB::table('plugin_lifecycle_events')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'plugin_id' => $pluginId,
                'event' => 'install',
                'from_version' => null,
                'to_version' => $data['version'],
                'status' => 'succeeded',
                'details' => '{}',
                'performed_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => $now,
            ]);
        });

        return $this->show($request, $pluginId)->setStatusCode(201);
    }

    public function show(Request $request, string $pluginId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $plugin = DB::table('plugins')->where('tenant_id', $tenantId)->where('id', $pluginId)->first();
        if (! $plugin) return response()->json(['message' => 'Plugin not found.'], 404);
        $plugin->manifest = json_decode($plugin->manifest, true);
        $plugin->permissions = DB::table('plugin_permissions')->where('tenant_id', $tenantId)->where('plugin_id', $pluginId)->get();
        $plugin->widgets = DB::table('plugin_widgets')->where('tenant_id', $tenantId)->where('plugin_id', $pluginId)->get();
        $plugin->gateways = DB::table('plugin_gateways')->where('tenant_id', $tenantId)->where('plugin_id', $pluginId)->get();
        $plugin->lifecycle = DB::table('plugin_lifecycle_events')->where('tenant_id', $tenantId)->where('plugin_id', $pluginId)->orderByDesc('created_at')->limit(20)->get();
        return response()->json(['plugin' => $plugin]);
    }

    public function setStatus(Request $request, string $pluginId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'status' => ['required', 'in:enabled,disabled,uninstalled'],
            'version' => ['sometimes', 'string', 'max:50'],
        ]);
        $plugin = DB::table('plugins')->where('tenant_id', $tenantId)->where('id', $pluginId)->first();
        if (! $plugin) return response()->json(['message' => 'Plugin not found.'], 404);

        $event = match ($data['status']) {
            'enabled' => 'enable',
            'disabled' => 'disable',
            'uninstalled' => 'uninstall',
        };
        $mapStatus = $data['status'] === 'enabled' ? 'enabled' : ($data['status'] === 'disabled' ? 'disabled' : 'uninstalled');
        DB::transaction(function () use ($tenantId, $plugin, $pluginId, $data, $event, $mapStatus, $request): void {
            DB::table('plugins')->where('tenant_id', $tenantId)->where('id', $pluginId)->update([
                'status' => $mapStatus,
                'version' => $data['version'] ?? $plugin->version,
                'enabled_at' => $mapStatus === 'enabled' ? now() : $plugin->enabled_at,
                'disabled_at' => $mapStatus === 'disabled' ? now() : $plugin->disabled_at,
                'updated_at' => now(),
            ]);
            DB::table('plugin_widgets')->where('tenant_id', $tenantId)->where('plugin_id', $pluginId)->update([
                'status' => $mapStatus === 'enabled' ? 'registered' : ($mapStatus === 'uninstalled' ? 'removed' : 'disabled'),
                'updated_at' => now(),
            ]);
            DB::table('plugin_gateways')->where('tenant_id', $tenantId)->where('plugin_id', $pluginId)->update([
                'active' => $mapStatus === 'enabled',
                'updated_at' => now(),
            ]);
            DB::table('plugin_lifecycle_events')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'plugin_id' => $pluginId,
                'event' => $event,
                'from_version' => $plugin->version,
                'to_version' => $data['version'] ?? $plugin->version,
                'status' => 'succeeded',
                'details' => '{}',
                'performed_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => now(),
            ]);
        });

        return $this->show($request, $pluginId);
    }

    public function registerWidget(Request $request, string $pluginId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'widget_key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_.-]*$/'],
            'name' => ['required', 'string', 'max:200'],
            'configuration_schema' => ['sometimes', 'array'],
            'renderer' => ['required', 'string', 'max:250'],
        ]);
        $plugin = DB::table('plugins')->where('tenant_id', $tenantId)->where('id', $pluginId)->first();
        if (! $plugin) return response()->json(['message' => 'Plugin not found.'], 404);
        if (DB::table('plugin_widgets')->where('tenant_id', $tenantId)->where('widget_key', $data['widget_key'])->exists()) {
            return response()->json(['message' => 'Widget key is already registered.'], 409);
        }
        $id = (string) Str::uuid();
        DB::table('plugin_widgets')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'plugin_id' => $pluginId,
            'widget_key' => $data['widget_key'],
            'name' => $data['name'],
            'configuration_schema' => json_encode($data['configuration_schema'] ?? ['type' => 'object'], JSON_THROW_ON_ERROR),
            'renderer' => $data['renderer'],
            'status' => $plugin->status === 'enabled' ? 'registered' : 'disabled',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $widget = DB::table('plugin_widgets')->where('tenant_id', $tenantId)->where('id', $id)->first();
        return response()->json(['widget' => $widget], 201);
    }

    public function registerGateway(Request $request, string $pluginId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'gateway_key' => ['required', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_.-]*$/'],
            'name' => ['required', 'string', 'max:200'],
            'gateway_type' => ['required', 'in:payment,shipping,tax,notification,custom'],
            'configuration' => ['sometimes', 'array'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $plugin = DB::table('plugins')->where('tenant_id', $tenantId)->where('id', $pluginId)->first();
        if (! $plugin) return response()->json(['message' => 'Plugin not found.'], 404);
        if (DB::table('plugin_gateways')->where('tenant_id', $tenantId)->where('gateway_key', $data['gateway_key'])->exists()) {
            return response()->json(['message' => 'Gateway key is already registered.'], 409);
        }
        $id = (string) Str::uuid();
        DB::table('plugin_gateways')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'plugin_id' => $pluginId,
            'gateway_key' => $data['gateway_key'],
            'name' => $data['name'],
            'gateway_type' => $data['gateway_type'],
            'configuration' => json_encode($data['configuration'] ?? [], JSON_THROW_ON_ERROR),
            'active' => $data['active'] ?? false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $gateway = DB::table('plugin_gateways')->where('tenant_id', $tenantId)->where('id', $id)->first();
        return response()->json(['gateway' => $gateway], 201);
    }

    public function revokePermission(Request $request, string $pluginId, string $permissionId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $deleted = DB::table('plugin_permissions')
            ->where('tenant_id', $tenantId)
            ->where('plugin_id', $pluginId)
            ->where('id', $permissionId)
            ->delete();
        if (! $deleted) return response()->json(['message' => 'Plugin permission not found.'], 404);
        return response()->json(['deleted' => true]);
    }
}
