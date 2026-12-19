<?php

namespace App\Services;

use App\Support\PublicImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Small GD-based image helper for branding uploads (logo, favicon, avatars).
 * Files are stored under public/uploads/... (Jalil pattern, see
 * App\Support\PublicImage) so they display on any host without a
 * storage symlink. Every method degrades gracefully when GD is
 * unavailable: the original upload is stored untouched instead of
 * failing the request.
 */
class ImageProcessor
{
    /**
     * Store an avatar: center-crop to a square and resize to 256x256 (JPEG)
     * when GD is available, otherwise store the original file.
     * Returns the public-relative path (uploads/...).
     */
    public function storeAvatar(UploadedFile $file, string $directory = 'avatars'): string
    {
        if (! $this->gdAvailable()) {
            return PublicImage::store($file, $directory, 'avatar');
        }

        $image = $this->loadImage($file->getRealPath(), $file->getMimeType());
        if ($image === null) {
            return PublicImage::store($file, $directory, 'avatar');
        }

        $square = $this->centerCropSquare($image, 256);
        imagedestroy($image);

        $path = PublicImage::pathFor($directory, 'avatar-'.Str::random(16).'.jpg');
        $full = public_path($path);
        $this->ensureDirectory($full);
        imagejpeg($square, $full, 88);
        imagedestroy($square);

        return $path;
    }

    /**
     * Store a favicon upload and, for raster images with GD available,
     * generate a 32x32 browser favicon PNG and a 180x180 apple-touch-icon.
     *
     * @return array{favicon_path: string, favicon_32_path: ?string, apple_touch_icon_path: ?string}
     */
    public function storeFavicon(UploadedFile $file, string $directory = 'hospital'): array
    {
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->guessExtension() ?: 'png');
        $base = 'favicon-'.Str::random(12);
        $originalPath = PublicImage::pathFor($directory, $base.'.'.$extension);

        $full = public_path($originalPath);
        $this->ensureDirectory($full);
        $file->move(dirname($full), basename($full));

        $result = [
            'favicon_path' => $originalPath,
            'favicon_32_path' => null,
            'apple_touch_icon_path' => null,
        ];

        $isRaster = in_array($extension, ['png', 'jpg', 'jpeg', 'webp'], true);
        if (! $isRaster || ! $this->gdAvailable()) {
            return $result;
        }

        $image = $this->loadImage($full, $file->getMimeType());
        if ($image === null) {
            return $result;
        }

        foreach ([32 => 'favicon_32_path', 180 => 'apple_touch_icon_path'] as $size => $key) {
            $resized = $this->centerCropSquare($image, $size, transparent: true);
            $path = PublicImage::pathFor($directory, $base.'-'.$size.'.png');
            $target = public_path($path);
            $this->ensureDirectory($target);
            imagepng($resized, $target);
            imagedestroy($resized);
            $result[$key] = $path;
        }

        imagedestroy($image);

        return $result;
    }

    public function gdAvailable(): bool
    {
        return extension_loaded('gd');
    }

    private function loadImage(string $path, ?string $mime): mixed
    {
        $image = match ($mime) {
            'image/png' => @imagecreatefrompng($path),
            'image/jpeg' => @imagecreatefromjpeg($path),
            'image/webp' => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            'image/gif' => @imagecreatefromgif($path),
            default => @imagecreatefromstring((string) file_get_contents($path)),
        };

        if ($image === false || $image === null) {
            return null;
        }

        return $this->fixOrientation($image, $path, $mime);
    }

    private function fixOrientation(mixed $image, string $path, ?string $mime): mixed
    {
        if ($mime !== 'image/jpeg' || ! function_exists('exif_read_data')) {
            return $image;
        }

        $exif = @exif_read_data($path);
        $orientation = $exif['Orientation'] ?? 1;

        return match ((int) $orientation) {
            3 => imagerotate($image, 180, 0),
            6 => imagerotate($image, -90, 0),
            8 => imagerotate($image, 90, 0),
            default => $image,
        };
    }

    private function centerCropSquare(mixed $image, int $size, bool $transparent = false): mixed
    {
        $width = imagesx($image);
        $height = imagesy($image);
        $side = min($width, $height);
        $srcX = (int) (($width - $side) / 2);
        $srcY = (int) (($height - $side) / 2);

        $canvas = imagecreatetruecolor($size, $size);

        if ($transparent) {
            imagealphablending($canvas, false);
            imagesavealpha($canvas, true);
            $clear = imagecolorallocatealpha($canvas, 0, 0, 0, 127);
            imagefill($canvas, 0, 0, $clear);
        } else {
            $white = imagecolorallocate($canvas, 255, 255, 255);
            imagefill($canvas, 0, 0, $white);
        }

        imagecopyresampled($canvas, $image, 0, 0, $srcX, $srcY, $size, $size, $side, $side);

        return $canvas;
    }

    private function ensureDirectory(string $fullPath): void
    {
        $dir = dirname($fullPath);
        if (! is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
    }
}
