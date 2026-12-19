<?php

namespace App\Console\Commands;

use App\Models\Doctor;
use App\Models\Patient;
use App\Models\Setting;
use App\Models\User;
use App\Support\PublicImage;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * Move previously uploaded public images from the "public" storage disk
 * (storage/app/public/...) into public/uploads/... — the Jalil pattern —
 * and rewrite the database paths. After this, images no longer depend
 * on the public/storage symlink. Safe to run repeatedly.
 */
class MigrateImagesToPublic extends Command
{
    protected $signature = 'images:migrate-to-public';

    protected $description = 'Move uploaded public images from the storage disk into public/uploads and update DB paths';

    public function handle(): int
    {
        $moved = 0;
        $missing = 0;

        foreach (['logo_path', 'favicon_path', 'favicon_32_path', 'apple_touch_icon_path'] as $key) {
            [$m, $x] = $this->migratePath(Setting::get($key), fn (string $new) => Setting::set($key, $new));
            $moved += $m;
            $missing += $x;
        }

        foreach (User::whereNotNull('photo')->get() as $user) {
            [$m, $x] = $this->migratePath($user->photo, fn (string $new) => $user->forceFill(['photo' => $new])->save());
            $moved += $m;
            $missing += $x;
        }

        foreach (Doctor::whereNotNull('photo')->get() as $doctor) {
            [$m, $x] = $this->migratePath($doctor->photo, fn (string $new) => $doctor->forceFill(['photo' => $new])->save());
            $moved += $m;
            $missing += $x;
        }

        foreach (Patient::withTrashed()->whereNotNull('photo')->get() as $patient) {
            [$m, $x] = $this->migratePath($patient->photo, fn (string $new) => $patient->forceFill(['photo' => $new])->save());
            $moved += $m;
            $missing += $x;
        }

        $this->info("Images migrated to public/uploads: {$moved}. Missing files skipped: {$missing}.");

        return self::SUCCESS;
    }

    /**
     * @return array{0: int, 1: int} [moved, missing]
     */
    private function migratePath(?string $path, callable $save): array
    {
        if ($path === null || trim($path) === '' || str_starts_with($path, PublicImage::UPLOADS_PREFIX)) {
            return [0, 0];
        }

        if (! Storage::disk('public')->exists($path)) {
            return [0, 1];
        }

        $newPath = PublicImage::UPLOADS_PREFIX.ltrim($path, '/');
        $target = public_path($newPath);

        if (! is_dir(dirname($target))) {
            mkdir(dirname($target), 0755, true);
        }

        File::copy(Storage::disk('public')->path($path), $target);
        $save($newPath);

        return [1, 0];
    }
}
