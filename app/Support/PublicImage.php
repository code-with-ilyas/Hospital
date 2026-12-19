<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Public image storage — Jalil Traders pattern.
 *
 * Uploaded public images (logo, favicon, avatars, doctor/patient photos)
 * are stored directly under public/uploads/... and their URLs are built
 * with asset(), i.e. from the CURRENT REQUEST host. This means:
 *
 *  - No `storage:link` symlink is needed, so images keep working even
 *    when the symlink is missing, stale or points somewhere else.
 *  - Images load on whatever host the site is opened from (Laragon
 *    .test domain, localhost, 127.0.0.1:8000, LAN IP, production domain),
 *    even when APP_URL in .env names a different host.
 *
 * Legacy paths stored on the "public" disk (e.g. "doctors/xxx.jpg")
 * keep working through the storage/ fallback until they are moved with
 * the `images:migrate-to-public` command. Patient documents are NOT
 * handled here — they stay on the private disk.
 */
class PublicImage
{
    public const UPLOADS_PREFIX = 'uploads/';

    /**
     * Store an uploaded image under public/uploads/{folder} and return
     * the public-relative path to save in the database.
     */
    public static function store(UploadedFile $file, string $folder, ?string $prefix = null, string $errorKey = 'photo'): string
    {
        // An invalid upload (e.g. PHP size limit hit, temp file vanished)
        // must surface as a friendly validation error, never a 500.
        $tempPath = $file->getRealPath() ?: $file->getPathname();
        if (! $file->isValid() || $tempPath === '' || ! is_file($tempPath)) {
            throw ValidationException::withMessages([
                $errorKey => 'The uploaded image could not be read. Please try again.',
            ]);
        }

        $folder = trim($folder, '/');
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'jpg');
        $filename = ($prefix ? Str::slug($prefix).'-' : '').Str::random(16).'.'.$extension;

        $dir = public_path(self::UPLOADS_PREFIX.$folder);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        $file->move($dir, $filename);

        return self::UPLOADS_PREFIX.$folder.'/'.$filename;
    }

    /**
     * Public-relative path for a file that will be written manually
     * (e.g. GD-generated favicon sizes) under public/uploads/{folder}.
     */
    public static function pathFor(string $folder, string $filename): string
    {
        return self::UPLOADS_PREFIX.trim($folder, '/').'/'.$filename;
    }

    /**
     * Browser URL for a stored image path, built from the request host.
     * Returns null when there is no path or the file no longer exists,
     * so callers can fall back to initials/placeholders.
     */
    public static function url(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        $path = ltrim(str_replace('\\', '/', trim($path)), '/');

        if (Str::startsWith($path, ['http://', 'https://'])) {
            return $path;
        }

        if (Str::startsWith($path, 'storage/')) {
            $path = Str::after($path, 'storage/');
        }

        if (trim($path) === '') {
            return null;
        }

        if (Str::startsWith($path, self::UPLOADS_PREFIX)) {
            return is_file(public_path($path)) ? asset($path) : null;
        }

        // Legacy public-disk path (pre-Jalil-pattern uploads).
        if (is_file(public_path(self::UPLOADS_PREFIX.$path))) {
            return asset(self::UPLOADS_PREFIX.$path);
        }

        return Storage::disk('public')->exists($path) ? asset('storage/'.$path) : null;
    }

    /** Absolute filesystem path of a stored image, or null when missing. */
    public static function localPath(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        $path = ltrim(str_replace('\\', '/', trim($path)), '/');

        if (Str::startsWith($path, 'storage/')) {
            $path = Str::after($path, 'storage/');
        }

        if (trim($path) === '') {
            return null;
        }

        $candidates = Str::startsWith($path, self::UPLOADS_PREFIX)
            ? [public_path($path)]
            : [public_path(self::UPLOADS_PREFIX.$path), Storage::disk('public')->path($path)];

        foreach ($candidates as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /** Base64 data URI for embedding an image in PDFs, or null. */
    public static function dataUri(?string $path): ?string
    {
        $local = static::localPath($path);
        if ($local === null) {
            return null;
        }

        $mime = mime_content_type($local) ?: 'image/jpeg';

        return 'data:'.$mime.';base64,'.base64_encode((string) file_get_contents($local));
    }

    public static function exists(?string $path): bool
    {
        return static::localPath($path) !== null;
    }

    /** Delete a stored image from wherever it lives (uploads/ or public disk). */
    public static function delete(?string $path): void
    {
        if ($path === null || trim($path) === '') {
            return;
        }

        $path = ltrim(str_replace('\\', '/', trim($path)), '/');

        if (Str::startsWith($path, 'storage/')) {
            $path = Str::after($path, 'storage/');
        }

        if (trim($path) === '') {
            return;
        }

        if (Str::startsWith($path, self::UPLOADS_PREFIX)) {
            $full = public_path($path);
            if (is_file($full)) {
                File::delete($full);
            }

            return;
        }

        $uploadsCopy = public_path(self::UPLOADS_PREFIX.$path);
        if (is_file($uploadsCopy)) {
            File::delete($uploadsCopy);
        }

        Storage::disk('public')->delete($path);
    }
}
