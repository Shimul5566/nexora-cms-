<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CmsController
{
    public function contentTypes(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $types = DB::table('content_types')
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->get(['id', 'name', 'slug', 'description', 'icon', 'is_singleton', 'status', 'created_at', 'updated_at']);
        foreach ($types as $type) {
            $type->fields = DB::table('content_type_fields')
                ->where('tenant_id', $tenantId)
                ->where('content_type_id', $type->id)
                ->orderBy('position')
                ->get();
        }
        return response()->json(['content_types' => $types]);
    }

    public function createContentType(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'slug' => ['required', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'string'],
            'icon' => ['nullable', 'string', 'max:100'],
            'is_singleton' => ['sometimes', 'boolean'],
            'fields' => ['sometimes', 'array', 'max:100'],
            'fields.*.key' => ['required_with:fields', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/'],
            'fields.*.label' => ['required_with:fields', 'string', 'max:200'],
            'fields.*.field_type' => ['required_with:fields', 'in:text,textarea,rich_text,number,boolean,date,datetime,image,video,relation,select,tags,json,repeater,dynamic'],
            'fields.*.required' => ['sometimes', 'boolean'],
            'fields.*.localized' => ['sometimes', 'boolean'],
            'fields.*.repeatable' => ['sometimes', 'boolean'],
        ]);
        if (DB::table('content_types')->where('tenant_id', $tenantId)->where('slug', $data['slug'])->exists()) {
            return response()->json(['message' => 'A content type with this slug already exists.'], 409);
        }

        $id = (string) Str::uuid();
        $now = now();
        DB::transaction(function () use ($tenantId, $id, $data, $now, $request): void {
            DB::table('content_types')->insert([
                'id' => $id,
                'tenant_id' => $tenantId,
                'name' => $data['name'],
                'slug' => $data['slug'],
                'description' => $data['description'] ?? null,
                'icon' => $data['icon'] ?? null,
                'is_singleton' => $data['is_singleton'] ?? false,
                'status' => 'active',
                'created_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            foreach ($data['fields'] ?? [] as $position => $field) {
                DB::table('content_type_fields')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'content_type_id' => $id,
                    'key' => $field['key'],
                    'label' => $field['label'],
                    'field_type' => $field['field_type'],
                    'description' => $field['description'] ?? null,
                    'required' => $field['required'] ?? false,
                    'localized' => $field['localized'] ?? false,
                    'repeatable' => $field['repeatable'] ?? false,
                    'position' => $position,
                    'validation' => json_encode($field['validation'] ?? [], JSON_THROW_ON_ERROR),
                    'options' => json_encode($field['options'] ?? [], JSON_THROW_ON_ERROR),
                    'default_value' => array_key_exists('default_value', $field)
                        ? json_encode($field['default_value'], JSON_THROW_ON_ERROR)
                        : null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        });
        return $this->showContentType($request, $id)->setStatusCode(201);
    }

    public function showContentType(Request $request, string $typeId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $type = DB::table('content_types')->where('tenant_id', $tenantId)->where('id', $typeId)->first();
        if (! $type) return response()->json(['message' => 'Content type not found.'], 404);
        $type->fields = DB::table('content_type_fields')
            ->where('tenant_id', $tenantId)
            ->where('content_type_id', $typeId)
            ->orderBy('position')
            ->get();
        return response()->json(['content_type' => $type]);
    }

    public function updateContentType(Request $request, string $typeId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => ['sometimes', 'required', 'string', 'max:150', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['sometimes', 'nullable', 'string'],
            'icon' => ['sometimes', 'nullable', 'string', 'max:100'],
            'is_singleton' => ['sometimes', 'boolean'],
            'status' => ['sometimes', 'in:active,archived'],
            'fields' => ['sometimes', 'array', 'max:100'],
            'fields.*.key' => ['required_with:fields', 'string', 'max:100', 'regex:/^[a-z][a-z0-9_]*$/'],
            'fields.*.label' => ['required_with:fields', 'string', 'max:200'],
            'fields.*.field_type' => ['required_with:fields', 'in:text,textarea,rich_text,number,boolean,date,datetime,image,video,relation,select,tags,json,repeater,dynamic'],
        ]);
        $type = DB::table('content_types')->where('tenant_id', $tenantId)->where('id', $typeId)->first();
        if (! $type) return response()->json(['message' => 'Content type not found.'], 404);
        DB::transaction(function () use ($tenantId, $typeId, $data): void {
            $updates = array_intersect_key($data, array_flip(['name', 'slug', 'description', 'icon', 'is_singleton', 'status']));
            $updates['updated_at'] = now();
            DB::table('content_types')->where('tenant_id', $tenantId)->where('id', $typeId)->update($updates);
            if (array_key_exists('fields', $data)) {
                $existingKeys = collect(DB::table('content_type_fields')
                    ->where('tenant_id', $tenantId)
                    ->where('content_type_id', $typeId)
                    ->get(['id', 'key'])
                    ->mapWithKeys(fn ($field) => [$field->key => $field->id])
                );
                $submittedKeys = [];
                foreach ($data['fields'] as $position => $field) {
                    $submittedKeys[] = $field['key'];
                    $fieldId = $existingKeys->get($field['key']) ?? (string) Str::uuid();
                    DB::table('content_type_fields')->updateOrInsert(
                        ['id' => $fieldId, 'tenant_id' => $tenantId, 'content_type_id' => $typeId],
                        [
                            'key' => $field['key'],
                            'label' => $field['label'],
                            'field_type' => $field['field_type'],
                            'description' => $field['description'] ?? null,
                            'required' => $field['required'] ?? false,
                            'localized' => $field['localized'] ?? false,
                            'repeatable' => $field['repeatable'] ?? false,
                            'position' => $position,
                            'validation' => json_encode($field['validation'] ?? [], JSON_THROW_ON_ERROR),
                            'options' => json_encode($field['options'] ?? [], JSON_THROW_ON_ERROR),
                            'default_value' => array_key_exists('default_value', $field)
                                ? json_encode($field['default_value'], JSON_THROW_ON_ERROR)
                                : null,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]
                    );
                }
                DB::table('content_type_fields')
                    ->where('tenant_id', $tenantId)
                    ->where('content_type_id', $typeId)
                    ->whereNotIn('key', $submittedKeys)
                    ->delete();
            }
        });
        return $this->showContentType($request, $typeId);
    }

    public function entries(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $query = DB::table('entries')->where('tenant_id', $tenantId)->whereNull('deleted_at');
        if ($request->query('content_type_id')) $query->where('content_type_id', $request->query('content_type_id'));
        if ($request->query('status')) $query->where('status', $request->query('status'));
        if ($request->query('q')) {
            $q = '%'.strtolower((string) $request->query('q')).'%';
            $query->whereExists(function ($sub) use ($q): void {
                $sub->selectRaw('1')->from('entry_localizations')
                    ->whereColumn('entry_localizations.entry_id', 'entries.id')
                    ->whereRaw('LOWER(COALESCE(title, \'\')) LIKE ?', [$q]);
            });
        }
        $entries = $query->orderByDesc('updated_at')->paginate((int) $request->query('per_page', 25));
        return response()->json($entries);
    }

    public function createEntry(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'content_type_id' => ['required', 'uuid'],
            'slug' => ['nullable', 'string', 'max:250', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'locale' => ['sometimes', 'string', 'max:35'],
            'title' => ['sometimes', 'nullable', 'string', 'max:500'],
            'data' => ['sometimes', 'array'],
            'publish_at' => ['nullable', 'date'],
        ]);
        $type = DB::table('content_types')->where('tenant_id', $tenantId)->where('id', $data['content_type_id'])->where('status', 'active')->first();
        if (! $type) return response()->json(['message' => 'Content type not found.'], 404);
        if (! empty($data['slug']) && DB::table('entries')->where('tenant_id', $tenantId)->where('content_type_id', $type->id)->where('slug', $data['slug'])->exists()) {
            return response()->json(['message' => 'An entry with this slug already exists.'], 409);
        }

        $entryId = (string) Str::uuid();
        $locale = $data['locale'] ?? 'en';
        $payload = $data['data'] ?? [];
        $now = now();
        $status = isset($data['publish_at']) ? 'scheduled' : 'draft';
        DB::transaction(function () use ($tenantId, $entryId, $type, $data, $locale, $payload, $now, $status, $request): void {
            DB::table('entries')->insert([
                'id' => $entryId,
                'tenant_id' => $tenantId,
                'content_type_id' => $type->id,
                'slug' => $data['slug'] ?? null,
                'status' => $status,
                'publish_at' => $data['publish_at'] ?? null,
                'metadata' => '{}',
                'created_by' => $request->attributes->get('nexora.user_id'),
                'updated_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('entry_localizations')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'entry_id' => $entryId,
                'locale' => $locale,
                'slug' => $data['slug'] ?? null,
                'title' => $data['title'] ?? null,
                'data' => json_encode($payload, JSON_THROW_ON_ERROR),
                'status' => 'draft',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            DB::table('entry_versions')->insert([
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'entry_id' => $entryId,
                'locale' => $locale,
                'version_number' => 1,
                'data' => json_encode([
                    'title' => $data['title'] ?? null,
                    'slug' => $data['slug'] ?? null,
                    'fields' => $payload,
                ], JSON_THROW_ON_ERROR),
                'change_note' => 'Initial draft',
                'created_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => $now,
            ]);
        });
        return $this->showEntry($request, $entryId)->setStatusCode(201);
    }

    public function showEntry(Request $request, string $entryId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $entry = DB::table('entries')->where('tenant_id', $tenantId)->where('id', $entryId)->whereNull('deleted_at')->first();
        if (! $entry) return response()->json(['message' => 'Entry not found.'], 404);
        $entry->localizations = DB::table('entry_localizations')->where('tenant_id', $tenantId)->where('entry_id', $entryId)->get();
        $entry->type = DB::table('content_types')->where('tenant_id', $tenantId)->where('id', $entry->content_type_id)->first();
        $entry->fields = DB::table('content_type_fields')->where('tenant_id', $tenantId)->where('content_type_id', $entry->content_type_id)->orderBy('position')->get();
        return response()->json(['entry' => $entry]);
    }

    public function updateEntry(Request $request, string $entryId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'slug' => ['sometimes', 'nullable', 'string', 'max:250', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'status' => ['sometimes', 'in:draft,in_review,scheduled,published,archived'],
            'publish_at' => ['nullable', 'date'],
            'unpublish_at' => ['nullable', 'date'],
            'metadata' => ['sometimes', 'array'],
            'locale' => ['sometimes', 'required', 'string', 'max:35'],
            'title' => ['sometimes', 'nullable', 'string', 'max:500'],
            'data' => ['sometimes', 'array'],
            'change_note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $entry = DB::table('entries')->where('tenant_id', $tenantId)->where('id', $entryId)->whereNull('deleted_at')->first();
        if (! $entry) return response()->json(['message' => 'Entry not found.'], 404);

        $now = now();
        DB::transaction(function () use ($tenantId, $entryId, $data, $request, $now, $entry): void {
            $entryUpdates = ['updated_by' => $request->attributes->get('nexora.user_id'), 'updated_at' => $now];
            foreach (['slug', 'status', 'publish_at', 'unpublish_at'] as $field) {
                if (array_key_exists($field, $data)) $entryUpdates[$field] = $data[$field];
            }
            if (array_key_exists('metadata', $data)) $entryUpdates['metadata'] = json_encode($data['metadata'], JSON_THROW_ON_ERROR);
            if (($data['status'] ?? null) === 'published') $entryUpdates['published_at'] = $now;
            DB::table('entries')->where('tenant_id', $tenantId)->where('id', $entryId)->update($entryUpdates);

            if (array_key_exists('data', $data) || array_key_exists('title', $data)) {
                $locale = $data['locale'] ?? 'en';
                $existing = DB::table('entry_localizations')->where('tenant_id', $tenantId)->where('entry_id', $entryId)->where('locale', $locale)->first();
                $payload = $data['data'] ?? [];
                $title = array_key_exists('title', $data) ? $data['title'] : ($existing?->title);
                if ($existing) {
                    DB::table('entry_localizations')->where('tenant_id', $tenantId)->where('id', $existing->id)->update([
                        'title' => $title,
                        'data' => json_encode(array_key_exists('data', $data) ? $payload : json_decode($existing->data, true), JSON_THROW_ON_ERROR),
                        'status' => ($data['status'] ?? null) === 'published' ? 'published' : (($data['status'] ?? null) === 'archived' ? 'archived' : 'draft'),
                        'published_at' => ($data['status'] ?? null) === 'published' ? $now : $existing->published_at,
                        'updated_at' => $now,
                    ]);
                } else {
                    DB::table('entry_localizations')->insert([
                        'id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'entry_id' => $entryId,
                        'locale' => $locale,
                        'slug' => $data['slug'] ?? $entry->slug,
                        'title' => $title,
                        'data' => json_encode($payload, JSON_THROW_ON_ERROR),
                        'status' => ($data['status'] ?? null) === 'published' ? 'published' : 'draft',
                        'published_at' => ($data['status'] ?? null) === 'published' ? $now : null,
                        'created_at' => $now,
                        'updated_at' => $now,
                    ]);
                }
                $nextVersion = ((int) DB::table('entry_versions')->where('tenant_id', $tenantId)->where('entry_id', $entryId)->where('locale', $locale)->max('version_number')) + 1;
                DB::table('entry_versions')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'entry_id' => $entryId,
                    'locale' => $locale,
                    'version_number' => $nextVersion,
                    'data' => json_encode(['title' => $title, 'slug' => $data['slug'] ?? $entry->slug, 'fields' => $payload], JSON_THROW_ON_ERROR),
                    'change_note' => $data['change_note'] ?? null,
                    'created_by' => $request->attributes->get('nexora.user_id'),
                    'created_at' => $now,
                ]);
            }
        });
        return $this->showEntry($request, $entryId);
    }

    public function publishEntry(Request $request, string $entryId): JsonResponse
    {
        return $this->setEntryStatus($request, $entryId, 'published');
    }

    public function scheduleEntry(Request $request, string $entryId): JsonResponse
    {
        $data = $request->validate(['publish_at' => ['required', 'date', 'after:now']]);
        $request->merge(['status' => 'scheduled', 'publish_at' => $data['publish_at']]);
        return $this->updateEntry($request, $entryId);
    }

    public function archiveEntry(Request $request, string $entryId): JsonResponse
    {
        return $this->setEntryStatus($request, $entryId, 'archived');
    }

    public function deleteEntry(Request $request, string $entryId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $deleted = DB::table('entries')
            ->where('tenant_id', $tenantId)
            ->where('id', $entryId)
            ->whereNull('deleted_at')
            ->update([
                'deleted_at' => now(),
                'status' => 'archived',
                'updated_by' => $request->attributes->get('nexora.user_id'),
                'updated_at' => now(),
            ]);
        if (! $deleted) return response()->json(['message' => 'Entry not found.'], 404);
        return response()->json(['deleted' => true]);
    }

    private function setEntryStatus(Request $request, string $entryId, string $status): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $entry = DB::table('entries')->where('tenant_id', $tenantId)->where('id', $entryId)->whereNull('deleted_at')->first();
        if (! $entry) return response()->json(['message' => 'Entry not found.'], 404);
        DB::table('entries')->where('tenant_id', $tenantId)->where('id', $entryId)->update([
            'status' => $status,
            'published_at' => $status === 'published' ? now() : $entry->published_at,
            'updated_by' => $request->attributes->get('nexora.user_id'),
            'updated_at' => now(),
        ]);
        DB::table('entry_localizations')->where('tenant_id', $tenantId)->where('entry_id', $entryId)->update([
            'status' => $status === 'published' ? 'published' : ($status === 'archived' ? 'archived' : 'draft'),
            'published_at' => $status === 'published' ? now() : DB::raw('published_at'),
            'updated_at' => now(),
        ]);
        return $this->showEntry($request, $entryId);
    }

    public function revisions(Request $request, string $entryId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $revisions = DB::table('entry_versions')
            ->where('tenant_id', $tenantId)
            ->where('entry_id', $entryId)
            ->orderByDesc('created_at')
            ->get();
        return response()->json(['revisions' => $revisions]);
    }

    public function restoreRevision(Request $request, string $entryId, string $revisionId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $revision = DB::table('entry_versions')
            ->where('tenant_id', $tenantId)
            ->where('entry_id', $entryId)
            ->where('id', $revisionId)
            ->first();
        if (! $revision) return response()->json(['message' => 'Revision not found.'], 404);
        $snapshot = json_decode($revision->data, true);
        $request->merge([
            'locale' => $revision->locale,
            'title' => $snapshot['title'] ?? null,
            'slug' => $snapshot['slug'] ?? null,
            'data' => $snapshot['fields'] ?? [],
            'change_note' => 'Restored from revision',
        ]);
        return $this->updateEntry($request, $entryId);
    }

    public function blocks(Request $request): JsonResponse
    {
        $blocks = DB::table('reusable_content_blocks')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->where('status', 'active')
            ->orderBy('name')
            ->get();
        return response()->json(['blocks' => $blocks]);
    }

    public function createBlock(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:200'],
            'slug' => ['required', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['nullable', 'string'],
            'category' => ['nullable', 'string', 'max:100'],
            'block_layout' => ['sometimes', 'array'],
        ]);
        if (DB::table('reusable_content_blocks')->where('tenant_id', $tenantId)->where('slug', $data['slug'])->exists()) {
            return response()->json(['message' => 'A reusable block with this slug exists.'], 409);
        }
        $layout = $data['block_layout'] ?? ['version' => 1, 'children' => []];
        $id = (string) Str::uuid();
        DB::table('reusable_content_blocks')->insert([
            'id' => $id,
            'tenant_id' => $tenantId,
            'name' => $data['name'],
            'slug' => $data['slug'],
            'description' => $data['description'] ?? null,
            'category' => $data['category'] ?? null,
            'block_layout' => json_encode($layout, JSON_THROW_ON_ERROR),
            'status' => 'active',
            'created_by' => $request->attributes->get('nexora.user_id'),
            'updated_by' => $request->attributes->get('nexora.user_id'),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $block = DB::table('reusable_content_blocks')->where('tenant_id', $tenantId)->where('id', $id)->first();
        return response()->json(['block' => $block], 201);
    }

    public function updateBlock(Request $request, string $blockId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:200'],
            'slug' => ['sometimes', 'required', 'string', 'max:200', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'description' => ['sometimes', 'nullable', 'string'],
            'category' => ['sometimes', 'nullable', 'string', 'max:100'],
            'status' => ['sometimes', 'in:active,archived'],
            'block_layout' => ['sometimes', 'array'],
        ]);
        if (array_key_exists('block_layout', $data)) {
            $data['block_layout'] = json_encode($data['block_layout'], JSON_THROW_ON_ERROR);
        }
        $data['updated_by'] = $request->attributes->get('nexora.user_id');
        $data['updated_at'] = now();
        $updated = DB::table('reusable_content_blocks')
            ->where('tenant_id', $tenantId)
            ->where('id', $blockId)
            ->update($data);
        if (! $updated) return response()->json(['message' => 'Reusable block not found.'], 404);
        $block = DB::table('reusable_content_blocks')->where('tenant_id', $tenantId)->where('id', $blockId)->first();
        return response()->json(['block' => $block]);
    }

    public function deleteBlock(Request $request, string $blockId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $deleted = DB::table('reusable_content_blocks')
            ->where('tenant_id', $tenantId)
            ->where('id', $blockId)
            ->update([
                'status' => 'archived',
                'updated_by' => $request->attributes->get('nexora.user_id'),
                'updated_at' => now(),
            ]);
        if (! $deleted) return response()->json(['message' => 'Reusable block not found.'], 404);
        return response()->json(['deleted' => true]);
    }
}
