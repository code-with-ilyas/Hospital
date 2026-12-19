<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Doctor rounds / progress note on an admission. */
class ProgressNote extends Model
{
    protected $fillable = ['admission_id', 'doctor_id', 'recorded_by', 'recorded_at', 'note'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (ProgressNote $note) {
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

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
