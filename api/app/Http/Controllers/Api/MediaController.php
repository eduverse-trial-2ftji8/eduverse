<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MediaAsset;
use App\Services\AuditLogger;
use App\Services\Storage\StorageQuotaExceeded;
use App\Services\Storage\StorageService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MediaController extends Controller
{
    public function __construct(protected StorageService $storage, protected AuditLogger $audit) {}

    public function index(Request $request)
    {
        $query = MediaAsset::query()->orderByDesc('id');

        if ($kind = $request->query('kind')) {
            $query->where('kind', $kind);
        }

        return response()->json($query->paginate(30));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'file' => ['required', 'file'],
            'kind' => ['nullable', 'in:file,image,logo,cover,document,assignment,resource,avatar'],
        ]);

        try {
            $asset = $this->storage->storeUpload(
                $request->file('file'),
                $data['kind'] ?? 'file',
                $request->user(),
            );
        } catch (StorageQuotaExceeded $exception) {
            return response()->json([
                'message' => 'Storage limit reached for this workspace.',
                'code' => 'storage_limit',
                'limit_bytes' => $exception->limitBytes,
                'used_bytes' => $exception->usedBytes,
            ], 422);
        } catch (\InvalidArgumentException $exception) {
            return response()->json(['message' => $exception->getMessage(), 'code' => 'invalid_upload'], 422);
        }

        $this->audit->log('media.uploaded', $asset, [], ['path' => $asset->path, 'size' => $asset->size], $request);

        return response()->json(['asset' => $this->present($asset)], 201);
    }

    public function url(Request $request, MediaAsset $asset)
    {
        $minutes = (int) $request->query('minutes', 30);
        $minutes = max(1, min(120, $minutes));

        return response()->json([
            'url' => $this->storage->temporaryUrl($asset, $minutes),
            'expires_in_minutes' => $minutes,
            'asset' => $this->present($asset),
        ]);
    }

    public function download(MediaAsset $asset): StreamedResponse
    {
        return $this->storage->download($asset);
    }

    public function destroy(Request $request, MediaAsset $asset)
    {
        $this->storage->delete($asset);
        $this->audit->log('media.deleted', $asset, ['path' => $asset->path], [], $request);

        return response()->json(['deleted' => true]);
    }

    public function usage()
    {
        return response()->json([
            'used_bytes' => $this->storage->usedBytes(),
            'limit_bytes' => $this->storage->limitBytes(),
            'remaining_bytes' => $this->storage->remainingBytes(),
            'disk' => $this->storage->diskName(),
        ]);
    }

    protected function present(MediaAsset $asset): array
    {
        return [
            'id' => $asset->id,
            'path' => $asset->path,
            'mime' => $asset->mime,
            'size' => $asset->size,
            'kind' => $asset->kind,
            'url' => $this->storage->temporaryUrl($asset),
            'created_at' => $asset->created_at?->toIso8601String(),
        ];
    }

    public function uploadLogo(Request $request)
    {
        $request->validate(['file' => ['required', 'file', 'mimes:png,jpg,jpeg,webp,svg']]);

        try {
            $asset = $this->storage->storeUpload($request->file('file'), 'logo', $request->user(), 'branding');
        } catch (StorageQuotaExceeded $exception) {
            return response()->json(['message' => 'Storage limit reached.', 'code' => 'storage_limit'], 422);
        }

        $branding = \App\Models\TenantBranding::firstOrCreate(['tenant_id' => \App\Support\TenantContext::id()]);
        $branding->update(['logo_path' => $asset->path]);

        return response()->json([
            'branding' => $branding->fresh(),
            'asset' => $this->present($asset),
        ], 201);
    }

    public function uploadLessonResource(Request $request, \App\Models\Lesson $lesson)
    {
        $request->validate([
            'file' => ['required', 'file'],
            'title' => ['nullable', 'string', 'max:160'],
        ]);

        try {
            $asset = $this->storage->storeUpload($request->file('file'), 'resource', $request->user(), 'lessons/'.$lesson->id);
        } catch (StorageQuotaExceeded $exception) {
            return response()->json(['message' => 'Storage limit reached.', 'code' => 'storage_limit'], 422);
        }

        $resource = \App\Models\LessonResource::create([
            'lesson_id' => $lesson->id,
            'type' => 'file',
            'title' => $request->input('title') ?: $request->file('file')->getClientOriginalName(),
            'path' => $asset->path,
            'size' => $asset->size,
        ]);

        return response()->json(['resource' => $resource, 'asset' => $this->present($asset)], 201);
    }
}
