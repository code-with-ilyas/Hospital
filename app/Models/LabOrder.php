<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class LabOrder extends Model
{
    public const SOURCES = ['opd' => 'OPD', 'ipd' => 'IPD (Ward)', 'direct' => 'Direct Order'];

    public const PRIORITIES = ['routine' => 'Routine', 'urgent' => 'Urgent'];

    public const STATUSES = [
        'ordered' => 'Ordered',
        'sample_collected' => 'Sample Collected',
        'processing' => 'Processing',
        'result_entered' => 'Result Entered — Awaiting Verification',
        'verified' => 'Verified',
        'cancelled' => 'Cancelled',
    ];

    protected $fillable = [
        'order_number', 'patient_id', 'doctor_id', 'ordered_by', 'source',
        'opd_visit_id', 'admission_id', 'priority', 'status', 'ordered_at',
        'total_paisa', 'notes',
    ];

    protected function casts(): array
    {
        return ['ordered_at' => 'datetime', 'total_paisa' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (LabOrder $order) {
            if (empty($order->order_number)) {
                $order->order_number = static::nextOrderNumber();
            }
            $order->ordered_at ??= now();
            if (empty($order->ordered_by) && auth()->check()) {
                $order->ordered_by = auth()->id();
            }
        });
    }

    public static function nextOrderNumber(): string
    {
        $last = static::where('order_number', 'like', 'LAB-%')
            ->orderByRaw('CAST(SUBSTR(order_number, 5) AS UNSIGNED) DESC')->value('order_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $candidate = 'LAB-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('order_number', $candidate)->exists());

        return $candidate;
    }

    public function items(): HasMany
    {
        return $this->hasMany(LabOrderItem::class)->orderBy('id');
    }

    public function verifiedItems(): HasMany
    {
        return $this->items()->where('status', 'verified');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function orderedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(Admission::class);
    }

    public function opdVisit(): BelongsTo
    {
        return $this->belongsTo(OpdVisit::class);
    }

    public function statusLabel(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    public function statusBadgeClasses(): string
    {
        return [
            'ordered' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'sample_collected' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'processing' => 'bg-navy-50 text-navy-700 ring-navy-100 dark:bg-navy-800 dark:text-slate-200 dark:ring-navy-700',
            'result_entered' => 'bg-amber-50 text-amber-700 ring-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:ring-amber-900',
            'verified' => 'bg-emerald-50 text-emerald-700 ring-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:ring-emerald-900',
            'cancelled' => 'bg-slate-100 text-slate-500 ring-slate-200 dark:bg-navy-800 dark:text-slate-400 dark:ring-navy-700',
        ][$this->status] ?? 'bg-slate-100 text-slate-600 ring-slate-200';
    }

    public function totalLabel(): string
    {
        return Money::format((int) $this->total_paisa);
    }

    public function hasCritical(): bool
    {
        return $this->items->contains(fn (LabOrderItem $i) => $i->has_critical);
    }

    /** Roll the order status up from its items (least-advanced active stage wins). */
    public function recomputeStatus(): void
    {
        if ($this->status === 'cancelled') {
            return;
        }
        $statuses = $this->items()->pluck('status');
        if ($statuses->isEmpty()) {
            return;
        }
        $this->status = match (true) {
            $statuses->every(fn ($s) => $s === 'verified') => 'verified',
            $statuses->contains('result_entered') || $statuses->contains('sent_back') => 'result_entered',
            $statuses->contains('processing') => 'processing',
            $statuses->contains('sample_collected') => 'sample_collected',
            default => 'ordered',
        };
        $this->save();
    }

    /**
     * Verified-only rule at query level: lab staff (collect / results /
     * verify) see every order; everyone else (doctors, admins viewing)
     * sees only orders that have at least one VERIFIED item.
     */
    public function scopeVisibleTo($query, User $user)
    {
        if ($user->canAny(['lab.collect', 'lab.results', 'lab.verify'])) {
            return $query;
        }

        return $query->whereHas('items', fn ($q) => $q->where('status', 'verified'));
    }

    public function scopeSearch($query, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }

        return $query->where(fn ($q) => $q->where('order_number', 'like', "%{$term}%")
            ->orWhereHas('patient', fn ($p) => $p->where('full_name', 'like', "%{$term}%")
                ->orWhere('mr_number', 'like', "%{$term}%")
                ->orWhere('phone', 'like', "%{$term}%"))
            ->orWhereHas('items.test', fn ($t) => $t->where('name', 'like', "%{$term}%")->orWhere('code', 'like', "%{$term}%"))
            ->orWhereHas('items', fn ($i) => $i->where('sample_id', 'like', "%{$term}%")));
    }
}
