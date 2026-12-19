<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BedTransfer extends Model
{
    protected $fillable = [
        'admission_id', 'from_bed_id', 'to_bed_id', 'from_ward_id', 'to_ward_id',
        'transferred_at', 'transferred_by', 'reason',
    ];

    protected function casts(): array
    {
        return ['transferred_at' => 'datetime'];
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function fromBed(): BelongsTo
    {
        return $this->belongsTo(Bed::class, 'from_bed_id');
    }

    public function toBed(): BelongsTo
    {
        return $this->belongsTo(Bed::class, 'to_bed_id');
    }

    public function fromWard(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'from_ward_id');
    }

    public function toWard(): BelongsTo
    {
        return $this->belongsTo(Ward::class, 'to_ward_id');
    }

    public function transferredBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }

    public function isInitialAllocation(): bool
    {
        return $this->from_bed_id === null;
    }

    public function fromLabel(): string
    {
        return $this->from_bed_id
            ? trim(($this->fromWard?->name ?? '').' Bed '.($this->fromBed?->bed_number ?? ''))
            : 'Admission';
    }

    public function toLabel(): string
    {
        return trim(($this->toWard?->name ?? '').' Bed '.($this->toBed?->bed_number ?? ''));
    }
}
