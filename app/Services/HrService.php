<?php

namespace App\Services;

use App\Models\HrAttendance;
use App\Models\HrEmployee;
use App\Models\HrLeaveRequest;
use App\Models\User;
use App\Support\AuditLogger;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * HR rules (Phase 5B): leave balances are enforced on the backend — an
 * approval can never exceed the employee's yearly allowance for that type,
 * approved leave writes on_leave attendance for every covered date, and
 * cancelling a future approved leave restores the balance (the attendance
 * rows it created are removed; past approved leave cannot be cancelled).
 */
class HrService
{
    /** Monthly attendance counts for one employee. */
    public function monthlySummary(HrEmployee $employee, int $year, int $month): array
    {
        $counts = HrAttendance::where('employee_id', $employee->id)
            ->whereYear('date', $year)->whereMonth('date', $month)
            ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status');

        return [
            'present' => (int) ($counts['present'] ?? 0),
            'absent' => (int) ($counts['absent'] ?? 0),
            'late' => (int) ($counts['late'] ?? 0),
            'half_day' => (int) ($counts['half_day'] ?? 0),
            'on_leave' => (int) ($counts['on_leave'] ?? 0),
        ];
    }

    /** Bulk-mark one day for many employees (one row per employee+date, DB unique). */
    public function markAttendance(string $date, array $rows, User $user): int
    {
        $marked = 0;
        DB::transaction(function () use ($date, $rows, $user, &$marked) {
            foreach ($rows as $employeeId => $row) {
                $status = $row['status'] ?? null;
                if (! $status || ! array_key_exists($status, HrAttendance::STATUSES)) {
                    continue;
                }
                // Approved leave wins: a day covered by approved leave stays on_leave.
                if ($this->approvedLeaveCovers((int) $employeeId, $date)) {
                    $status = 'on_leave';
                }
                $this->upsertAttendance((int) $employeeId, $date, [
                    'status' => $status,
                    'in_time' => $row['in_time'] ?? null,
                    'notes' => $row['notes'] ?? null,
                    'marked_by' => $user->id,
                ]);
                $marked++;
            }
        });

        return $marked;
    }

    /** One attendance row per employee+date (whereDate match is SQLite/MySQL-safe). */
    private function upsertAttendance(int $employeeId, string $date, array $values): void
    {
        $existing = HrAttendance::where('employee_id', $employeeId)->whereDate('date', $date)->first();
        if ($existing) {
            $existing->update($values);
        } else {
            HrAttendance::create(['employee_id' => $employeeId, 'date' => $date] + $values);
        }
    }

    public function approvedLeaveCovers(int $employeeId, string $date): bool
    {
        return HrLeaveRequest::where('employee_id', $employeeId)
            ->where('status', 'approved')
            ->whereDate('from_date', '<=', $date)->whereDate('to_date', '>=', $date)
            ->exists();
    }

    public function requestLeave(HrEmployee $employee, string $type, string $from, string $to, string $reason, User $user): HrLeaveRequest
    {
        $fromDate = Carbon::parse($from);
        $toDate = Carbon::parse($to);
        if ($toDate->lt($fromDate)) {
            throw ValidationException::withMessages(['to_date' => 'Leave end date cannot be before the start date.']);
        }
        $days = $fromDate->diffInDays($toDate) + 1;

        $overlap = HrLeaveRequest::where('employee_id', $employee->id)
            ->whereIn('status', ['pending', 'approved'])
            ->whereDate('from_date', '<=', $toDate->toDateString())
            ->whereDate('to_date', '>=', $fromDate->toDateString())
            ->exists();
        if ($overlap) {
            throw ValidationException::withMessages(['from_date' => 'This employee already has a pending/approved leave covering these dates.']);
        }

        $balance = $employee->leaveBalance($type, (int) $fromDate->year);
        if ($days > $balance) {
            throw ValidationException::withMessages(['from_date' => "Only {$balance} {$type} leave day(s) remain for {$fromDate->year}; this request needs {$days}."]);
        }

        $leave = HrLeaveRequest::create([
            'employee_id' => $employee->id,
            'leave_type' => $type,
            'from_date' => $fromDate->toDateString(),
            'to_date' => $toDate->toDateString(),
            'days' => $days,
            'reason' => $reason,
            'status' => 'pending',
            'created_by' => $user->id,
        ]);
        AuditLogger::log('hr.leave_requested', $leave, "Leave requested: {$employee->name} {$leave->datesLabel()} ({$leave->typeLabel()})");

        return $leave;
    }

    public function approveLeave(HrLeaveRequest $leave, User $user, ?string $notes = null): void
    {
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['leave' => 'Only a pending leave request can be approved.']);
        }
        $employee = $leave->employee;
        // Re-check the balance at approval time (another approval may have used it).
        $balance = $employee->leaveBalance($leave->leave_type, (int) $leave->from_date->year);
        if ((int) $leave->days > $balance) {
            throw ValidationException::withMessages(['leave' => "Cannot approve: only {$balance} {$leave->leave_type} day(s) remain, this request needs {$leave->days}."]);
        }

        DB::transaction(function () use ($leave, $user, $notes, $employee) {
            $leave->update(['status' => 'approved', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_notes' => $notes]);
            // Approved leave marks attendance on_leave for every covered date.
            for ($date = $leave->from_date->copy(); $date->lte($leave->to_date); $date->addDay()) {
                $this->upsertAttendance((int) $employee->id, $date->toDateString(), [
                    'status' => 'on_leave', 'notes' => 'Approved '.$leave->typeLabel().' leave', 'marked_by' => $user->id,
                ]);
            }
        });
        AuditLogger::log('hr.leave_approved', $leave, "Leave approved: {$employee->name} {$leave->datesLabel()} ({$leave->typeLabel()}) by {$user->name}");
    }

    public function rejectLeave(HrLeaveRequest $leave, User $user, ?string $notes = null): void
    {
        if ($leave->status !== 'pending') {
            throw ValidationException::withMessages(['leave' => 'Only a pending leave request can be rejected.']);
        }
        $leave->update(['status' => 'rejected', 'decided_by' => $user->id, 'decided_at' => now(), 'decision_notes' => $notes]);
        AuditLogger::log('hr.leave_rejected', $leave, "Leave rejected: {$leave->employee->name} {$leave->datesLabel()} by {$user->name}");
    }

    /** Cancel a future approved leave: balance returns, its on_leave rows are removed. */
    public function cancelLeave(HrLeaveRequest $leave, User $user): void
    {
        if ($leave->status === 'pending') {
            $leave->update(['status' => 'cancelled', 'decided_by' => $user->id, 'decided_at' => now()]);
            AuditLogger::log('hr.leave_cancelled', $leave, "Pending leave cancelled: {$leave->employee->name} {$leave->datesLabel()}");

            return;
        }
        if ($leave->status !== 'approved') {
            throw ValidationException::withMessages(['leave' => 'Only a pending or approved leave can be cancelled.']);
        }
        if ($leave->from_date->lte(now()->startOfDay())) {
            throw ValidationException::withMessages(['leave' => 'This leave has already started and cannot be cancelled.']);
        }

        DB::transaction(function () use ($leave, $user) {
            $leave->update(['status' => 'cancelled', 'decided_by' => $user->id, 'decided_at' => now()]);
            HrAttendance::where('employee_id', $leave->employee_id)
                ->where('status', 'on_leave')
                ->whereDate('date', '>=', $leave->from_date->toDateString())
                ->whereDate('date', '<=', $leave->to_date->toDateString())
                ->delete();
        });
        AuditLogger::log('hr.leave_cancelled', $leave, "Approved leave cancelled (balance restored): {$leave->employee->name} {$leave->datesLabel()} by {$user->name}");
    }
}
