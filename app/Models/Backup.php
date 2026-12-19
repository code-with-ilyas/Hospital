<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One backup zip created by BackupService. The zip itself lives on the
 * private disk (backups/…) and is only reachable through the authorized,
 * audited download route — never a public URL.
 */
class Backup extends Model
{
    public const TYPES = [
        'manual' => 'Manual',
        'scheduled' => 'Scheduled',
        'pre_restore' => 'Pre-Restore Safety',
    ];

    protected $fillable = [
        'filename', 'path', 'size_bytes', 'type', 'status',
        'db_driver', 'file_count', 'manifest', 'notes', 'created_by',
    ];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'file_count' => 'integer', 'manifest' => 'array'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function typeBadgeClasses(): string
    {
        return match ($this->type) {
            'scheduled' => 'bg-medical-50 text-medical-700 ring-1 ring-medical-100 dark:bg-medical-950/50 dark:text-medical-300',
            'pre_restore' => 'bg-amber-50 text-amber-700 ring-1 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300',
            default => 'bg-tealmed-50 text-tealmed-700 ring-1 ring-tealmed-100 dark:bg-tealmed-950/50 dark:text-tealmed-300',
        };
    }

    public function sizeLabel(): string
    {
        $bytes = (int) $this->size_bytes;
        if ($bytes >= 1073741824) {
            return number_format($bytes / 1073741824, 2).' GB';
        }
        if ($bytes >= 1048576) {
            return number_format($bytes / 1048576, 2).' MB';
        }
        if ($bytes >= 1024) {
            return number_format($bytes / 1024, 1).' KB';
        }

        return $bytes.' B';
    }
}
