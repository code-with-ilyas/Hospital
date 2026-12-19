<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Employee record. Bank fields are hidden from serialization and only ever rendered for hr.salary_view. */
class HrEmployee extends Model
{
    protected $table = 'hr_employees';

    protected $fillable = ['employee_number', 'user_id', 'doctor_id', 'name', 'cnic', 'department_id', 'department_text', 'designation', 'joining_date', 'shift_id', 'basic_salary_paisa', 'house_allowance_paisa', 'medical_allowance_paisa', 'transport_allowance_paisa', 'other_allowance_paisa', 'bank_name', 'bank_account_title', 'bank_account_number', 'bank_iban', 'phone', 'email', 'address', 'casual_leave_days', 'sick_leave_days', 'annual_leave_days', 'is_active', 'created_by'];

    protected $hidden = ['bank_name', 'bank_account_title', 'bank_account_number', 'bank_iban'];

    protected $attributes = ['casual_leave_days' => 10, 'sick_leave_days' => 8, 'annual_leave_days' => 14, 'basic_salary_paisa' => 0, 'house_allowance_paisa' => 0, 'medical_allowance_paisa' => 0, 'transport_allowance_paisa' => 0, 'other_allowance_paisa' => 0, 'is_active' => true];

    protected function casts(): array
    {
        return ['joining_date' => 'date', 'is_active' => 'boolean', 'basic_salary_paisa' => 'integer', 'house_allowance_paisa' => 'integer', 'medical_allowance_paisa' => 'integer', 'transport_allowance_paisa' => 'integer', 'other_allowance_paisa' => 'integer', 'casual_leave_days' => 'integer', 'sick_leave_days' => 'integer', 'annual_leave_days' => 'integer'];
    }

    protected static function booted(): void
    {
        static::creating(function (HrEmployee $e) {
            if (empty($e->employee_number)) {
                $e->employee_number = static::nextEmployeeNumber();
            } if (empty($e->created_by) && auth()->check()) {
                $e->created_by = auth()->id();
            }
        });
    }

    public static function nextEmployeeNumber(): string
    {
        $last = static::where('employee_number', 'like', 'EMP-%')->orderByRaw('CAST(SUBSTR(employee_number,5) AS UNSIGNED) DESC')->value('employee_number');
        $next = $last ? ((int) substr($last, 4)) + 1 : 1;
        do {
            $c = 'EMP-'.str_pad((string) $next, 6, '0', STR_PAD_LEFT);
            $next++;
        } while (static::where('employee_number', $c)->exists());

        return $c;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(Doctor::class);
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    public function shift(): BelongsTo
    {
        return $this->belongsTo(HrShift::class, 'shift_id');
    }

    public function attendances(): HasMany
    {
        return $this->hasMany(HrAttendance::class, 'employee_id')->latest('date');
    }

    public function leaveRequests(): HasMany
    {
        return $this->hasMany(HrLeaveRequest::class, 'employee_id')->latest('from_date');
    }

    public function payslips(): HasMany
    {
        return $this->hasMany(HrPayslip::class, 'employee_id');
    }

    public function advances(): HasMany
    {
        return $this->hasMany(HrSalaryAdvance::class, 'employee_id')->latest('advance_date');
    }

    public function departmentLabel(): string
    {
        return $this->department?->name ?? $this->department_text ?? '—';
    }

    public function allowancesPaisa(): int
    {
        return (int) $this->house_allowance_paisa + (int) $this->medical_allowance_paisa + (int) $this->transport_allowance_paisa + (int) $this->other_allowance_paisa;
    }

    public function basicLabel(): string
    {
        return Money::pkr((int) $this->basic_salary_paisa);
    }

    public function grossLabel(): string
    {
        return Money::pkr((int) $this->basic_salary_paisa + $this->allowancesPaisa());
    }

    public function leaveAllowance(string $type): int
    {
        return match ($type) {
            'casual' => (int) $this->casual_leave_days,'sick' => (int) $this->sick_leave_days,'annual' => (int) $this->annual_leave_days,default => 0
        };
    }

    /** Approved (not cancelled) leave days used in a calendar year. */
    public function leaveUsed(string $type, int $year): int
    {
        return (int) $this->leaveRequests()->where('leave_type', $type)->where('status', 'approved')->whereYear('from_date', $year)->sum('days');
    }

    public function leaveBalance(string $type, ?int $year = null): int
    {
        $year ??= now()->year;

        return $this->leaveAllowance($type) - $this->leaveUsed($type, $year);
    }

    public function scopeSearch($q, ?string $term)
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $q;
        } $digits = preg_replace('/\D+/', '', $term);

        return $q->where(fn ($x) => $x->where('name', 'like', "%{$term}%")->orWhere('employee_number', 'like', "%{$term}%")->orWhere('designation', 'like', "%{$term}%")->orWhere('phone', 'like', "%{$term}%")->orWhere('department_text', 'like', "%{$term}%")->orWhereHas('department', fn ($d) => $d->where('name', 'like', "%{$term}%"))->when($digits !== '', fn ($y) => $y->orWhereRaw("REPLACE(cnic,'-','') LIKE ?",["%{$digits}%"])));
    }
}
