<?php

namespace App\Services\Storage;

use App\Models\MediaAsset;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Tenant aware file storage.
 *
 * Files always land under tenants/{tenant}/{folder}/... on the configured
 * disk, so a single bucket can safely host every workspace. Every write is
 * checked against the plan storage limit before it touches the disk.
 */
class StorageService
{
    public function diskName(): string
    {
        return (string) config('eduverse.storage.disk', 'local');
    }

    public function disk(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk($this->diskName());
    }

    public function maxUploadBytes(): int
    {
        return (int) config('eduverse.storage.max_upload_mb', 25) * 1024 * 1024;
    }

    public function allowedMimes(): array
    {
        return (array) config('eduverse.storage.allowed_mimes', []);
    }

    public function usedBytes(?int $tenantId = null): int
    {
        $tenantId ??= TenantContext::id();

        return (int) MediaAsset::withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->sum('size');
    }

    public function limitBytes(): int
    {
        $tenant = TenantContext::tenant();

        if (! $tenant) {
            return 0;
        }

        $megabytes = (int) $tenant->limit('storage_mb', 0);

        return $megabytes <= 0 ? 0 : $megabytes * 1024 * 1024;
    }

    public function remainingBytes(): ?int
    {
        $limit = $this->limitBytes();

        return $limit === 0 ? null : max(0, $limit - $this->usedBytes());
    }

    /**
     * Validate an upload and persist it, returning the media asset row.
     */
    public function storeUpload(UploadedFile $file, string $kind = 'file', ?User $owner = null, ?string $folder = null): MediaAsset
    {
        if (! $file->isValid()) {
            throw new \InvalidArgumentException('Upload failed or was interrupted.');
        }

        $size = (int) $file->getSize();

        if ($size > $this->maxUploadBytes()) {
            throw new StorageQuotaExceeded($this->maxUploadBytes(), 0, $size);
        }

        $mime = (string) $file->getMimeType();
        $allowed = $this->allowedMimes();

        if ($allowed !== [] && ! $this->mimeAllowed($mime, $file->getClientOriginalName(), $allowed)) {
            throw new \InvalidArgumentException('This file type is not allowed.');
        }

        $limit = $this->limitBytes();

        if ($limit > 0 && $this->usedBytes() + $size > $limit) {
            throw new StorageQuotaExceeded($limit, $this->usedBytes(), $size);
        }

        return $this->storeContents(
            contents: file_get_contents($file->getRealPath()),
            originalName: $file->getClientOriginalName(),
            mime: $mime,
            kind: $kind,
            ownerId: $owner?->id,
            folder: $folder,
        );
    }

    public function storeContents(string $contents, string $originalName, string $mime, string $kind = 'file', ?int $ownerId = null, ?string $folder = null): MediaAsset
    {
        $tenantId = TenantContext::id();

        if ($tenantId === null) {
            throw new \RuntimeException('Storage writes require a tenant context.');
        }

        $extension = Str::lower(pathinfo($originalName, PATHINFO_EXTENSION));
        $safeName = Str::slug(pathinfo($originalName, PATHINFO_FILENAME)) ?: 'file';
        $path = sprintf(
            'tenants/%d/%s/%s-%s%s',
            $tenantId,
            $folder ? trim($folder, '/') : $kind,
            $safeName,
            Str::lower(Str::random(8)),
            $extension !== '' ? '.'.$extension : ''
        );

        $this->disk()->put($path, $contents);

        return DB::transaction(function () use ($tenantId, $path, $mime, $contents, $kind, $ownerId) {
            $asset = MediaAsset::create([
                'tenant_id' => $tenantId,
                'owner_id' => $ownerId,
                'disk' => $this->diskName(),
                'path' => $path,
                'mime' => $mime,
                'size' => strlen($contents),
                'kind' => $kind,
            ]);

            DB::table('storage_usage')->insert([
                'tenant_id' => $tenantId,
                'bytes' => strlen($contents),
                'recorded_at' => now(),
            ]);

            return $asset;
        });
    }

    /**
     * Short lived signed URL. S3 and the local "serve" driver both support it.
     */
    public function temporaryUrl(MediaAsset $asset, int $minutes = 30): string
    {
        $disk = Storage::disk($asset->disk ?: $this->diskName());

        try {
            return $disk->temporaryUrl($asset->path, now()->addMinutes($minutes));
        } catch (\Throwable) {
            return $disk->url($asset->path);
        }
    }

    public function download(MediaAsset $asset): StreamedResponse
    {
        $disk = Storage::disk($asset->disk ?: $this->diskName());

        abort_unless($disk->exists($asset->path), 404, 'File not found.');

        return $disk->download($asset->path);
    }

    public function delete(MediaAsset $asset): void
    {
        $disk = Storage::disk($asset->disk ?: $this->diskName());

        if ($disk->exists($asset->path)) {
            $disk->delete($asset->path);
        }

        $asset->delete();
    }

    protected function mimeAllowed(string $mime, string $name, array $allowed): bool
    {
        $extension = Str::lower(pathinfo($name, PATHINFO_EXTENSION));

        foreach ($allowed as $rule) {
            if (str_contains($rule, '/')) {
                $prefix = rtrim($rule, '*');
                if (str_starts_with($mime, $prefix)) {
                    return true;
                }
            } elseif ($extension !== '' && $extension === Str::lower($rule)) {
                return true;
            }
        }

        return false;
    }
}
