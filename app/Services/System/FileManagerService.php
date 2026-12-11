<?php

namespace App\Services\System;

use App\Support\Storage\FileStorage;
use Carbon\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\CorruptedPathDetected;
use League\Flysystem\PathTraversalDetected;
use Madnest\Madzipper\Facades\Madzipper;
use ZipArchive;

/**
 * The admin file manager (doc section 63).
 *
 * **Containment.** Every path this screen handles arrives base64-encoded in a URL, and nothing used
 * to check where it pointed: `base64('public/../x')` on the `local` disk resolved happily, because
 * that disk's root is `storage/app` and `public/..` is still inside it. Reading, deleting and
 * uploading all escaped the folder the UI presents — including into
 * `storage/app/backups/database`, the dump vault that `DatabaseBackupService` keeps out of the
 * document root on purpose and behind its own `database_backup` permission.
 *
 * The fix is not hand-rolled path normalisation. The `public` disk already has
 * `storage/app/public` as its root, so Flysystem's own guard refuses anything above it --
 * `PathTraversalDetected`, the same mechanism that already refused `../../.env` on `local`. This
 * class talks to that disk and lets it decide; the caller turns a refusal into a 404.
 *
 * Paths keep their `public/` prefix in the controller, the view and the URL tokens, exactly as
 * before, so nothing the screen renders or links to changes. `diskPath()` is the single point where
 * that prefix is stripped to address the disk.
 */
class FileManagerService
{
    /** base64('public') — the token the index defaults to. */
    public const ROOT_TOKEN = 'cHVibGlj';

    private const PER_PAGE = 50;

    private const LOCAL_PREFIX = 'public';

    /** Files kept out of a zip extraction. */
    private const SKIP_IN_ZIP = ['__MACOSX/', '.DS_Store', 'Thumbs.db'];

    /**
     * Whether the caller's `s3` choice is one this installation can actually browse.
     *
     * Two separate questions, kept separate: is s3 the active disk at all, and does a call to it
     * come back. `Helpers::getDisk()` is a straight delegate to `FileStorage::getDisk()`, so the
     * controller no longer needs CentralLogics for this.
     */
    public function canBrowseS3(string $storage): bool
    {
        return $storage === 's3' && FileStorage::getDisk() === 's3';
    }

    public function s3Reachable(string $folderPath): bool
    {
        try {
            Storage::disk('s3')->exists($folderPath);

            return true;
        } catch (\Exception) {
            return false;
        }
    }

    /**
     * The disk-relative path for a decoded browser path.
     *
     * The browser speaks in `public/...`; the `public` disk is rooted there. A path that does not
     * start with that segment, or that climbs out of it, is left for Flysystem to refuse.
     */
    public function diskPath(string $decodedPath): string
    {
        $path = ltrim($decodedPath, '/');

        if ($path === self::LOCAL_PREFIX) {
            return '';
        }

        if (str_starts_with($path, self::LOCAL_PREFIX.'/')) {
            return substr($path, strlen(self::LOCAL_PREFIX) + 1);
        }

        // Not under the browsable root. Handing it on unchanged means the disk answers for it,
        // which for anything climbing out is PathTraversalDetected.
        return $path === '' ? '..' : $path;
    }

    /** One page of the folder, with the counts the header shows. */
    public function listing(string $folderPath, string $storage, ?string $search, int $page): array
    {
        if ($storage === 's3') {
            $folderPath = $folderPath === self::ROOT_TOKEN ? '' : $folderPath;
            $directory = base64_decode($folderPath).'/';
            $s3 = Storage::disk('s3');

            $files = $directory === '/' ? [] : $s3->allFiles($directory);
            $directories = $s3->allDirectories($directory);
        } else {
            $decoded = base64_decode($folderPath);
            $relative = $this->diskPath($decoded);
            $disk = Storage::disk('public');

            // Re-prefix so the view, its tokens and the download/delete links are unchanged.
            $prefix = fn (array $rows) => array_map(
                fn ($row) => self::LOCAL_PREFIX.($row === '' ? '' : '/'.$row),
                $rows
            );
            $files = $prefix($disk->files($relative));
            $directories = $prefix($disk->directories($relative));
        }

        $collection = collect(array_merge(
            FileStorage::formatFilesAndFolders($directories, 'folder'),
            FileStorage::formatFilesAndFolders($files, 'file')
        ));

        if ((string) $search !== '') {
            $needle = mb_strtolower($search);
            $collection = $collection
                ->filter(fn ($row) => str_contains(mb_strtolower($row['name']), $needle))
                ->values();
        }

        return [
            'rows' => $this->withFileSizes($collection->slice(($page - 1) * self::PER_PAGE, self::PER_PAGE)->values(), $storage),
            'total' => $collection->count(),
            'per_page' => self::PER_PAGE,
            'folder_count' => $collection->where('type', 'folder')->count(),
            'file_count' => $collection->where('type', 'file')->count(),
        ];
    }

    public function paginate(array $listing, int $page, string $url, array $query): LengthAwarePaginator
    {
        return new LengthAwarePaginator(
            $listing['rows'],
            $listing['total'],
            $listing['per_page'],
            $page,
            ['path' => $url, 'query' => $query]
        );
    }

    /**
     * Sizes come from a local stat, which is cheap. S3 would need a HEAD request per row, so those
     * rows are left without one rather than paying for 50.
     */
    private function withFileSizes($rows, string $storage)
    {
        if ($storage !== 'local') {
            return $rows;
        }

        $disk = Storage::disk('public');

        return $rows->map(function ($row) use ($disk) {
            if ($row['type'] === 'file') {
                try {
                    $row['size'] = $this->readableSize((int) $disk->size($this->diskPath($row['path'])));
                } catch (\Throwable) {
                    $row['size'] = null;
                }
            }

            return $row;
        });
    }

    private function readableSize(int $bytes): string
    {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unit = 0;

        while ($bytes >= 1024 && $unit < count($units) - 1) {
            $bytes /= 1024;
            $unit++;
        }

        return round($bytes, $unit > 1 ? 1 : 0).' '.$units[$unit];
    }

    /**
     * The folder trail shown above the grid. The local disk is browsed from storage/app/public, so
     * its first segment is the root itself and is dropped here — the view renders the root chip.
     */
    public function pathCrumbs(string $decodedPath, string $storage): array
    {
        $segments = array_values(array_filter(explode('/', trim($decodedPath, '/')), fn ($segment) => $segment !== ''));

        if ($storage === 'local' && ($segments[0] ?? null) === self::LOCAL_PREFIX) {
            array_shift($segments);
        }

        $walked = $storage === 'local' ? [self::LOCAL_PREFIX] : [];
        $crumbs = [];

        foreach ($segments as $segment) {
            $walked[] = $segment;
            $crumbs[] = ['label' => $segment, 'token' => base64_encode(implode('/', $walked))];
        }

        return $crumbs;
    }

    /** base64 token for one level up, or null when already at the root. */
    public function parentFolderToken(string $decodedPath): ?string
    {
        $decodedPath = trim($decodedPath, '/');

        if ($decodedPath === '' || $decodedPath === self::LOCAL_PREFIX) {
            return null;
        }

        $parent = dirname($decodedPath);

        return in_array($parent, ['.', '/', ''], true) ? self::ROOT_TOKEN : base64_encode($parent);
    }

    /** The file to stream back, or null when there is nothing there. */
    public function downloadable(string $token, string $storage): ?array
    {
        $decoded = base64_decode($token);

        foreach ([$storage, 'local'] as $candidate) {
            [$disk, $path] = $candidate === 's3'
                ? [Storage::disk('s3'), $decoded]
                : [Storage::disk('public'), $this->diskPath($decoded)];

            if ($disk->exists($path)) {
                return [$disk, $path];
            }
        }

        return null;
    }

    public function uploadImages(array $images, string $disk, ?string $path): void
    {
        [$target, $relative] = $disk === 's3'
            ? [Storage::disk('s3'), (string) $path]
            : [Storage::disk('public'), $this->diskPath((string) $path)];

        foreach ($images as $image) {
            $name = $image->getClientOriginalName();

            if ($disk === 's3') {
                $target->putFileAs($relative, $image, $name);

                continue;
            }

            $target->put(rtrim($relative, '/').'/'.$name, file_get_contents($image));
        }
    }

    public function uploadArchive(mixed $file, string $disk, ?string $path): void
    {
        if ($disk !== 's3') {
            // Madzipper writes through the filesystem, so the destination is resolved from the
            // public disk's root rather than from a path the request chose.
            Madzipper::make($file)->extractTo(Storage::disk('public')->path($this->diskPath((string) $path)));

            return;
        }

        $zip = new ZipArchive;

        if ($zip->open($file->path()) !== true) {
            return;
        }

        $s3 = Storage::disk('s3');

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);

            if (! $stat['name'] || $this->shouldSkip($stat['name'])) {
                continue;
            }

            $format = pathinfo($stat['name'], PATHINFO_EXTENSION);
            $imageName = Carbon::now()->toDateString().'-'.uniqid().'.'.$format;

            $s3->put($path.'/'.$imageName, $zip->getFromIndex($i), 'public');
        }

        $zip->close();
    }

    private function shouldSkip(string $filename): bool
    {
        foreach (self::SKIP_IN_ZIP as $skip) {
            if (str_starts_with($filename, $skip)) {
                return true;
            }
        }

        return false;
    }

    /** True when something was actually removed — the screen used to claim success either way. */
    public function delete(string $token): bool
    {
        $decoded = base64_decode($token);
        $relative = $this->diskPath($decoded);
        $deleted = false;

        foreach ([Storage::disk('public'), Storage::disk('s3')] as $i => $disk) {
            $path = $i === 0 ? $relative : $decoded;

            try {
                if ($disk->exists($path)) {
                    $disk->delete($path);
                    $deleted = true;
                }
            } catch (PathTraversalDetected|CorruptedPathDetected $e) {
                // A bad path is the caller's answer to give (404), not something to swallow into a
                // "nothing was deleted". Everything else -- s3 unreachable, a permission error --
                // still falls through, because one disk failing must not stop the other.
                throw $e;
            } catch (\Throwable) {
            }
        }

        return $deleted;
    }
}
