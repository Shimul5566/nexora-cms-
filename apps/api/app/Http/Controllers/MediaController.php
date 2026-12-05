<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class MediaController
{
    public function index(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $query = DB::table('media_assets')->where('tenant_id', $tenantId)->whereNull('deleted_at');
        if ($search = $request->query('q')) {
            $query->where(function ($query) use ($search): void {
                $query->where('filename', 'ilike', '%'.$search.'%')
                    ->orWhere('alt_text', 'ilike', '%'.$search.'%')
                    ->orWhere('caption', 'ilike', '%'.$search.'%');
            });
        }
        if ($mime = $request->query('mime')) {
            $query->where('mime_type', 'ilike', $mime.'/%');
        }
        $assets = $query->orderByDesc('created_at')->paginate((int) $request->query('per_page', 30));
        foreach ($assets->items() as $asset) {
            $asset->derivatives = DB::table('media_derivatives')
                ->where('tenant_id', $tenantId)
                ->where('media_asset_id', $asset->id)
                ->get();
        }
        return response()->json($assets);
    }

    public function upload(Request $request): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'file' => ['required', 'file', 'max:51200', 'mimetypes:image/jpeg,image/png,image/webp,image/gif,image/avif,video/mp4,application/pdf'],
            'alt_text' => ['nullable', 'string', 'max:1000'],
            'caption' => ['nullable', 'string', 'max:2000'],
        ]);
        $file = $data['file'];
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension());
        $allowedExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'avif', 'mp4', 'pdf'];
        if (! in_array($extension, $allowedExtensions, true)) {
            return response()->json(['message' => 'File extension is not allowed.'], 422);
        }

        $assetId = (string) Str::uuid();
        $yearMonth = now()->format('Y/m');
        $relativeDir = 'media/'.$tenantId.'/'.$yearMonth;
        $directory = storage_path('app/public/'.$relativeDir);
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            return response()->json(['message' => 'Unable to prepare media storage.'], 500);
        }
        $filename = Str::random(40).'.'.$extension;
        $storedPath = $directory.'/'.$filename;
        $file->move($directory, $filename);

        $mime = $file->getMimeType() ?: 'application/octet-stream';
        $width = null;
        $height = null;
        $info = @getimagesize($storedPath);
        if ($info) {
            $width = $info[0] ?: null;
            $height = $info[1] ?: null;
        }

        $assetNow = now();
        DB::table('media_assets')->insert([
            'id' => $assetId,
            'tenant_id' => $tenantId,
            'filename' => $filename,
            'original_filename' => $file->getClientOriginalName(),
            'mime_type' => $mime,
            'byte_size' => (int) filesize($storedPath),
            'width' => $width,
            'height' => $height,
            'storage_provider' => 'local',
            'storage_key' => $relativeDir.'/'.$filename,
            'public_url' => '/api/media/files/'.$assetId,
            'alt_text' => $data['alt_text'] ?? null,
            'caption' => $data['caption'] ?? null,
            'status' => 'uploaded',
            'metadata' => json_encode([
                'original_extension' => $extension,
                'sha256' => hash_file('sha256', $storedPath),
                'orientation' => $width && $height ? ($width >= $height ? 'landscape' : 'portrait') : null,
            ], JSON_THROW_ON_ERROR),
            'uploaded_by' => $request->attributes->get('nexora.user_id'),
            'created_at' => $assetNow,
            'updated_at' => $assetNow,
        ]);

        $this->generateImageDerivatives($tenantId, $assetId, $storedPath, $mime);

        $asset = DB::table('media_assets')->where('tenant_id', $tenantId)->where('id', $assetId)->first();
        $asset->derivatives = DB::table('media_derivatives')->where('tenant_id', $tenantId)->where('media_asset_id', $assetId)->get();
        return response()->json(['asset' => $asset], 201);
    }

    public function update(Request $request, string $assetId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $data = $request->validate([
            'alt_text' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'caption' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'in:uploaded,processing,ready,failed,deleted'],
        ]);
        $updated = DB::table('media_assets')
            ->where('tenant_id', $tenantId)
            ->where('id', $assetId)
            ->whereNull('deleted_at')
            ->update(array_merge($data, ['updated_at' => now()]));
        if (! $updated) return response()->json(['message' => 'Media asset not found.'], 404);
        $asset = DB::table('media_assets')->where('tenant_id', $tenantId)->where('id', $assetId)->first();
        return response()->json(['asset' => $asset]);
    }

    public function destroy(Request $request, string $assetId): JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $asset = DB::table('media_assets')
            ->where('tenant_id', $tenantId)
            ->where('id', $assetId)
            ->whereNull('deleted_at')
            ->first(['id']);
        if (! $asset) return response()->json(['message' => 'Media asset not found.'], 404);
        DB::table('media_assets')->where('tenant_id', $tenantId)->where('id', $assetId)->update([
            'status' => 'deleted',
            'deleted_at' => now(),
            'updated_at' => now(),
        ]);
        return response()->json(['deleted' => true]);
    }

    public function file(Request $request, string $assetId): BinaryFileResponse|JsonResponse
    {
        $tenantId = $request->attributes->get('nexora.tenant_id');
        $asset = DB::table('media_assets')
            ->where('tenant_id', $tenantId)
            ->where('id', $assetId)
            ->whereNull('deleted_at')
            ->first();
        if (! $asset) return response()->json(['message' => 'Media file not found.'], 404);
        $path = storage_path('app/public/'.$asset->storage_key);
        if (! is_file($path)) return response()->json(['message' => 'Media file is missing.'], 404);
        return response()->file($path, [
            'Content-Type' => $asset->mime_type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }

    private function generateImageDerivatives(string $tenantId, string $assetId, string $sourcePath, string $mime): void
    {
        if (! str_starts_with($mime, 'image/') || ! extension_loaded('gd')) return;
        $source = @imagecreatefromstring((string) file_get_contents($sourcePath));
        if (! $source) return;
        $sourceWidth = imagesx($source);
        $sourceHeight = imagesy($source);
        $directory = storage_path('app/public/derivatives/'.$tenantId.'/'.$assetId);
        if (! is_dir($directory) && ! mkdir($directory, 0750, true) && ! is_dir($directory)) {
            imagedestroy($source);
            return;
        }

        $sizes = [
            'thumbnail' => 320,
            'small' => 640,
            'medium' => 1280,
            'large' => 1920,
        ];
        foreach ($sizes as $type => $maxWidth) {
            if ($sourceWidth <= $maxWidth) continue;
            $height = (int) round($sourceHeight * ($maxWidth / $sourceWidth));
            $resized = imagescale($source, $maxWidth, $height);
            if (! $resized) continue;
            $filename = $type.'.jpg';
            $path = $directory.'/'.$filename;
            imagejpeg($resized, $path, 82);
            imagedestroy($resized);
            $this->insertDerivative($tenantId, $assetId, $type, $maxWidth, $height, 'image/jpeg', $path, 'derivatives/'.$tenantId.'/'.$assetId.'/'.$filename);
        }

        if (function_exists('imagewebp')) {
            $webpHeight = (int) round($sourceHeight * (min(1280, $sourceWidth) / $sourceWidth));
            $webp = imagescale($source, min(1280, $sourceWidth), $webpHeight);
            $filename = 'optimized.webp';
            $path = $directory.'/'.$filename;
            imagewebp($webp, $path, 82);
            imagedestroy($webp);
            $this->insertDerivative($tenantId, $assetId, 'webp', min(1280, $sourceWidth), $webpHeight, 'image/webp', $path, 'derivatives/'.$tenantId.'/'.$assetId.'/'.$filename);
        }
        if (function_exists('imageavif')) {
            $avifHeight = (int) round($sourceHeight * (min(1280, $sourceWidth) / $sourceWidth));
            $avif = imagescale($source, min(1280, $sourceWidth), $avifHeight);
            $filename = 'optimized.avif';
            $path = $directory.'/'.$filename;
            imageavif($avif, $path, 55);
            imagedestroy($avif);
            $this->insertDerivative($tenantId, $assetId, 'avif', min(1280, $sourceWidth), $avifHeight, 'image/avif', $path, 'derivatives/'.$tenantId.'/'.$assetId.'/'.$filename);
        }
        imagedestroy($source);
    }

    private function insertDerivative(
        string $tenantId,
        string $assetId,
        string $type,
        int $width,
        int $height,
        string $mime,
        string $path,
        string $storageKey
    ): void {
        DB::table('media_derivatives')->insert([
            'id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'media_asset_id' => $assetId,
            'derivative_type' => $type,
            'width' => $width,
            'height' => $height,
            'mime_type' => $mime,
            'byte_size' => is_file($path) ? (int) filesize($path) : 0,
            'storage_provider' => 'local',
            'storage_key' => $storageKey,
            'public_url' => '/api/media/derivatives/'.$tenantId.'/'.$assetId.'/'.$type,
            'status' => 'ready',
            'metadata' => '{}',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function derivative(Request $request, string $tenantId, string $assetId, string $type): BinaryFileResponse|JsonResponse
    {
        $authorizedTenant = $request->attributes->get('nexora.tenant_id');
        if ($authorizedTenant && $authorizedTenant !== $tenantId) {
            return response()->json(['message' => 'Forbidden.'], 403);
        }
        $derivative = DB::table('media_derivatives')
            ->where('tenant_id', $tenantId)
            ->where('media_asset_id', $assetId)
            ->where('derivative_type', $type)
            ->where('status', 'ready')
            ->first();
        if (! $derivative) return response()->json(['message' => 'Derivative not found.'], 404);
        $path = storage_path('app/public/derivatives/'.$tenantId.'/'.$assetId.'/');
        $filename = $type === 'webp' ? 'optimized.webp' : ($type === 'avif' ? 'optimized.avif' : $type.'.jpg');
        $fullPath = $path.$filename;
        if (! is_file($fullPath)) return response()->json(['message' => 'Derivative file is missing.'], 404);
        return response()->file($fullPath, [
            'Content-Type' => $derivative->mime_type,
            'Cache-Control' => 'public, max-age=31536000, immutable',
        ]);
    }
}
