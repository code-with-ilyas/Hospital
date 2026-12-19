<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OpdRequest extends Model
{
    public const TYPES = ['lab' => 'Laboratory', 'radiology' => 'Radiology'];

    protected $fillable = ['opd_visit_id', 'type', 'test_name', 'notes', 'status', 'created_by'];

    public function visit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class, 'opd_visit_id');
    }
}
