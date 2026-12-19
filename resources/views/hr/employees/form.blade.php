<x-app-layout>
    <x-slot name="header">
        <nav class="mb-2 flex items-center gap-1.5 text-xs font-medium text-slate-500 dark:text-slate-400">
            <a href="{{ route('dashboard') }}" class="hover:text-navy-900 dark:hover:text-white">Home</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <a href="{{ route('hr.index') }}" class="hover:text-navy-900 dark:hover:text-white">HR &amp; Staff</a> <x-icon name="chevron-right" class="h-3.5 w-3.5" />
            <span class="font-semibold text-tealmed-600">{{ $employee->exists ? 'Edit Employee' : 'Add Employee' }}</span>
        </nav>
        <p class="eyebrow">Phase 5B · HR</p>
        <h1 class="mt-1 font-display text-3xl font-semibold text-navy-900 dark:text-white">{{ $employee->exists ? 'Edit Employee' : 'Add Employee' }}</h1><div class="teal-rule !mt-3"></div>
    </x-slot>

    @if($errors->any())<div class="mb-4 rounded-2xl bg-red-50 px-4 py-3 text-sm font-medium text-red-800 ring-1 ring-red-100 dark:bg-red-950/40 dark:text-red-300">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ $employee->exists ? route('hr.employees.update', $employee) : route('hr.employees.store') }}" class="card p-6">
        @csrf
        @if($employee->exists) @method('PUT') @endif
        <div class="grid gap-5 sm:grid-cols-2">
            <div><label class="hms-label">Full Name *</label><input name="name" value="{{ old('name', $employee->name) }}" required class="hms-input"></div>
            <div><label class="hms-label">CNIC (35202-1234567-1)</label><input name="cnic" value="{{ old('cnic', $employee->cnic) }}" placeholder="35202-1234567-1" class="hms-input"></div>
            <div><label class="hms-label">Designation *</label><input name="designation" value="{{ old('designation', $employee->designation) }}" required placeholder="Staff Nurse, Cashier, Consultant…" class="hms-input"></div>
            <div><label class="hms-label">Joining Date *</label><input name="joining_date" type="date" value="{{ old('joining_date', $employee->joining_date?->toDateString()) }}" required class="hms-input"></div>
            <div><label class="hms-label">Department</label>
                <select name="department_id" class="hms-input"><option value="">— Select department —</option>
                    @foreach($departments as $dept)<option value="{{ $dept->id }}" @selected(old('department_id', $employee->department_id) == $dept->id)>{{ $dept->name }}</option>@endforeach
                </select>
            </div>
            <div><label class="hms-label">Department (if not listed)</label><input name="department_text" value="{{ old('department_text', $employee->department_text) }}" placeholder="Accounts, HR, Housekeeping…" class="hms-input"></div>
            <div><label class="hms-label">Shift</label>
                <select name="shift_id" class="hms-input"><option value="">— No shift —</option>
                    @foreach($shifts as $shift)<option value="{{ $shift->id }}" @selected(old('shift_id', $employee->shift_id) == $shift->id)>{{ $shift->label() }}</option>@endforeach
                </select>
            </div>
            <div><label class="hms-label">Linked Doctor (for commission)</label>
                <select name="doctor_id" class="hms-input"><option value="">— Not a doctor —</option>
                    @foreach($doctors as $doctor)<option value="{{ $doctor->id }}" @selected(old('doctor_id', $employee->doctor_id) == $doctor->id)>{{ $doctor->name }} ({{ rtrim(rtrim(number_format($doctor->commission_percent, 2), '0'), '.') }}% commission)</option>@endforeach
                </select>
            </div>
            <div><label class="hms-label">Linked Login User</label>
                <select name="user_id" class="hms-input"><option value="">— No login —</option>
                    @foreach($users as $u)<option value="{{ $u->id }}" @selected(old('user_id', $employee->user_id) == $u->id)>{{ $u->name }} · {{ $u->email }}</option>@endforeach
                </select>
            </div>
            <div><label class="hms-label">Phone</label><input name="phone" value="{{ old('phone', $employee->phone) }}" class="hms-input"></div>
            <div><label class="hms-label">Email</label><input name="email" type="email" value="{{ old('email', $employee->email) }}" class="hms-input"></div>
            <div class="sm:col-span-2"><label class="hms-label">Address</label><textarea name="address" rows="2" class="hms-input">{{ old('address', $employee->address) }}</textarea></div>
        </div>

        <h2 class="mt-8 font-bold text-slate-900 dark:text-white">Salary &amp; Allowances (PKR / month)</h2><div class="teal-rule !mt-2"></div>
        <div class="mt-4 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
            <div><label class="hms-label">Basic Salary *</label><input name="basic_salary" type="number" step="0.01" min="0" value="{{ old('basic_salary', $employee->exists ? \App\Support\Money::rupees((int) $employee->basic_salary_paisa) : '') }}" required class="hms-input"></div>
            <div><label class="hms-label">House Allowance</label><input name="house_allowance" type="number" step="0.01" min="0" value="{{ old('house_allowance', $employee->exists ? \App\Support\Money::rupees((int) $employee->house_allowance_paisa) : '0') }}" class="hms-input"></div>
            <div><label class="hms-label">Medical Allowance</label><input name="medical_allowance" type="number" step="0.01" min="0" value="{{ old('medical_allowance', $employee->exists ? \App\Support\Money::rupees((int) $employee->medical_allowance_paisa) : '0') }}" class="hms-input"></div>
            <div><label class="hms-label">Transport Allowance</label><input name="transport_allowance" type="number" step="0.01" min="0" value="{{ old('transport_allowance', $employee->exists ? \App\Support\Money::rupees((int) $employee->transport_allowance_paisa) : '0') }}" class="hms-input"></div>
            <div><label class="hms-label">Other Allowance</label><input name="other_allowance" type="number" step="0.01" min="0" value="{{ old('other_allowance', $employee->exists ? \App\Support\Money::rupees((int) $employee->other_allowance_paisa) : '0') }}" class="hms-input"></div>
        </div>

        <h2 class="mt-8 font-bold text-slate-900 dark:text-white">Yearly Leave Allowance (days)</h2><div class="teal-rule !mt-2"></div>
        <div class="mt-4 grid gap-5 sm:grid-cols-3">
            <div><label class="hms-label">Casual</label><input name="casual_leave_days" type="number" min="0" value="{{ old('casual_leave_days', $employee->casual_leave_days ?? 10) }}" class="hms-input"></div>
            <div><label class="hms-label">Sick</label><input name="sick_leave_days" type="number" min="0" value="{{ old('sick_leave_days', $employee->sick_leave_days ?? 8) }}" class="hms-input"></div>
            <div><label class="hms-label">Annual</label><input name="annual_leave_days" type="number" min="0" value="{{ old('annual_leave_days', $employee->annual_leave_days ?? 14) }}" class="hms-input"></div>
        </div>

        @if($canSeeSalary)
            <h2 class="mt-8 font-bold text-slate-900 dark:text-white">Bank Details <span class="text-xs font-medium text-slate-400">(visible to HR/Admin only)</span></h2><div class="teal-rule !mt-2"></div>
            <div class="mt-4 grid gap-5 sm:grid-cols-2">
                <div><label class="hms-label">Bank Name</label><input name="bank_name" value="{{ old('bank_name', $employee->bank_name) }}" class="hms-input"></div>
                <div><label class="hms-label">Account Title</label><input name="bank_account_title" value="{{ old('bank_account_title', $employee->bank_account_title) }}" class="hms-input"></div>
                <div><label class="hms-label">Account Number</label><input name="bank_account_number" value="{{ old('bank_account_number', $employee->bank_account_number) }}" class="hms-input"></div>
                <div><label class="hms-label">IBAN</label><input name="bank_iban" value="{{ old('bank_iban', $employee->bank_iban) }}" class="hms-input"></div>
            </div>
        @endif

        <label class="mt-6 flex items-center gap-2 text-sm font-medium"><input type="checkbox" name="is_active" value="1" @checked(old('is_active', $employee->is_active ?? true)) class="rounded border-slate-300 text-tealmed-600 focus:ring-tealmed-500"> Active employee</label>

        <div class="mt-6 flex flex-wrap gap-2">
            <button class="btn-teal"><x-icon name="check" class="h-4 w-4" /> {{ $employee->exists ? 'Update Employee' : 'Add Employee' }}</button>
            <a href="{{ route('hr.index') }}" class="btn-ghost">Cancel</a>
        </div>
    </form>
</x-app-layout>
