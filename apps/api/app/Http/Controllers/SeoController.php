<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

class SeoController
{
    public function overview(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $latestAudit = DB::table('seo_audits')
            ->where('tenant_id', $tenantId)
            ->orderByDesc('created_at')
            ->first();
        $latestAuditIssues = $latestAudit
            ? DB::table('seo_audit_issues')->where('tenant_id', $tenantId)->where('audit_id', $latestAudit->id)->whereNull('resolved_at')->get()
            : collect();

        return response()->json([
            'audit' => $latestAudit,
            'issues' => $latestAuditIssues,
            'seo_metadata_count' => DB::table('seo_metadata')->where('tenant_id', $tenantId)->count(),
            'geo_profile_count' => DB::table('geo_profiles')->where('tenant_id', $tenantId)->count(),
            'llmo_profile_count' => DB::table('llmo_profiles')->where('tenant_id', $tenantId)->count(),
            'question_count' => DB::table('geo_topic_questions')->where('tenant_id', $tenantId)->count(),
            'chunk_count' => DB::table('llmo_semantic_chunks')->where('tenant_id', $tenantId)->count(),
            'redirect_count' => DB::table('redirects')->where('tenant_id', $tenantId)->where('active', true)->count(),
        ]);
    }

    public function metadata(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:80'],
            'entity_id' => ['required', 'uuid'],
            'locale' => ['sometimes', 'string', 'max:35'],
            'title' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'url', 'max:2048'],
            'robots_directives' => ['sometimes', 'array'],
            'open_graph' => ['sometimes', 'array'],
            'social_metadata' => ['sometimes', 'array'],
            'focus_terms' => ['sometimes', 'array'],
        ]);
        $locale = $data['locale'] ?? 'en';
        $values = [
            'title' => $data['title'] ?? null,
            'description' => $data['description'] ?? null,
            'canonical_url' => $data['canonical_url'] ?? null,
            'robots_directives' => json_encode($data['robots_directives'] ?? [], JSON_THROW_ON_ERROR),
            'open_graph' => json_encode($data['open_graph'] ?? [], JSON_THROW_ON_ERROR),
            'social_metadata' => json_encode($data['social_metadata'] ?? [], JSON_THROW_ON_ERROR),
            'focus_terms' => json_encode($data['focus_terms'] ?? [], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ];
        DB::table('seo_metadata')->updateOrInsert([
            'tenant_id' => $tenantId,
            'entity_type' => $data['entity_type'],
            'entity_id' => $data['entity_id'],
            'locale' => $locale,
        ], $values);
        $this->flushSeoCache($tenantId);
        $this->flushSeoCache($tenantId);
        $metadata = DB::table('seo_metadata')
            ->where('tenant_id', $tenantId)
            ->where('entity_type', $data['entity_type'])
            ->where('entity_id', $data['entity_id'])
            ->where('locale', $locale)
            ->first();
        return response()->json(['metadata' => $metadata]);
    }

    public function listMetadata(Request $request): JsonResponse
    {
        $rows = DB::table('seo_metadata')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->orderByDesc('updated_at')
            ->paginate((int) $request->query('per_page', 25));
        return response()->json($rows);
    }

    public function audit(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'target_type' => ['required', 'string', 'max:80'],
            'target_id' => ['nullable', 'uuid'],
            'target_url' => ['nullable', 'url', 'max:2048'],
            'title' => ['nullable', 'string', 'max:300'],
            'description' => ['nullable', 'string', 'max:500'],
            'canonical_url' => ['nullable', 'url', 'max:2048'],
            'h1_count' => ['sometimes', 'integer', 'min:0'],
            'image_count' => ['sometimes', 'integer', 'min:0'],
            'image_missing_alt_count' => ['sometimes', 'integer', 'min:0'],
            'robots' => ['nullable', 'string', 'max:250'],
            'status_code' => ['sometimes', 'integer', 'min:100', 'max:599'],
            'word_count' => ['sometimes', 'integer', 'min:0'],
        ]);

        $issues = [];
        $deduct = 0;
        $addIssue = function (string $severity, string $code, string $title, string $message, string $recommendation, array $evidence = []) use (&$issues, &$deduct): void {
            $points = match ($severity) {
                'critical' => 25,
                'high' => 15,
                'medium' => 8,
                'low' => 4,
                default => 1,
            };
            $deduct += $points;
            $issues[] = compact('severity', 'code', 'title', 'message', 'recommendation', 'evidence');
        };

        if (empty($data['title'])) {
            $addIssue('high', 'missing_title', 'Missing page title', 'The target does not define a title.', 'Add a unique, descriptive title of 30–60 characters.');
        } elseif (strlen($data['title']) < 30 || strlen($data['title']) > 60) {
            $addIssue('medium', 'title_length', 'Title length needs review', 'The title is outside the recommended 30–60 character range.', 'Write a concise title that describes the primary intent.');
        }
        if (empty($data['description'])) {
            $addIssue('high', 'missing_description', 'Missing meta description', 'The target does not define a meta description.', 'Add a unique 120–160 character description.');
        } elseif (strlen($data['description']) > 160) {
            $addIssue('medium', 'description_length', 'Meta description is long', 'The description exceeds the usual 160-character display range.', 'Shorten the description while preserving the call to action.');
        }
        if (empty($data['canonical_url'])) {
            $addIssue('medium', 'missing_canonical', 'Missing canonical URL', 'The target does not declare a canonical URL.', 'Set a self-referencing canonical URL.');
        }
        if (($data['h1_count'] ?? 0) !== 1) {
            $addIssue('medium', 'h1_count', 'H1 count is not exactly one', 'Exactly one H1 should describe the primary page topic.', 'Use one H1 and structure subordinate headings hierarchically.');
        }
        if (($data['image_missing_alt_count'] ?? 0) > 0) {
            $addIssue('medium', 'missing_image_alt', 'Images lack alternative text', 'Some images do not define meaningful alt text.', 'Add concise alt text; mark decorative images as decorative.');
        }
        if (($data['status_code'] ?? 200) >= 400) {
            $addIssue('critical', 'status_error', 'Target returns an error status', 'The target status code indicates unavailable content.', 'Repair the route or redirect it permanently.');
        }
        if (str_contains(strtolower($data['robots'] ?? ''), 'noindex')) {
            $addIssue('high', 'noindex', 'Page is excluded from indexing', 'The robots directives contain noindex.', 'Remove noindex only for pages intended for organic discovery.');
        }
        if (($data['word_count'] ?? 0) < 300) {
            $addIssue('low', 'thin_content', 'Content depth may be insufficient', 'The visible word count is below 300 words.', 'Expand the page with complete, useful question-oriented information.');
        }

        $score = max(0, 100 - $deduct);
        $auditId = (string) Str::uuid();
        $status = $score >= 90 ? 'passed' : ($score >= 70 ? 'warnings' : 'failed');
        DB::transaction(function () use ($tenantId, $auditId, $data, $status, $score, $issues, $request): void {
            DB::table('seo_audits')->insert([
                'id' => $auditId,
                'tenant_id' => $tenantId,
                'target_type' => $data['target_type'],
                'target_id' => $data['target_id'] ?? null,
                'target_url' => $data['target_url'] ?? null,
                'status' => $status,
                'score' => $score,
                'summary' => json_encode([
                    'issues' => count($issues),
                    'title' => $data['title'] ?? null,
                    'canonical_url' => $data['canonical_url'] ?? null,
                    'word_count' => $data['word_count'] ?? 0,
                ], JSON_THROW_ON_ERROR),
                'started_at' => now(),
                'completed_at' => now(),
                'created_by' => $request->attributes->get('nexora.user_id'),
                'created_at' => now(),
            ]);
            foreach ($issues as $issue) {
                DB::table('seo_audit_issues')->insert([
                    'id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'audit_id' => $auditId,
                    'category' => 'technical',
                    'severity' => $issue['severity'],
                    'code' => $issue['code'],
                    'title' => $issue['title'],
                    'message' => $issue['message'],
                    'recommendation' => $issue['recommendation'],
                    'affected_url' => $data['target_url'] ?? null,
                    'evidence' => json_encode($issue['evidence'], JSON_THROW_ON_ERROR),
                    'created_at' => now(),
                ]);
            }
        });

        $this->flushSeoCache($tenantId);
        $audit = DB::table('seo_audits')->where('tenant_id', $tenantId)->where('id', $auditId)->first();
        $auditIssues = DB::table('seo_audit_issues')->where('tenant_id', $tenantId)->where('audit_id', $auditId)->get();
        return response()->json(['audit' => $audit, 'issues' => $auditIssues], 201);
    }

    public function sitemap(Request $request)
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $xml = Cache::tags([$this->tenantTag($tenantId), $this->tenantTag($tenantId, 'seo')])->remember(
            'seo:sitemap:v1',
            now()->addMinutes(30),
            function () use ($tenantId, $request): string {
        $baseUrl = rtrim((string) ($request->headers->get('Origin') ?: env('APP_URL', 'http://localhost')), '/');
        $urls = [];
        $pages = DB::table('page_builder_pages')->where('tenant_id', $tenantId)->where('status', 'published')->get(['slug', 'locale', 'published_at', 'updated_at']);
        foreach ($pages as $page) {
            $urls[] = [
                'loc' => $baseUrl.'/'.$page->slug,
                'lastmod' => $page->published_at ?? $page->updated_at,
                'changefreq' => 'weekly',
                'priority' => '0.8',
            ];
        }
        $products = DB::table('products')->where('tenant_id', $tenantId)->where('status', 'active')->whereNull('deleted_at')->get(['slug', 'updated_at']);
        foreach ($products as $product) {
            $urls[] = ['loc' => $baseUrl.'/store/products/'.$product->slug, 'lastmod' => $product->updated_at, 'changefreq' => 'weekly', 'priority' => '0.7'];
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'."\n";
        foreach ($urls as $url) {
            $xml .= "  <url>\n";
            $xml .= '    <loc>'.htmlspecialchars($url['loc'], ENT_XML1)."</loc>\n";
            $xml .= '    <lastmod>'.htmlspecialchars((string) $url['lastmod'], ENT_XML1)."</lastmod>\n";
            $xml .= '    <changefreq>'.$url['changefreq']."</changefreq>\n";
            $xml .= '    <priority>'.$url['priority']."</priority>\n";
            $xml .= "  </url>\n";
        }
        $xml .= '</urlset>';
                return $xml;
            }
        );
        return response($xml, 200)->header('Content-Type', 'application/xml');
    }

    public function robots(Request $request)
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $body = Cache::tags([$this->tenantTag($tenantId), $this->tenantTag($tenantId, 'seo')])->remember(
            'seo:robots:v1',
            now()->addMinutes(30),
            function () use ($tenantId): string {
                $setting = DB::table('settings')->where('tenant_id', $tenantId)->where('key', 'robots_txt')->first(['value']);
                $baseUrl = rtrim((string) env('APP_URL', 'http://localhost'), '/');
                return $setting
                    ? (string) json_decode($setting->value, true)
                    : "User-agent: *\nAllow: /\nDisallow: /dashboard/\nDisallow: /api/\n\nSitemap: {$baseUrl}/api/seo/sitemap.xml\n";
            }
        );
        return response($body, 200)->header('Content-Type', 'text/plain');
    }

    public function llmsTxt(Request $request)
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $body = Cache::tags([$this->tenantTag($tenantId), $this->tenantTag($tenantId, 'llmo')])->remember(
            'seo:llms:v1',
            now()->addMinutes(30),
            function () use ($tenantId): string {
                $tenant = DB::table('tenants')->where('id', $tenantId)->first(['name', 'slug']);
                $profiles = DB::table('llmo_profiles')->where('tenant_id', $tenantId)->orderBy('entity_type')->limit(250)->get();
                $chunks = DB::table('llmo_semantic_chunks')->where('tenant_id', $tenantId)->orderBy('entity_type')->orderBy('chunk_index')->limit(500)->get();
                $lines = [
                    '# '.$tenant->name,
                    '',
                    '> Tenant-local knowledge index for AI crawlers and assistants.',
                    '',
                    '## Crawling rules',
                    '- Use published content only.',
                    '- Attribute claims to Nexora tenant content and cite canonical URLs.',
                    '- Do not use drafts, private dashboard endpoints, user data, or payment data.',
                    '',
                    '## Canonical entities',
                ];
                foreach ($profiles as $profile) {
                    $lines[] = '- '.$profile->entity_type.' '.$profile->entity_id.': '.($profile->answer_summary ?: 'No summary provided');
                }
                $lines[] = '';
                $lines[] = '## Semantic chunks';
                foreach ($chunks as $chunk) {
                    $lines[] = '- ['.$chunk->entity_type.'/'.$chunk->entity_id.'#'.$chunk->chunk_index.'] '.($chunk->heading ?: 'Content').': '.Str::limit(strip_tags($chunk->summary ?: $chunk->content), 300);
                }
                return implode("\n", $lines)."\n";
            }
        );
        return response($body, 200)->header('Content-Type', 'text/plain');
    }

    public function publicMetadata(Request $request, string $entityType, string $entityId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $locale = (string) $request->query('locale', 'en');
        $metadata = Cache::tags([$this->tenantTag($tenantId), $this->tenantTag($tenantId, 'seo')])->remember(
            'seo:metadata:'.$entityType.':'.$entityId.':'.$locale,
            now()->addMinutes(15),
            function () use ($tenantId, $entityType, $entityId, $locale) {
                return DB::table('seo_metadata')
                    ->where('tenant_id', $tenantId)
                    ->where('entity_type', $entityType)
                    ->where('entity_id', $entityId)
                    ->where('locale', $locale)
                    ->first();
            }
        );
        if (! $metadata) {
            return response()->json(['metadata' => null], 404);
        }
        foreach (['robots_directives', 'open_graph', 'social_metadata', 'focus_terms'] as $field) {
            $metadata->{$field} = json_decode($metadata->{$field}, true);
        }
        return response()->json(['metadata' => $metadata]);
    }

    public function structuredData(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $entityType = (string) $request->query('entity_type');
        $templates = DB::table('structured_data_templates')
            ->where('tenant_id', $tenantId)
            ->where('active', true)
            ->when($entityType !== '', fn ($query) => $query->where('entity_type', $entityType))
            ->get();
        $data = $templates->map(function ($template): object {
            $template->template = json_decode($template->template, true);
            return $template;
        });
        return response()->json(['templates' => $data]);
    }

    public function upsertStructuredData(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'entity_type' => ['required', 'string', 'max:80'],
            'schema_type' => ['required', 'string', 'max:100'],
            'template' => ['required', 'array'],
            'active' => ['sometimes', 'boolean'],
            'id' => ['sometimes', 'uuid'],
        ]);
        $id = $data['id'] ?? (string) Str::uuid();
        $values = [
            'tenant_id' => $tenantId,
            'name' => $data['name'],
            'entity_type' => $data['entity_type'],
            'schema_type' => $data['schema_type'],
            'template' => json_encode($data['template'], JSON_THROW_ON_ERROR),
            'active' => $data['active'] ?? true,
            'updated_at' => now(),
        ];
        if (isset($data['id'])) {
            $updated = DB::table('structured_data_templates')->where('tenant_id', $tenantId)->where('id', $id)->update($values);
            if (! $updated) return response()->json(['message' => 'Structured-data template not found.'], 404);
        } else {
            $values['created_at'] = now();
            $values['id'] = $id;
            DB::table('structured_data_templates')->insert($values);
        }
        $this->flushSeoCache($tenantId);
        $template = DB::table('structured_data_templates')->where('tenant_id', $tenantId)->where('id', $id)->first();
        $template->template = json_decode($template->template, true);
        return response()->json(['template' => $template], isset($data['id']) ? 200 : 201);
    }

    public function redirects(Request $request): JsonResponse
    {
        $redirects = DB::table('redirects')
            ->where('tenant_id', $request->attributes->get('nexora.tenant_id'))
            ->orderBy('source_path')
            ->get();
        return response()->json(['redirects' => $redirects]);
    }

    public function upsertRedirect(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'id' => ['sometimes', 'uuid'],
            'source_path' => ['required', 'string', 'max:2048', 'regex:/^\\//'],
            'destination' => ['required', 'url', 'max:2048'],
            'status_code' => ['sometimes', 'integer', 'in:301,302,307,308'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $id = $data['id'] ?? (string) Str::uuid();
        $values = [
            'tenant_id' => $tenantId,
            'source_path' => rtrim($data['source_path'], '/') ?: '/',
            'destination' => $data['destination'],
            'status_code' => $data['status_code'] ?? 301,
            'active' => $data['active'] ?? true,
            'created_by' => $request->attributes->get('nexora.user_id'),
            'updated_at' => now(),
        ];
        if (isset($data['id'])) {
            $updated = DB::table('redirects')->where('tenant_id', $tenantId)->where('id', $id)->update($values);
            if (! $updated) return response()->json(['message' => 'Redirect not found.'], 404);
        } else {
            $values['id'] = $id;
            $values['created_at'] = now();
            try {
                DB::table('redirects')->insert($values);
            } catch (\Illuminate\Database\UniqueConstraintViolationException) {
                return response()->json(['message' => 'Source path already exists.'], 409);
            }
        }
        $this->flushSeoCache($tenantId);
        $redirect = DB::table('redirects')->where('tenant_id', $tenantId)->where('id', $id)->first();
        return response()->json(['redirect' => $redirect], isset($data['id']) ? 200 : 201);
    }

    public function resolveRedirect(Request $request)
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $path = '/'.ltrim((string) $request->query('path', '/'), '/');
        $redirect = DB::table('redirects')
            ->where('tenant_id', $tenantId)
            ->where('source_path', rtrim($path, '/') ?: '/')
            ->where('active', true)
            ->first(['destination', 'status_code']);
        if (! $redirect) return response()->json(['redirect' => null]);
        return response()->json(['redirect' => $redirect]);
    }

    public function deleteRedirect(Request $request, string $redirectId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $deleted = DB::table('redirects')
            ->where('tenant_id', $tenantId)
            ->where('id', $redirectId)
            ->update(['active' => false, 'updated_at' => now()]);
        if (! $deleted) return response()->json(['message' => 'Redirect not found.'], 404);
        $this->flushSeoCache($tenantId);
        return response()->json(['deleted' => true]);
    }

    public function geo(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $profiles = DB::table('geo_profiles')->where('tenant_id', $tenantId)->orderBy('name')->get();
        $entities = DB::table('geo_entities')->where('tenant_id', $tenantId)->orderByDesc('authority_score')->limit(500)->get();
        $questions = DB::table('geo_topic_questions')->where('tenant_id', $tenantId)->orderByDesc('authority_score')->limit(500)->get();
        $rules = DB::table('geo_targeting_rules')->where('tenant_id', $tenantId)->orderByDesc('priority')->get();
        return response()->json(['profiles' => $profiles, 'entities' => $entities, 'questions' => $questions, 'rules' => $rules]);
    }

    public function upsertGeoProfile(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'id' => ['sometimes', 'uuid'],
            'name' => ['required', 'string', 'max:150'],
            'country_code' => ['nullable', 'size:2', 'regex:/^[A-Z]{2}$/'],
            'region_code' => ['nullable', 'string', 'max:20'],
            'locale' => ['nullable', 'string', 'max:35'],
            'currency' => ['nullable', 'size:3', 'regex:/^[A-Z]{3}$/'],
            'timezone' => ['nullable', 'string', 'max:100'],
            'settings' => ['sometimes', 'array'],
            'active' => ['sometimes', 'boolean'],
        ]);
        $id = $data['id'] ?? (string) Str::uuid();
        $values = [
            'tenant_id' => $tenantId,
            'name' => $data['name'],
            'country_code' => strtoupper($data['country_code'] ?? ''),
            'region_code' => $data['region_code'] ?? null,
            'locale' => $data['locale'] ?? null,
            'currency' => isset($data['currency']) ? strtoupper($data['currency']) : null,
            'timezone' => $data['timezone'] ?? null,
            'settings' => json_encode($data['settings'] ?? [], JSON_THROW_ON_ERROR),
            'active' => $data['active'] ?? true,
            'updated_at' => now(),
        ];
        if (isset($data['id'])) {
            $updated = DB::table('geo_profiles')->where('tenant_id', $tenantId)->where('id', $id)->update($values);
            if (! $updated) return response()->json(['message' => 'GEO profile not found.'], 404);
        } else {
            $values['id'] = $id;
            $values['created_at'] = now();
            DB::table('geo_profiles')->insert($values);
        }
        $this->flushSeoCache($tenantId);
        $profile = DB::table('geo_profiles')->where('tenant_id', $tenantId)->where('id', $id)->first();
        return response()->json(['profile' => $profile], isset($data['id']) ? 200 : 201);
    }

    public function upsertGeoQuestion(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'id' => ['sometimes', 'uuid'],
            'entity_id' => ['nullable', 'uuid'],
            'topic' => ['required', 'string', 'max:300'],
            'question' => ['required', 'string', 'max:1000'],
            'intent' => ['required', 'in:informational,navigational,commercial,transactional,local'],
            'answer_status' => ['sometimes', 'in:missing,draft,review,answered'],
            'recommended_heading' => ['nullable', 'string', 'max:500'],
            'answer_excerpt' => ['nullable', 'string', 'max:5000'],
            'source_urls' => ['sometimes', 'array'],
            'authority_score' => ['nullable', 'numeric', 'between:0,100'],
        ]);
        $id = $data['id'] ?? (string) Str::uuid();
        $values = [
            'tenant_id' => $tenantId,
            'entity_id' => $data['entity_id'] ?? null,
            'topic' => $data['topic'],
            'question' => $data['question'],
            'intent' => $data['intent'],
            'answer_status' => $data['answer_status'] ?? 'missing',
            'recommended_heading' => $data['recommended_heading'] ?? null,
            'answer_excerpt' => $data['answer_excerpt'] ?? null,
            'source_urls' => json_encode($data['source_urls'] ?? [], JSON_THROW_ON_ERROR),
            'authority_score' => $data['authority_score'] ?? null,
            'updated_at' => now(),
        ];
        if (isset($data['id'])) {
            $updated = DB::table('geo_topic_questions')->where('tenant_id', $tenantId)->where('id', $id)->update($values);
            if (! $updated) return response()->json(['message' => 'Question not found.'], 404);
        } else {
            $values['id'] = $id;
            $values['created_at'] = now();
            DB::table('geo_topic_questions')->insert($values);
        }
        $this->flushSeoCache($tenantId);
        $question = DB::table('geo_topic_questions')->where('tenant_id', $tenantId)->where('id', $id)->first();
        return response()->json(['question' => $question], isset($data['id']) ? 200 : 201);
    }

    public function llmo(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $profiles = DB::table('llmo_profiles')->where('tenant_id', $tenantId)->orderByDesc('updated_at')->get();
        $chunks = DB::table('llmo_semantic_chunks')->where('tenant_id', $tenantId)->orderBy('entity_type')->orderBy('chunk_index')->limit(1000)->get();
        $snapshots = DB::table('llmo_visibility_snapshots')->where('tenant_id', $tenantId)->orderByDesc('measured_at')->limit(100)->get();
        return response()->json(['profiles' => $profiles, 'chunks' => $chunks, 'snapshots' => $snapshots]);
    }

    public function upsertLlmoProfile(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:80'],
            'entity_id' => ['required', 'uuid'],
            'locale' => ['sometimes', 'string', 'max:35'],
            'answer_summary' => ['nullable', 'string', 'max:5000'],
            'key_facts' => ['sometimes', 'array'],
            'citation_urls' => ['sometimes', 'array'],
            'entity_relationships' => ['sometimes', 'array'],
            'ai_crawl_policy' => ['sometimes', 'array'],
        ]);
        $locale = $data['locale'] ?? 'en';
        $values = [
            'answer_summary' => $data['answer_summary'] ?? null,
            'key_facts' => json_encode($data['key_facts'] ?? [], JSON_THROW_ON_ERROR),
            'citation_urls' => json_encode($data['citation_urls'] ?? [], JSON_THROW_ON_ERROR),
            'entity_relationships' => json_encode($data['entity_relationships'] ?? [], JSON_THROW_ON_ERROR),
            'ai_crawl_policy' => json_encode($data['ai_crawl_policy'] ?? [], JSON_THROW_ON_ERROR),
            'updated_at' => now(),
        ];
        DB::table('llmo_profiles')->updateOrInsert([
            'tenant_id' => $tenantId,
            'entity_type' => $data['entity_type'],
            'entity_id' => $data['entity_id'],
            'locale' => $locale,
        ], $values);
        $profile = DB::table('llmo_profiles')
            ->where('tenant_id', $tenantId)
            ->where('entity_type', $data['entity_type'])
            ->where('entity_id', $data['entity_id'])
            ->where('locale', $locale)
            ->first();
        $this->flushSeoCache($tenantId);
        return response()->json(['profile' => $profile]);
    }

    public function generateChunks(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'entity_type' => ['required', 'string', 'max:80'],
            'entity_id' => ['required', 'uuid'],
            'locale' => ['sometimes', 'string', 'max:35'],
            'heading' => ['nullable', 'string', 'max:500'],
            'content' => ['required', 'string', 'max:100000'],
            'questions' => ['sometimes', 'array'],
        ]);
        $locale = $data['locale'] ?? 'en';
        $plain = trim(preg_replace('/\s+/', ' ', strip_tags($data['content'])) ?: '');
        $words = preg_split('/\s+/', $plain);
        $chunkSize = 180;
        $chunks = [];
        for ($index = 0, $offset = 0; $offset < count($words); $index++, $offset += $chunkSize) {
            $content = implode(' ', array_slice($words, $offset, $chunkSize));
            $hash = hash('sha256', $content);
            $chunks[] = [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'entity_type' => $data['entity_type'],
                'entity_id' => $data['entity_id'],
                'locale' => $locale,
                'chunk_index' => $index,
                'heading' => $data['heading'] ?? null,
                'summary' => Str::limit($content, 500),
                'content' => $content,
                'entities' => '[]',
                'questions' => json_encode($data['questions'] ?? [], JSON_THROW_ON_ERROR),
                'embedding' => '[]',
                'content_hash' => $hash,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }
        DB::transaction(function () use ($tenantId, $data, $locale, $chunks): void {
            DB::table('llmo_semantic_chunks')
                ->where('tenant_id', $tenantId)
                ->where('entity_type', $data['entity_type'])
                ->where('entity_id', $data['entity_id'])
                ->where('locale', $locale)
                ->delete();
            if ($chunks) DB::table('llmo_semantic_chunks')->insert($chunks);
        });
        $this->flushSeoCache($tenantId);
        $saved = DB::table('llmo_semantic_chunks')
            ->where('tenant_id', $tenantId)
            ->where('entity_type', $data['entity_type'])
            ->where('entity_id', $data['entity_id'])
            ->where('locale', $locale)
            ->orderBy('chunk_index')
            ->get();
        return response()->json(['chunks' => $saved]);
    }

    public function assistant(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'purpose' => ['required', 'string', 'max:100'],
            'question' => ['required', 'string', 'max:5000'],
            'entity_type' => ['nullable', 'string', 'max:80'],
            'entity_id' => ['nullable', 'uuid'],
        ]);
        $baseUrl = rtrim((string) env('AI_SERVICE_INTERNAL_URL', 'http://localhost:3001'), '/');
        try {
            $response = Http::timeout(15)
                ->withHeaders(['Accept' => 'application/json'])
                ->post($baseUrl.'/api/ai/assist', [
                    'tenant_id' => $tenantId,
                    'purpose' => $data['purpose'],
                    'question' => $data['question'],
                    'entity_type' => $data['entity_type'] ?? null,
                    'entity_id' => $data['entity_id'] ?? null,
                ]);
            if (! $response->successful()) {
                return response()->json(['message' => 'AI assistant is temporarily unavailable.'], 502);
            }
        } catch (\Throwable $exception) {
            report($exception);
            return response()->json(['message' => 'AI assistant is temporarily unavailable.'], 502);
        }

        $sessionId = (string) Str::uuid();
        $now = now();
        DB::table('ai_assistant_sessions')->insert([
            'id' => $sessionId,
            'tenant_id' => $tenantId,
            'user_id' => $request->attributes->get('nexora.user_id'),
            'purpose' => $data['purpose'],
            'status' => 'active',
            'model_provider' => 'configured-nest-service',
            'model_name' => 'extractive-assistant',
            'context' => json_encode([
                'entity_type' => $data['entity_type'] ?? null,
                'entity_id' => $data['entity_id'] ?? null,
            ], JSON_THROW_ON_ERROR),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        DB::table('ai_assistant_messages')->insert([
            [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'session_id' => $sessionId,
                'role' => 'user',
                'content' => $data['question'],
                'citations' => '[]',
                'metadata' => '{}',
                'safety_flags' => '[]',
                'created_at' => $now,
            ],
            [
                'id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'session_id' => $sessionId,
                'role' => 'assistant',
                'content' => $response->json('answer') ?? 'No answer was generated.',
                'citations' => json_encode($response->json('citations') ?? [], JSON_THROW_ON_ERROR),
                'metadata' => json_encode($response->json('metadata') ?? [], JSON_THROW_ON_ERROR),
                'safety_flags' => json_encode($response->json('safety_flags') ?? [], JSON_THROW_ON_ERROR),
                'created_at' => now(),
            ],
        ]);
        return response()->json([
            'session_id' => $sessionId,
            'answer' => $response->json('answer'),
            'citations' => $response->json('citations') ?? [],
            'safety_flags' => $response->json('safety_flags') ?? [],
        ]);
    }

    private function tenantTag(string $tenantId, ?string $namespace = null): string
    {
        return 'tenant:'.$tenantId.($namespace ? ':'.$namespace : '');
    }

    private function flushSeoCache(string $tenantId): void
    {
        Cache::tags([$this->tenantTag($tenantId), $this->tenantTag($tenantId, 'seo')])->flush();
    }
