<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpdRequest extends Model
{
    public const TYPES = ['lab' => 'Laboratory', 'radiology' => 'Radiology'];

    protected $fillable = ['opd_visit_id', 'type', 'test_name', 'notes', 'status', 'created_by', 'lab_order_id', 'radiology_study_id'];

    public function visit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class, 'opd_visit_id');
    }

    /** Phase 4A: the laboratory order created from this request, if any. */
    public function labOrder(): BelongsTo
    {
        return $this->belongsTo(LabOrder::class);
    }

    /** Phase 4B: the radiology study created from this request, if any. */
    public function radiologyStudy(): BelongsTo
    {
        return $this->belongsTo(RadiologyStudy::class);
    }
}
