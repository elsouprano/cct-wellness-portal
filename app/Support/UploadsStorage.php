<?php

namespace App\Support;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class UploadsStorage
{
    /**
     * Resolve the active primary disk for user-uploaded files.
     */
    public static function primaryDiskName(): string
    {
        return config('filesystems.uploads_disk', 'public') ?: 'public';
    }

    /**
     * Resolve the controlled read-fallback disk for cross-disk transitions, or null if disabled/unavailable.
     */
    public static function fallbackDiskName(?string $primaryDisk = null): ?string
    {
        $primaryDisk ??= self::primaryDiskName();
        $configured = config('filesystems.uploads_fallback_disk');

        if ($configured !== null) {
            $trimmed = trim((string) $configured);
            if ($trimmed === '' || strtolower($trimmed) === 'none' || $trimmed === $primaryDisk) {
                return null;
            }

            return self::isDiskConfigured($trimmed) ? $trimmed : null;
        }

        if ($primaryDisk === 'r2_uploads') {
            return self::isDiskConfigured('public') ? 'public' : null;
        }

        if ($primaryDisk === 'public') {
            return self::isDiskConfigured('r2_uploads') ? 'r2_uploads' : null;
        }

        return null;
    }

    /**
     * Determine whether a filesystem disk is configured enough to attempt reads without throwing config errors.
     */
    public static function isDiskConfigured(string $disk): bool
    {
        $cfg = config("filesystems.disks.{$disk}");
        if (! is_array($cfg)) {
            return false;
        }

        if (($cfg['driver'] ?? null) === 's3') {
            if (! empty($cfg['bucket'])) {
                return true;
            }

            if (app()->runningUnitTests()) {
                try {
                    return Storage::disk($disk)->getAdapter() instanceof \League\Flysystem\Local\LocalFilesystemAdapter;
                } catch (\Throwable) {
                    return false;
                }
            }

            return false;
        }

        return true;
    }

    /**
     * Read full object contents from the primary uploads disk, falling back to the alternate disk if configured.
     *
     * @param  array<string, mixed>  $context
     */
    public static function readContents(string $path, array $context = []): ?string
    {
        $primary = self::primaryDiskName();
        $disks = array_values(array_filter([$primary, self::fallbackDiskName($primary)]));

        foreach ($disks as $diskName) {
            try {
                $contents = Storage::disk($diskName)->get($path);
                if ($contents !== null && $contents !== '') {
                    return $contents;
                }
            } catch (\Throwable $e) {
                Log::warning('Failed to read upload object from storage disk.', array_merge($context, [
                    'disk' => $diskName,
                    'path' => $path,
                    'exception' => $e->getMessage(),
                ]));
            }
        }

        return null;
    }

    /**
     * Open a read stream from the primary uploads disk, falling back to the alternate disk if configured.
     *
     * @param  array<string, mixed>  $context
     * @return resource|null
     */
    public static function readStream(string $path, array $context = [])
    {
        $primary = self::primaryDiskName();
        $disks = array_values(array_filter([$primary, self::fallbackDiskName($primary)]));

        foreach ($disks as $diskName) {
            try {
                $stream = Storage::disk($diskName)->readStream($path);
                if (is_resource($stream)) {
                    return $stream;
                }
            } catch (\Throwable $e) {
                Log::warning('Failed to stream upload object from storage disk.', array_merge($context, [
                    'disk' => $diskName,
                    'path' => $path,
                    'exception' => $e->getMessage(),
                ]));
            }
        }

        return null;
    }

    /**
     * Delete an object from a specific storage disk and log a warning if deletion fails.
     *
     * @param  array<string, mixed>  $context
     */
    public static function deleteWithLogging(string $diskName, string $path, string $message, array $context = []): void
    {
        try {
            $deleted = Storage::disk($diskName)->delete($path);
            if ($deleted === false) {
                Log::warning($message, array_merge($context, [
                    'disk' => $diskName,
                    'path' => $path,
                    'exception' => 'Storage delete returned false.',
                ]));
            }
        } catch (\Throwable $e) {
            Log::warning($message, array_merge($context, [
                'disk' => $diskName,
                'path' => $path,
                'exception' => $e->getMessage(),
            ]));
        }
    }
}
