<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class PageBuilderController
{
    public function widgets(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $widgets = DB::table('page_builder_widgets')
            ->where('tenant_id', $tenantId)
            ->where('status', 'active')
            ->orderBy('name')
            ->get([
                'id',
                'widget_key',
                'name',
                'configuration_schema',
                'renderer',
                'status',
            ]);

        $pluginWidgets = DB::table('plugin_widgets')
            ->join('plugins', function ($join): void {
                $join->on('plugins.id', '=', 'plugin_widgets.plugin_id')
                    ->on('plugins.tenant_id', '=', 'plugin_widgets.tenant_id');
            })
            ->where('plugin_widgets.tenant_id', $tenantId)
            ->where('plugins.status', 'enabled')
            ->where('plugin_widgets.status', 'registered')
            ->get([
                'plugin_widgets.id',
                'plugin_widgets.widget_key',
                'plugin_widgets.name',
                'plugin_widgets.configuration_schema',
                'plugin_widgets.renderer',
                DB::raw("'active' as status"),
            ])
            ->map(function ($widget): object {
                $widget->configuration_schema = json_decode($widget->configuration_schema, true);
                $widget->widget_key = 'plugin.'.$widget->widget_key;
                return $widget;
            });

        if ($widgets->isEmpty()) {
            $widgets = collect([
                ['id' => null, 'widget_key' => 'heading', 'name' => 'Heading', 'configuration_schema' => ['type' => 'object'], 'renderer' => 'heading', 'status' => 'active'],
                ['id' => null, 'widget_key' => 'text', 'name' => 'Text', 'configuration_schema' => ['type' => 'object'], 'renderer' => 'text', 'status' => 'active'],
                ['id' => null, 'widget_key' => 'button', 'name' => 'Button', 'configuration_schema' => ['type' => 'object'], 'renderer' => 'button', 'status' => 'active'],
                ['id' => null, 'widget_key' => 'image', 'name' => 'Image', 'configuration_schema' => ['type' => 'object'], 'renderer' => 'image', 'status' => 'active'],
                ['id' => null, 'widget_key' => 'columns', 'name' => 'Columns', 'configuration_schema' => ['type' => 'object'], 'renderer' => 'columns', 'status' => 'active'],
                ['id' => null, 'widget_key' => 'spacer', 'name' => 'Spacer', 'configuration_schema' => ['type' => 'object'], 'renderer' => 'spacer', 'status' => 'active'],
                ['id' => null, 'widget_key' => 'section', 'name' => 'Section', 'configuration_schema' => ['type' => 'object'], 'renderer' => 'section', 'status' => 'active'],
            ]);
        } else {
            $widgets = $widgets->map(function ($widget): object {
                $widget->configuration_schema = json_decode($widget->configuration_schema, true);
                return $widget;
            });
        }
        if ($pluginWidgets->isNotEmpty()) {
            $widgets = $widgets->concat($pluginWidgets);
        }

        return response()->json(['widgets' => $widgets]);
    }

    public function pages(Request $request): JsonResponse
    {
        $pages = DB::table('page_builder_pages')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->orderByDesc('updated_at')
            ->get([
                'id',
                'slug',
                'locale',
                'title',
                'status',
                'draft_layout',
                'published_layout',
                'layout_schema_version',
                'published_at',
                'updated_at',
            ])
            ->map(function ($page): object {
                $page->draft_layout = json_decode($page->draft_layout, true);
                $page->published_layout = $page->published_layout ? json_decode($page->published_layout, true) : null;
                return $page;
            });

        return response()->json(['pages' => $pages]);
    }

    public function createPage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:250'],
            'slug' => ['required', 'string', 'max:250', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'locale' => ['sometimes', 'string', 'max:35'],
            'draft_layout' => ['sometimes', 'array'],
        ]);
        $tenantId = $request->attributes->get('nexora.tenant_id');

        if (DB::table('page_builder_pages')
            ->where('tenant_id', $tenantId)
            ->where('slug', $data['slug'])
            ->where('locale', $data['locale'] ?? 'en')
            ->exists()) {
            return response()->json(['message' => 'A page with this slug and locale already exists.'], 409);
        }

        $now = now();
        $layout = $data['draft_layout'] ?? ['version' => 1, 'children' => []];
        try {
            $this->validateLayout($layout);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        $pageId = (string) Str::uuid();
        DB::transaction(function () use ($pageId, $tenantId, $data, $layout, $request, $now): void {
            DB::table('page_builder_pages')->insert([
                'id' => $pageId,
                'tenant_id' => $tenantId,
                'slug' => $data['slug'],
                'locale' => $data['locale'] ?? 'en',
                'title' => $data['title'],
                'status' => 'draft',
                'draft_layout' => json_encode($layout, JSON_THROW_ON_ERROR),
                'layout_schema_version' => 1,
                'created_by' => $request->attributes->get('nexora.user_id'),
                'updated_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('page_builder_revisions')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'page_id' => $pageId,
                'revision_number' => 1,
                'layout' => json_encode($layout, JSON_THROW_ON_ERROR),
                'change_note' => 'Initial draft',
                'created_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => $now,
            ]);
        });

        return $this->showPage($request, $pageId)->setStatusCode(201);
    }

    public function showPage(Request $request, string $pageId): JsonResponse
    {
        $page = DB::table('page_builder_pages')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->where('id', $pageId)
            ->first();

        if (! $page) {
            return response()->json(['message' => 'Page not found.'], 404);
        }

        $page->draft_layout = json_decode($page->draft_layout, true);
        $page->published_layout = $page->published_layout ? json_decode($page->published_layout, true) : null;

        return response()->json(['page' => $page]);
    }

    public function updatePage(Request $request, string $pageId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $page = DB::table('page_builder_pages')
            ->where('tenant_id', $tenantId)
            ->where('id', $pageId)
            ->first(['id', 'revision_number']);

        if (! $page) {
            return response()->json(['message' => 'Page not found.'], 404);
        }

        $data = $request->validate([
            'title' => ['sometimes', 'required', 'string', 'max:250'],
            'slug' => ['sometimes', 'required', 'string', 'max:250', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'locale' => ['sometimes', 'required', 'string', 'max:35'],
            'draft_layout' => ['sometimes', 'required', 'array'],
            'change_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $updates = [];
        foreach (['title', 'slug', 'locale'] as $field) {
            if (array_key_exists($field, $data)) {
                $updates[$field] = $data[$field];
            }
        }

        if (array_key_exists('draft_layout', $data)) {
            try {
                $this->validateLayout($data['draft_layout']);
            } catch (\InvalidArgumentException $exception) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }
            $updates['draft_layout'] = json_encode($data['draft_layout'], JSON_THROW_ON_ERROR);
        }

        $updates['updated_by'] = $request->attributes->get('nexora.user_id');
        $updates['updated_at'] = now();

        DB::transaction(function () use ($tenantId, $pageId, $data, $updates, $request): void {
            DB::table('page_builder_pages')
                ->where('tenant_id', $tenantId)
                ->where('id', $pageId)
                ->update($updates);

            if (array_key_exists('draft_layout', $data)) {
                $revisionNumber = (int) DB::table('page_builder_revisions')
                    ->where('tenant_id', $tenantId)
                    ->where('page_id', $pageId)
                    ->max('revision_number') + 1;
                DB::table('page_builder_revisions')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'page_id' => $pageId,
                    'revision_number' => $revisionNumber,
                    'layout' => json_encode($data['draft_layout'], JSON_THROW_ON_ERROR),
                    'change_note' => $data['change_note'] ?? null,
                    'created_by' => $request->attributes->get('nexora.user_id'),
                    'created_at' => now(),
                ]);
            }
        });

        return $this->showPage($request, $pageId);
    }

    public function publishPage(Request $request, string $pageId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $page = DB::table('page_builder_pages')
            ->where('tenant_id', $tenantId)
            ->where('id', $pageId)
            ->first(['id', 'draft_layout']);
        if (! $page) {
            return response()->json(['message' => 'Page not found.'], 404);
        }

        $draftLayout = json_decode($page->draft_layout, true, 512, JSON_THROW_ON_ERROR);
        try {
            $this->validateLayout($draftLayout);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        $now = now();

        DB::table('page_builder_pages')
            ->where('tenant_id', $tenantId)
            ->where('id', $pageId)
            ->update([
                'published_layout' => json_encode($draftLayout, JSON_THROW_ON_ERROR),
                'status' => 'published',
                'published_at' => $now,
                'updated_by' => $request->attributes->get('nexora.user_id'),
                'updated_at' => $now,
            ]);

        return $this->showPage($request, $pageId);
    }

    public function revisions(Request $request, string $pageId): JsonResponse
    {
        $revisions = DB::table('page_builder_revisions')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->where('page_id', $pageId)
            ->orderByDesc('revision_number')
            ->get(['id', 'revision_number', 'layout', 'change_note', 'created_by', 'created_at'])
            ->map(function ($revision): object {
                $revision->layout = json_decode($revision->layout, true);
                return $revision;
            });

        return response()->json(['revisions' => $revisions]);
    }

    public function restoreRevision(Request $request, string $pageId, string $revisionId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $revision = DB::table('page_builder_revisions')
            ->where('tenant_id', $tenantId)
            ->where('page_id', $pageId)
            ->where('id', $revisionId)
            ->first(['layout']);
        if (! $revision) {
            return response()->json(['message' => 'Revision not found.'], 404);
        }

        $layout = json_decode($revision->layout, true, 512, JSON_THROW_ON_ERROR);
        try {
            $this->validateLayout($layout);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        $payload = $request->merge([
            'draft_layout' => $layout,
            'change_note' => 'Restored from revision',
        ]);

        return $this->updatePage($payload, $pageId);
    }

    public function theme(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $theme = DB::table('theme_settings')->where('tenant_id', $tenantId)->first();
        if (! $theme) {
            return response()->json([
                'theme' => [
                    'preset_name' => 'default',
                    'colors' => ['primary' => '#2563eb', 'secondary' => '#64748b', 'background' => '#ffffff', 'text' => '#0f172a'],
                    'typography' => ['fontFamily' => 'Inter, sans-serif', 'baseSize' => 16, 'headingScale' => 1.25],
                    'spacing' => ['unit' => 8, 'container' => 1280],
                    'breakpoints' => ['desktop' => 1440, 'tablet' => 768, 'mobile' => 375],
                    'custom_css' => '',
                ],
            ]);
        }

        $theme->colors = json_decode($theme->colors, true);
        $theme->typography = json_decode($theme->typography, true);
        $theme->spacing = json_decode($theme->spacing, true);
        $theme->breakpoints = json_decode($theme->breakpoints, true);
        return response()->json(['theme' => $theme]);
    }

    public function updateTheme(Request $request): JsonResponse
    {
        $data = $request->validate([
            'preset_name' => ['sometimes', 'string', 'max:100'],
            'colors' => ['sometimes', 'array'],
            'typography' => ['sometimes', 'array'],
            'spacing' => ['sometimes', 'array'],
            'breakpoints' => ['sometimes', 'array'],
            'custom_css' => ['sometimes', 'nullable', 'string', 'max:100000'],
        ]);
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $now = now();
        $jsonFields = ['colors', 'typography', 'spacing', 'breakpoints'];
        foreach ($jsonFields as $field) {
            if (array_key_exists($field, $data)) {
                $data[$field] = json_encode($data[$field], JSON_THROW_ON_ERROR);
            }
        }
        $data['updated_at'] = $now;

        $existing = DB::table('theme_settings')->where('tenant_id', $tenantId)->first(['id']);
        if ($existing) {
            DB::table('theme_settings')->where('tenant_id', $tenantId)->update($data);
        } else {
            DB::table('theme_settings')->insert(array_merge([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'created_at' => $now,
            ], $data));
        }

        return $this->theme($request);
    }

    public function regions(Request $request): JsonResponse
    {
        $regions = DB::table('page_builder_regions')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->orderBy('region_type')
            ->orderBy('name')
            ->get()
            ->map(function ($region): object {
                $region->draft_layout = json_decode($region->draft_layout, true);
                $region->published_layout = $region->published_layout ? json_decode($region->published_layout, true) : null;
                $region->conditions = json_decode($region->conditions, true);
                return $region;
            });

        return response()->json(['regions' => $regions]);
    }

    public function updateRegion(Request $request, string $regionId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'status' => ['sometimes', 'in:draft,published,archived'],
            'draft_layout' => ['sometimes', 'required', 'array'],
            'conditions' => ['sometimes', 'required', 'array'],
        ]);
        $exists = DB::table('page_builder_regions')
            ->where('tenant_id', $tenantId)
            ->where('id', $regionId)
            ->exists();
        if (! $exists) {
            return response()->json(['message' => 'Region not found.'], 404);
        }
        if (array_key_exists('draft_layout', $data)) {
            try {
                $this->validateLayout($data['draft_layout']);
            } catch (\InvalidArgumentException $exception) {
                return response()->json(['message' => $exception->getMessage()], 422);
            }
            $data['draft_layout'] = json_encode($data['draft_layout'], JSON_THROW_ON_ERROR);
        }
        if (array_key_exists('conditions', $data)) {
            $data['conditions'] = json_encode($data['conditions'], JSON_THROW_ON_ERROR);
        }
        $data['updated_by'] = $request->attributes->get('nexora.user_id');
        $data['updated_at'] = now();
        DB::table('page_builder_regions')
            ->where('tenant_id', $tenantId)
            ->where('id', $regionId)
            ->update($data);
        $region = DB::table('page_builder_regions')->where('tenant_id', $tenantId)->where('id', $regionId)->first();
        $region->draft_layout = json_decode($region->draft_layout, true);
        $region->published_layout = $region->published_layout ? json_decode($region->published_layout, true) : null;
        $region->conditions = json_decode($region->conditions, true);
        return response()->json(['region' => $region]);
    }

    public function upsertRegion(Request $request): JsonResponse
    {
        $data = $request->validate([
            'region_type' => ['required', 'in:header,footer'],
            'name' => ['required', 'string', 'max:150'],
            'draft_layout' => ['sometimes', 'array'],
            'conditions' => ['sometimes', 'array'],
        ]);
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $layout = $data['draft_layout'] ?? ['version' => 1, 'children' => []];
        try {
            $this->validateLayout($layout);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        $conditions = $data['conditions'] ?? [];
        $now = now();

        $regionId = (string) Str::uuid();
        DB::table('page_builder_regions')->updateOrInsert(
            [
                'tenant_id' => $tenantId,
                'region_type' => $data['region_type'],
                'name' => $data['name'],
            ],
            [
                'id' => $regionId,
                'draft_layout' => json_encode($layout, JSON_THROW_ON_ERROR),
                'conditions' => json_encode($conditions, JSON_THROW_ON_ERROR),
                'status' => 'draft',
                'created_by' => $request->attributes->get('nexora.user_id'),
                'updated_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => $now,
                'updated_at' => $now,
            ]
        );

        $region = DB::table('page_builder_regions')
            ->where('tenant_id', $tenantId)
            ->where('region_type', $data['region_type'])
            ->where('name', $data['name'])
            ->first();
        $region->draft_layout = json_decode($region->draft_layout, true);
        $region->published_layout = $region->published_layout ? json_decode($region->published_layout, true) : null;
        $region->conditions = json_decode($region->conditions, true);
        return response()->json(['region' => $region], 201);
    }

    public function publishRegion(Request $request, string $regionId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $region = DB::table('page_builder_regions')
            ->where('tenant_id', $tenantId)
            ->where('id', $regionId)
            ->first(['id', 'draft_layout']);
        if (! $region) {
            return response()->json(['message' => 'Region not found.'], 404);
        }
        $layout = json_decode($region->draft_layout, true, 512, JSON_THROW_ON_ERROR);
        try {
            $this->validateLayout($layout);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage()], 422);
        }
        DB::table('page_builder_regions')
            ->where('tenant_id', $tenantId)
            ->where('id', $regionId)
            ->update([
                'published_layout' => json_encode($layout, JSON_THROW_ON_ERROR),
                'status' => 'published',
                'published_at' => now(),
                'updated_by' => $request->attributes->get('nexora.user_id'),
                'updated_at' => now(),
            ]);
        return $this->regions($request);
    }

    private function validateLayout(array $layout): void
    {
        $depth = 0;
        $nodeCount = 0;
        $visit = function (array $node, int $level) use (&$visit, &$depth, &$nodeCount): void {
            $depth = max($depth, $level);
            if ($level > 20) {
                throw new \InvalidArgumentException('Layout nesting exceeds the maximum depth.');
            }
            $nodeCount++;
            if ($nodeCount > 1000) {
                throw new \InvalidArgumentException('Layout contains too many widgets.');
            }
            if (! array_key_exists('id', $node) || ! is_string($node['id']) || trim($node['id']) === '') {
                throw new \InvalidArgumentException('Each widget node requires a stable id.');
            }
            if (! array_key_exists('type', $node) || ! is_string($node['type']) || trim($node['type']) === '') {
                throw new \InvalidArgumentException('Each widget node requires a type.');
            }
            if (array_key_exists('props', $node) && ! is_array($node['props'])) {
                throw new \InvalidArgumentException('Widget props must be an object.');
            }
            if (isset($node['children'])) {
                if (! is_array($node['children'])) {
                    throw new \InvalidArgumentException('Widget children must be an array.');
                }
                foreach ($node['children'] as $child) {
                    if (! is_array($child)) {
                        throw new \InvalidArgumentException('Widget nodes must be objects.');
                    }
                    $visit($child, $level + 1);
                }
            }
        };

        if (! array_key_exists('version', $layout) || ! is_int($layout['version']) || $layout['version'] < 1) {
            throw new \InvalidArgumentException('Layout version must be a positive integer.');
        }
        if (! array_key_exists('children', $layout) || ! is_array($layout['children'])) {
            throw new \InvalidArgumentException('Layout must contain a children array.');
        }
        foreach ($layout['children'] as $node) {
            if (! is_array($node)) {
                throw new \InvalidArgumentException('Widget nodes must be objects.');
            }
            $visit($node, 1);
        }
    }
}
