<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class AiBuilderController
{
    public function generate(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'prompt' => ['required', 'string', 'min:10', 'max:10000'],
            'page_id' => ['nullable', 'uuid'],
            'style' => ['sometimes', 'string', 'max:100'],
            'device' => ['sometimes', 'in:desktop,tablet,mobile'],
        ]);

        $response = Http::timeout(30)
            ->acceptJson()
            ->post(rtrim((string) env('AI_SERVICE_INTERNAL_URL', 'http://localhost:3001'), '/').'/api/ai/generate-layout', [
                'tenant_id' => $tenantId,
                'prompt' => $data['prompt'],
                'style' => $data['style'] ?? 'modern',
                'device' => $data['device'] ?? 'desktop',
            ]);
        if (! $response->successful()) {
            return response()->json(['message' => 'AI layout generation is temporarily unavailable.'], 502);
        }

        $layout = $response->json('layout');
        $explanation = $response->json('explanation') ?? [];
        if (! is_array($layout) || ! is_array($layout['children'] ?? null)) {
            return response()->json(['message' => 'AI service returned an invalid layout.'], 502);
        }

        $id = (string) Str::uuid();
        $now = now();
        DB::table('ai_layout_generations')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'page_id' => $data['page_id'] ?? null,
            'parent_generation_id' => null,
            'prompt' => $data['prompt'],
            'model_provider' => 'nexora-extractive',
            'model_name' => 'website-layout-v1',
            'layout' => json_encode($layout, JSON_THROW_ON_ERROR),
            'explanation' => json_encode($explanation, JSON_THROW_ON_ERROR),
            'status' => 'generated',
            'version_number' => 1,
            'created_by' => $request->attributes->get('nexora.user_id'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return response()->json([
            'generation' => [
                'id' => $id,
                'prompt' => $data['prompt'],
                'layout' => $layout,
                'explanation' => $explanation,
                'version_number' => 1,
            ],
        ], 201);
    }

    public function iterate(Request $request, string $generationId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'prompt' => ['required', 'string', 'min:3', 'max:10000'],
            'page_id' => ['nullable', 'uuid'],
        ]);
        $parent = DB::table('ai_layout_generations')
            ->where('tenant_id', $tenantId)
            ->where('id', $generationId)
            ->first();
        if (! $parent) return response()->json(['message' => 'Generation not found.'], 404);

        $parentLayout = json_decode($parent->layout, true);
        $response = Http::timeout(30)->acceptJson()->post(
            rtrim((string) env('AI_SERVICE_INTERNAL_URL', 'http://localhost:3001'), '/').'/api/ai/edit-layout',
            [
                'tenant_id' => $tenantId,
                'prompt' => $data['prompt'],
                'layout' => $parentLayout,
            ]
        );
        if (! $response->successful()) {
            return response()->json(['message' => 'AI layout iteration is unavailable.'], 502);
        }
        $layout = $response->json('layout');
        $explanation = $response->json('explanation') ?? [];
        if (! is_array($layout) || ! is_array($layout['children'] ?? null)) {
            return response()->json(['message' => 'AI service returned an invalid layout.'], 502);
        }
        $nextVersion = (int) $parent->version_number + 1;
        $id = (string) Str::uuid();
        $now = now();
        DB::table('ai_layout_generations')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'page_id' => $data['page_id'] ?? $parent->page_id,
            'parent_generation_id' => $generationId,
            'prompt' => $data['prompt'],
            'model_provider' => 'nexora-extractive',
            'model_name' => 'website-layout-v1',
            'layout' => json_encode($layout, JSON_THROW_ON_ERROR),
            'explanation' => json_encode($explanation, JSON_THROW_ON_ERROR),
            'status' => 'generated',
            'version_number' => $nextVersion,
            'created_by' => $request->attributes->get('nexora.user_id'),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        return response()->json([
            'generation' => [
                'id' => $id,
                'parent_generation_id' => $generationId,
                'prompt' => $data['prompt'],
                'layout' => $layout,
                'explanation' => $explanation,
                'version_number' => $nextVersion,
            ],
        ], 201);
    }

    public function apply(Request $request, string $generationId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $generation = DB::table('ai_layout_generations')
            ->where('tenant_id', $tenantId)
            ->where('id', $generationId)
            ->first();
        if (! $generation) return response()->json(['message' => 'Generation not found.'], 404);
        $layout = json_decode($generation->layout, true, 512, JSON_THROW_ON_ERROR);
        if (! $generation->page_id) {
            $data = $request->validate([
                'title' => ['required', 'string', 'max:250'],
                'slug' => ['required', 'string', 'max:250', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
                'locale' => ['sometimes', 'string', 'max:35'],
            ]);
            $pageId = (string) Str::uuid();
            $now = now();
            DB::transaction(function () use ($tenantId, $pageId, $generationId, $layout, $data, $request, $now): void {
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
                DB::table('ai_layout_generations')->where('tenant_id', $tenantId)->where('id', $generationId)->update([
                    'page_id' => $pageId,
                    'status' => 'applied',
                    'updated_at' => $now,
                ]);
            });
        } else {
            $pageId = $generation->page_id;
            DB::transaction(function () use ($tenantId, $pageId, $generationId, $layout, $request): void {
                DB::table('page_builder_pages')->where('tenant_id', $tenantId)->where('id', $pageId)->update([
                    'draft_layout' => json_encode($layout, JSON_THROW_ON_ERROR),
                    'updated_by' => $request->attributes->get('nexora.user_id'),
                    'updated_at' => now(),
                ]);
                DB::table('ai_layout_generations')->where('tenant_id', $tenantId)->where('id', $generationId)->update([
                    'status' => 'applied',
                    'updated_at' => now(),
                ]);
            });
        }
        return response()->json(['applied' => true, 'page_id' => $pageId]);
    }

    public function history(Request $request): JsonResponse
    {
        $history = DB::table('ai_layout_generations')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->orderByDesc('created_at')
            ->paginate((int) $request->query('per_page', 25));
        foreach ($history->items() as $generation) {
            $generation->layout = json_decode($generation->layout, true);
            $generation->explanation = json_decode($generation->explanation, true);
        }
        return response()->json($history);
    }
}
