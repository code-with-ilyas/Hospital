<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Phase 5B — HR/Payroll + General Inventory.
 *
 * Money / stock safety at the database level where possible:
 *  - every salary / cost amount is integer paisa;
 *  - employee number and CNIC are unique; one attendance row per
 *    employee per day (unique); one payroll per year+month (unique);
 *    one payslip per employee per payroll (unique);
 *  - stock balances are unique per item+store and every stock change is
 *    written as a movement row inside the same transaction (the service
 *    locks the balance row, so stock can never go negative);
 *  - PO / GRN / issue numbers are unique.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Doctor commission % (Phase 5B, Faisla #2: per-doctor %, collected only).
        // Guarded so a partial run of this migration can be re-run safely.
        if (Schema::hasTable('doctors') && ! Schema::hasColumn('doctors', 'commission_percent')) {
            Schema::table('doctors', function (Blueprint $table) {
                $table->decimal('commission_percent', 5, 2)->default(0)->after('consultation_fee');
            });
        }

        $this->createTableIfMissing('hr_shifts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->time('start_time')->nullable();
            $table->time('end_time')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->createTableIfMissing('hr_employees', function (Blueprint $table) {
            $table->id();
            $table->string('employee_number', 20)->unique(); // EMP-000001
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('cnic', 15)->nullable()->unique();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('department_text', 80)->nullable(); // non-clinical departments (Accounts, HR…)
            $table->string('designation', 80);
            $table->date('joining_date');
            $table->foreignId('shift_id')->nullable()->constrained('hr_shifts')->nullOnDelete();
            $table->unsignedBigInteger('basic_salary_paisa')->default(0);
            $table->unsignedBigInteger('house_allowance_paisa')->default(0);
            $table->unsignedBigInteger('medical_allowance_paisa')->default(0);
            $table->unsignedBigInteger('transport_allowance_paisa')->default(0);
            $table->unsignedBigInteger('other_allowance_paisa')->default(0);
            // Bank details: shown only to hr.salary_view (HR / Admin).
            $table->string('bank_name', 80)->nullable();
            $table->string('bank_account_title', 120)->nullable();
            $table->string('bank_account_number', 60)->nullable();
            $table->string('bank_iban', 40)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->unsignedInteger('casual_leave_days')->default(10);
            $table->unsignedInteger('sick_leave_days')->default(8);
            $table->unsignedInteger('annual_leave_days')->default(14);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('is_active');
        });

        $this->createTableIfMissing('hr_attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->date('date');
            $table->string('status', 20); // present|absent|late|half_day|on_leave
            $table->time('in_time')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('marked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
            $table->index(['date', 'status']);
        });

        $this->createTableIfMissing('hr_leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->string('leave_type', 20); // casual|sick|annual
            $table->date('from_date');
            $table->date('to_date');
            $table->unsignedInteger('days');
            $table->text('reason');
            $table->string('status', 20)->default('pending'); // pending|approved|rejected|cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
        });

        $this->createTableIfMissing('hr_payrolls', function (Blueprint $table) {
            $table->id();
            $table->unsignedInteger('year');
            $table->unsignedInteger('month');
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 20)->default('draft'); // draft|finalized
            $table->unsignedBigInteger('total_gross_paisa')->default(0);
            $table->unsignedBigInteger('total_deductions_paisa')->default(0);
            $table->unsignedBigInteger('total_net_paisa')->default(0);
            $table->foreignId('finalized_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('finalized_at')->nullable();
            $table->foreignId('unlocked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('unlocked_at')->nullable();
            $table->text('unlock_reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        $this->createTableIfMissing('hr_payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('hr_payrolls')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->unsignedBigInteger('basic_paisa')->default(0);
            $table->unsignedBigInteger('allowances_paisa')->default(0);
            $table->unsignedBigInteger('commission_paisa')->default(0);
            $table->unsignedBigInteger('commission_base_paisa')->default(0); // collected base the % was applied to
            $table->unsignedBigInteger('overtime_paisa')->default(0);
            $table->unsignedBigInteger('additions_paisa')->default(0);
            $table->unsignedBigInteger('gross_paisa')->default(0);
            $table->unsignedBigInteger('absence_deduction_paisa')->default(0);
            $table->unsignedBigInteger('advance_deduction_paisa')->default(0);
            $table->unsignedBigInteger('manual_deduction_paisa')->default(0);
            $table->unsignedBigInteger('total_deductions_paisa')->default(0);
            $table->unsignedBigInteger('net_paisa')->default(0);
            $table->unsignedInteger('working_days')->default(0);
            $table->unsignedInteger('present_days')->default(0);
            $table->unsignedInteger('absent_days')->default(0);
            $table->unsignedInteger('late_days')->default(0);
            $table->unsignedInteger('half_days')->default(0);
            $table->unsignedInteger('leave_days')->default(0);
            $table->dateTime('paid_at')->nullable();
            $table->string('paid_method', 20)->nullable();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('billing_expense_id')->nullable()->constrained('billing_expenses')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['payroll_id', 'employee_id']);
        });

        $this->createTableIfMissing('hr_payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_id')->constrained('hr_payrolls')->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->string('type', 20); // overtime|addition|deduction
            $table->unsignedBigInteger('amount_paisa');
            $table->string('description');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['payroll_id', 'employee_id']);
        });

        $this->createTableIfMissing('hr_salary_advances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('hr_employees')->cascadeOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->unsignedBigInteger('deducted_amount_paisa')->default(0);
            $table->date('advance_date');
            $table->unsignedInteger('deduct_year');
            $table->unsignedInteger('deduct_month');
            $table->string('status', 20)->default('pending'); // pending|deducted|cancelled
            $table->foreignId('deducted_payslip_id')->nullable()->constrained('hr_payslips')->nullOnDelete();
            $table->foreignId('billing_expense_id')->nullable()->constrained('billing_expenses')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['employee_id', 'status']);
            $table->index(['deduct_year', 'deduct_month', 'status']);
        });

        // ---------------- General Inventory (separate from Pharmacy) ----------------

        $this->createTableIfMissing('inv_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->text('address')->nullable();
            $table->string('ntn', 30)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->createTableIfMissing('inv_stores', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('code', 20)->nullable()->unique();
            $table->string('location')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->createTableIfMissing('inv_items', function (Blueprint $table) {
            $table->id();
            $table->string('code', 40)->unique();
            $table->string('name');
            $table->string('category', 80)->default('General');
            $table->string('unit', 30)->default('pcs');
            $table->unsignedInteger('reorder_level')->default(0);
            $table->unsignedBigInteger('avg_cost_paisa')->default(0); // weighted average, recomputed on GRN
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $this->createTableIfMissing('inv_stock_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('inv_stores')->cascadeOnDelete();
            $table->integer('quantity')->default(0);
            $table->timestamps();
            $table->unique(['item_id', 'store_id']);
        });

        $this->createTableIfMissing('inv_purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('po_number', 20)->unique(); // PO-000001
            $table->foreignId('supplier_id')->constrained('inv_suppliers')->cascadeOnDelete();
            $table->string('status', 25)->default('draft'); // draft|pending|approved|partially_received|received|cancelled
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->unsignedBigInteger('total_paisa')->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('submitted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('submitted_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('approved_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        $this->createTableIfMissing('inv_purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('inv_purchase_orders')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('rate_paisa')->default(0);
            $table->unsignedBigInteger('amount_paisa')->default(0);
            $table->unsignedInteger('received_quantity')->default(0);
            $table->timestamps();
        });

        $this->createTableIfMissing('inv_goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('grn_number', 20)->unique(); // GRN-000001
            $table->foreignId('purchase_order_id')->constrained('inv_purchase_orders')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('inv_stores')->cascadeOnDelete();
            $table->date('received_date');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('vendor_bill_number')->nullable();
            $table->unsignedBigInteger('vendor_bill_amount_paisa')->nullable();
            $table->foreignId('billing_expense_id')->nullable()->constrained('billing_expenses')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $this->createTableIfMissing('inv_goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('goods_receipt_id')->constrained('inv_goods_receipts')->cascadeOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained('inv_purchase_order_items')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('rate_paisa')->default(0);
            $table->timestamps();
        });

        $this->createTableIfMissing('inv_stock_issues', function (Blueprint $table) {
            $table->id();
            $table->string('issue_number', 20)->unique(); // ISS-000001
            $table->foreignId('store_id')->constrained('inv_stores')->cascadeOnDelete();
            $table->string('issued_to_type', 20)->default('department'); // department|ward|ot|er|other
            $table->string('issued_to_name');
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->date('issue_date');
            $table->string('status', 25)->default('issued'); // issued|partially_returned|returned
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        $this->createTableIfMissing('inv_stock_issue_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_issue_id')->constrained('inv_stock_issues')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('returned_quantity')->default(0);
            $table->unsignedBigInteger('unit_cost_paisa')->default(0); // weighted avg at issue time
            $table->timestamps();
        });

        $this->createTableIfMissing('inv_stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('inv_items')->cascadeOnDelete();
            $table->foreignId('store_id')->constrained('inv_stores')->cascadeOnDelete();
            $table->string('type', 25); // opening|receipt|issue|return|adjustment
            $table->integer('quantity'); // signed: + in, − out
            $table->unsignedBigInteger('unit_cost_paisa')->default(0);
            $table->integer('balance_after')->default(0);
            $table->string('reference_type', 60)->nullable();
            $table->unsignedBigInteger('reference_id')->nullable();
            $table->string('reference_label')->nullable();
            $table->string('issued_to')->nullable();
            $table->text('reason')->nullable();
            $table->foreignId('moved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('movement_date');
            $table->timestamps();
            $table->index(['item_id', 'store_id']);
            $table->index('movement_date');
        });

        // Default stores + shifts (idempotent; also editable in the UI).
        $now = now();
        foreach ([['Main Store', 'MAIN'], ['Ward Store', 'WARD'], ['OT Store', 'OT'], ['ER Store', 'ER']] as [$name, $code]) {
            DB::table('inv_stores')->updateOrInsert(['name' => $name], ['code' => $code, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }
        foreach ([['Morning', '08:00:00', '16:00:00'], ['Evening', '16:00:00', '00:00:00'], ['Night', '00:00:00', '08:00:00'], ['General', '09:00:00', '17:00:00']] as [$name, $start, $end]) {
            DB::table('hr_shifts')->updateOrInsert(['name' => $name], ['start_time' => $start, 'end_time' => $end, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        $this->syncPhase5bPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('inv_stock_movements');
        Schema::dropIfExists('inv_stock_issue_items');
        Schema::dropIfExists('inv_stock_issues');
        Schema::dropIfExists('inv_goods_receipt_items');
        Schema::dropIfExists('inv_goods_receipts');
        Schema::dropIfExists('inv_purchase_order_items');
        Schema::dropIfExists('inv_purchase_orders');
        Schema::dropIfExists('inv_stock_balances');
        Schema::dropIfExists('inv_items');
        Schema::dropIfExists('inv_stores');
        Schema::dropIfExists('inv_suppliers');
        Schema::dropIfExists('hr_salary_advances');
        Schema::dropIfExists('hr_payroll_adjustments');
        Schema::dropIfExists('hr_payslips');
        Schema::dropIfExists('hr_payrolls');
        Schema::dropIfExists('hr_leave_requests');
        Schema::dropIfExists('hr_attendances');
        Schema::dropIfExists('hr_employees');
        Schema::dropIfExists('hr_shifts');
        if (Schema::hasTable('doctors') && Schema::hasColumn('doctors', 'commission_percent')) {
            Schema::table('doctors', fn (Blueprint $table) => $table->dropColumn('commission_percent'));
        }
    }

    /**
     * Create a table only when it is missing, so this migration can be
     * re-run safely after a partial failure (MySQL DDL is not
     * transactional — a mid-migration error leaves earlier tables behind,
     * and a plain re-run would otherwise die with "table already exists").
     */
    private function createTableIfMissing(string $table, callable $callback): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $callback);
        }
    }

    /** Give the new 5B permissions to the existing roles on live installs. */
    private function syncPhase5bPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $newPermissions = [
            'hr.attendance', 'hr.leave_approve', 'hr.payroll', 'hr.payroll_finalize',
            'hr.payroll_unlock', 'hr.payroll_pay', 'hr.salary_view', 'hr.advance',
            'inventory.approve', 'inventory.receive', 'inventory.issue', 'inventory.adjust',
        ];

        foreach ($newPermissions as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $grants = [
            'Super Admin' => $newPermissions,
            // Hospital Administrator = Admin: full HR + inventory incl. unlock.
            'Hospital Administrator' => array_merge($newPermissions, ['hr.create', 'hr.update', 'hr.delete', 'inventory.create', 'inventory.update', 'inventory.delete']),
            // HR Manager runs HR end-to-end except Admin-only unlock.
            'HR Manager' => ['hr.attendance', 'hr.leave_approve', 'hr.payroll', 'hr.payroll_finalize', 'hr.payroll_pay', 'hr.salary_view', 'hr.advance'],
            'Inventory Manager' => ['inventory.approve', 'inventory.receive', 'inventory.issue', 'inventory.adjust'],
            // Ward / OT managers can see general stock (issues are recorded by store staff).
            'Ward Manager' => ['inventory.view'],
            'Operation Theatre Manager' => ['inventory.view'],
        ];

        foreach ($grants as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo($permissions);
        }

        // Salary/bank visibility and payroll unlock stay HR/Admin-only even if
        // an older install granted broad hr.* patterns by hand.
        foreach (['Nurse', 'Receptionist', 'Doctor', 'Consultant', 'Cashier', 'Pharmacist'] as $roleName) {
            $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->revokePermissionTo(['hr.salary_view', 'hr.payroll', 'hr.payroll_finalize', 'hr.payroll_unlock', 'hr.payroll_pay', 'inventory.approve']);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
