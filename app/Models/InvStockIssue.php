<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class InvStockIssue extends Model
{
    protected $table = 'inv_stock_issues';

    public const TO_TYPES = ['department' => 'Department', 'ward' => 'Ward', 'ot' => 'Operation Theatre', 'er' => 'Emergency', 'other' => 'Other'];

    protected $fillable = ['issue_number', 'store_id', 'issued_to_type', 'issued_to_name', 'department_id', 'issue_date', 'status', 'issued_by', 'notes'];

    protected function casts(): array
    {
        return ['issue_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::creating(function (InvStockIssue $i) {
            if (empty($i->issue_number)) {
                $i->issue_number = static::nextNumber();
            } $i->issue_date ??= now()->toDateString();
            if (empty($i->issued_by) && auth()->check()) {
                $i->issued_by = auth()->id();
            }
        });
    }

    public static function nextNumber(): string
    {
        $last = static::where('issue_number', 'like', 'ISS-%')->orderByRaw('CAST(SUBSTR(issue_number,5) AS UNSIGNED) DESC')->value('issue_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $c = 'ISS-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('issue_number', $c)->exists());

        return $c;
    }

    public function store(): BelongsTo
    {
        return $this->belongsTo(InvStore::class, 'store_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function items(): HasMany
    {
        return $this->hasMany(InvStockIssueItem::class, 'stock_issue_id');
    }

    public function toLabel(): string
    {
        return (self::TO_TYPES[$this->issued_to_type] ?? $this->issued_to_type).' — '.$this->issued_to_name;
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        }

return $q->where(fn ($x) => $x->where('issue_number', 'like', "%{$term}%")->orWhere('issued_to_name', 'like', "%{$term}%"));
    }
}
