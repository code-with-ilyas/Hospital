<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class EmergencyNote extends Model
{
    public const TYPES = [
        'triage' => 'Triage',
        'treatment' => 'Treatment',
        'disposition' => 'Disposition',
    ];

    protected $fillable = ['emergency_visit_id', 'recorded_by', 'recorded_at', 'note_type', 'note'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (EmergencyNote $note) {
            $note->recorded_at ??= now();
            if (empty($note->recorded_by) && auth()->check()) {
                $note->recorded_by = auth()->id();
            }
        });
    }

    public function visit(): BelongsTo
    {
        return $this->belongsTo(EmergencyVisit::class, 'emergency_visit_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
