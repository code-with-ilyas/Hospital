<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class IntakeOutputRecord extends Model
{
    public const TYPES = ['intake' => 'Intake', 'output' => 'Output'];

    protected $fillable = ['admission_id', 'recorded_by', 'recorded_at', 'type', 'item', 'volume_ml', 'notes'];

    protected function casts(): array
    {
        return ['recorded_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (IntakeOutputRecord $record) {
            $record->recorded_at ??= now();
            if (empty($record->recorded_by) && auth()->check()) {
                $record->recorded_by = auth()->id();
            }
        });
    }

    /** [intake_ml, output_ml] totals for one calendar day. */
    public static function dailyTotals(int $admissionId, ?string $date = null): array
    {
        $date ??= now()->toDateString();
        $rows = static::where('admission_id', $admissionId)
            ->whereDate('recorded_at', $date)
            ->selectRaw('type, SUM(volume_ml) as total')->groupBy('type')->pluck('total', 'type');

        return ['intake' => (int) ($rows['intake'] ?? 0), 'output' => (int) ($rows['output'] ?? 0)];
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
