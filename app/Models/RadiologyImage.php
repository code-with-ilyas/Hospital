<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A study image on the PRIVATE disk. There is deliberately no public URL:
 * images are served only through the authorized radiology image route.
 * JPEG/PNG get in-browser previews; DICOM (.dcm) files are downloadable.
 */
class RadiologyImage extends Model
{
    protected $fillable = [
        'radiology_study_id', 'file_path', 'original_name', 'mime_type',
        'file_size', 'is_dicom', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['is_dicom' => 'boolean'];
    }

    public function study(): BelongsTo
    {
        return $this->belongsTo(RadiologyStudy::class, 'radiology_study_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isPreviewable(): bool
    {
        return ! $this->is_dicom && in_array($this->mime_type, ['image/jpeg', 'image/png'], true);
    }

    public function humanSize(): string
    {
        $bytes = (int) $this->file_size;
        if ($bytes < 1024) {
            return $bytes.' B';
        }
        if ($bytes < 1024 * 1024) {
            return round($bytes / 1024, 1).' KB';
        }

        return round($bytes / (1024 * 1024), 1).' MB';
    }
}
