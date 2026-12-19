<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NursingNote extends Model
{
    public const SHIFTS = [
        'morning' => 'Morning Shift',
        'evening' => 'Evening Shift',
        'night' => 'Night Shift',
        'general' => 'General',
    ];

    protected $fillable = ['admission_id', 'recorded_by', 'recorded_at', 'shift', 'note'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (NursingNote $note) {
            $note->recorded_at ??= now();
            if (empty($note->recorded_by) && auth()->check()) {
                $note->recorded_by = auth()->id();
            }
        });
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
