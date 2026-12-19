<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Claim attachment stored on the PRIVATE disk; downloads are permission-checked. */
class ClaimDocument extends Model
{
    public const TYPES = [
        'form' => 'Claim Form',
        'report' => 'Medical Report',
        'bill' => 'Bill / Invoice Copy',
        'other' => 'Other',
    ];

    protected $fillable = [
        'insurance_claim_id', 'doc_type', 'original_name', 'file_path',
        'mime_type', 'size_bytes', 'uploaded_by',
    ];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    public function claim(): BelongsTo
    {
        return $this->belongsTo(InsuranceClaim::class, 'insurance_claim_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->doc_type] ?? $this->doc_type;
    }

    public function sizeLabel(): string
    {
        $bytes = (int) $this->size_bytes;

        return $bytes >= 1048576
            ? number_format($bytes / 1048576, 1).' MB'
            : number_format(max(1, $bytes / 1024), 0).' KB';
    }
}
