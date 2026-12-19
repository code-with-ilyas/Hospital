<!DOCTYPE html>
<html lang="en"><head><meta charset="utf-8"><title>Payslip — {{ $payslip->employee->name }}</title>
<style>body{margin:24px;background:#fff;} @media print{.no-print{display:none;}}</style></head>
<body>
<div class="no-print" style="max-width:760px;margin:0 auto 16px;display:flex;gap:8px;">
    <button onclick="window.print()" style="background:#0D9488;color:#fff;border:0;padding:10px 18px;border-radius:999px;font-weight:bold;cursor:pointer;">Print Payslip</button>
    <a href="{{ route('hr.payslips.pdf', $payslip) }}" style="background:#0F2A4A;color:#fff;padding:10px 18px;border-radius:999px;font-weight:bold;text-decoration:none;">Download PDF</a>
</div>

@php $e = $payslip->employee; $p = $payslip->payroll; @endphp
<div style="max-width:760px;margin:0 auto;font-family:Arial,Helvetica,sans-serif;color:#0F2A4A;">
    <div style="display:flex;justify-content:space-between;align-items:flex-start;border-bottom:3px solid #0D9488;padding-bottom:12px;">
        <div>
            <div style="font-size:22px;font-weight:bold;">{{ \App\Models\Setting::get('hospital_name', 'City Care Hospital') }}</div>
            <div style="font-size:12px;color:#64748b;">{{ \App\Models\Setting::get('address') }} · {{ \App\Models\Setting::get('phone') }}</div>
        </div>
        <div style="text-align:right;">
            <div style="font-size:16px;font-weight:bold;">SALARY SLIP</div>
            <div style="font-size:12px;color:#64748b;">{{ $p->periodLabel() }} · {{ $p->period_start->format('d-m-Y') }} → {{ $p->period_end->format('d-m-Y') }}</div>
            <div style="font-size:12px;color:#64748b;">Status: {{ $p->isFinalized() ? 'Finalized' : 'Draft' }}@if($payslip->isPaid()) · Paid {{ $payslip->paid_at->format('d-m-Y') }}@endif</div>
        </div>
    </div>
    <table style="width:100%;margin-top:16px;font-size:13px;border-collapse:collapse;">
        <tr><td style="padding:4px 0;color:#64748b;">Employee</td><td style="font-weight:bold;">{{ $e->name }} ({{ $e->employee_number }})</td><td style="color:#64748b;">Designation</td><td>{{ $e->designation }}</td></tr>
        <tr><td style="padding:4px 0;color:#64748b;">Department</td><td>{{ $e->departmentLabel() }}</td><td style="color:#64748b;">Shift</td><td>{{ $e->shift?->label() ?? '—' }}</td></tr>
        <tr><td style="padding:4px 0;color:#64748b;">Joining Date</td><td>{{ $e->joining_date->format('d-m-Y') }}</td><td style="color:#64748b;">Attendance</td><td>P {{ $payslip->present_days }} · A {{ $payslip->absent_days }} · Late {{ $payslip->late_days }} · Half {{ $payslip->half_days }} · Leave {{ $payslip->leave_days }}</td></tr>
    </table>
    <table style="width:100%;margin-top:20px;font-size:13px;border-collapse:collapse;">
        <tr style="background:#0F2A4A;color:#fff;"><th style="text-align:left;padding:8px;">Earnings</th><th style="text-align:right;padding:8px;">Amount</th></tr>
        <tr><td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">Basic Salary</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ \App\Support\Money::pkr((int) $payslip->basic_paisa) }}</td></tr>
        <tr><td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">Allowances</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ \App\Support\Money::pkr((int) $payslip->allowances_paisa) }}</td></tr>
        @if($payslip->commission_paisa > 0)<tr><td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">Doctor Commission (on collected {{ \App\Support\Money::pkr((int) $payslip->commission_base_paisa) }})</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ \App\Support\Money::pkr((int) $payslip->commission_paisa) }}</td></tr>@endif
        @if($payslip->overtime_paisa > 0)<tr><td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">Overtime</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ \App\Support\Money::pkr((int) $payslip->overtime_paisa) }}</td></tr>@endif
        @if($payslip->additions_paisa > 0)<tr><td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">Additions</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ \App\Support\Money::pkr((int) $payslip->additions_paisa) }}</td></tr>@endif
        <tr><td style="padding:6px 8px;font-weight:bold;">Gross Pay</td><td style="text-align:right;padding:6px 8px;font-weight:bold;">{{ \App\Support\Money::pkr((int) $payslip->gross_paisa) }}</td></tr>
        <tr style="background:#0F2A4A;color:#fff;"><th style="text-align:left;padding:8px;">Deductions</th><th style="text-align:right;padding:8px;">Amount</th></tr>
        <tr><td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">Absence Deduction</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ \App\Support\Money::pkr((int) $payslip->absence_deduction_paisa) }}</td></tr>
        <tr><td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">Salary Advance</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ \App\Support\Money::pkr((int) $payslip->advance_deduction_paisa) }}</td></tr>
        <tr><td style="padding:6px 8px;border-bottom:1px solid #e2e8f0;">Other Deductions</td><td style="text-align:right;padding:6px 8px;border-bottom:1px solid #e2e8f0;">{{ \App\Support\Money::pkr((int) $payslip->manual_deduction_paisa) }}</td></tr>
        <tr><td style="padding:6px 8px;font-weight:bold;">Total Deductions</td><td style="text-align:right;padding:6px 8px;font-weight:bold;">{{ \App\Support\Money::pkr((int) $payslip->total_deductions_paisa) }}</td></tr>
    </table>
    <div style="margin-top:16px;background:#f0fdfa;border:1px solid #99f6e4;padding:12px;display:flex;justify-content:space-between;">
        <span style="font-weight:bold;">NET PAY</span><span style="font-size:18px;font-weight:bold;color:#0D9488;">{{ $payslip->netLabel() }}</span>
    </div>
    <p style="margin-top:16px;font-size:11px;color:#64748b;">This is a computer-generated salary slip. Doctor commission is calculated only on collected billing; approved leave is not deducted.</p>
</div>

<script>window.addEventListener('afterprint', function () { /* stay on this page after printing */ });</script>
</body></html>
