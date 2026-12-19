<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RadiologyReport extends Model
{
    protected $fillable = [
        'radiology_study_id', 'findings', 'impression', 'is_critical',
        'critical_note', 'reported_by', 'verified_by', 'verified_at',
        'status', 'sent_back_reason',
    ];

    protected function casts(): array
    {
        return ['is_critical' => 'boolean', 'verified_at' => 'datetime'];
    }

    public function study(): BelongsTo
    {
        return $this->belongsTo(RadiologyStudy::class, 'radiology_study_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    public function isVerified(): bool
    {
        return $this->status === 'verified';
    }
}
