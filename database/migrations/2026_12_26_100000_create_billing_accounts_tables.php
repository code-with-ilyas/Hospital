<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 5A — Billing + Accounts.
 *
 * Money rules enforced at the database level where possible:
 *  - every amount is integer paisa (never float);
 *  - a source charge can be created once (billing_charges.source_key unique)
 *    and attaches to exactly one invoice at a time (invoice_id);
 *  - one open invoice per encounter (billing_invoices.encounter_key unique);
 *  - receipt / refund / expense numbers and payment idempotency keys are
 *    unique, so a double submit can never record money twice;
 *  - one day closing per cashier per date (unique) — the lock for backdated
 *    cash entries.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createTableIfMissing('billing_services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 40)->nullable()->unique();
            $table->string('category', 80)->default('General');
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->createTableIfMissing('billing_invoices', function (Blueprint $table) {
            $table->id();
            $table->string('invoice_number', 20)->unique(); // INV-000001
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('opd_visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            // One open invoice per encounter: admission:{id} / opd:{id} /
            // general:{patient_id}:{date}. Voiding / paying frees the key by
            // suffixing it, so a supplementary invoice can be issued later
            // without ever editing a paid invoice.
            $table->string('encounter_key', 80)->nullable()->unique();
            $table->date('invoice_date');
            $table->unsignedBigInteger('subtotal_paisa')->default(0);
            $table->unsignedBigInteger('discount_paisa')->default(0);
            $table->decimal('discount_percent', 5, 2)->nullable();
            $table->string('discount_status', 20)->default('none'); // none|direct|pending|approved|rejected
            $table->text('discount_reason')->nullable();
            $table->foreignId('discount_requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('discount_approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('discount_approved_at')->nullable();
            $table->decimal('tax_percent', 5, 2)->default(0); // snapshot of Settings tax %
            $table->unsignedBigInteger('tax_paisa')->default(0);
            $table->unsignedBigInteger('total_paisa')->default(0);
            $table->unsignedBigInteger('paid_paisa')->default(0); // payments + advance applications (gross)
            $table->unsignedBigInteger('refunded_paisa')->default(0);
            $table->string('status', 20)->default('unpaid'); // unpaid|partial|paid|void
            $table->text('void_reason')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('voided_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'status']);
            $table->index(['invoice_date', 'status']);
            $table->index('admission_id');
        });

        $this->createTableIfMissing('billing_charges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('opd_visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('billing_service_id')->nullable()->constrained()->nullOnDelete();
            // opd|ipd_bed|ipd_visit|pharmacy|lab|radiology|ot|manual|service
            $table->string('source', 20);
            $table->string('source_type', 80)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            // Unique per source record (e.g. lab_item:42) — a charge can be
            // created once and therefore invoiced once. Manual lines keep it
            // null (multiple nulls are allowed by the unique index).
            $table->string('source_key', 120)->nullable()->unique();
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('unit_price_paisa')->default(0); // price snapshot
            $table->unsignedBigInteger('amount_paisa')->default(0);
            $table->date('charge_date');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['patient_id', 'billing_invoice_id']);
            $table->index(['source', 'source_id']);
        });

        $this->createTableIfMissing('billing_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_invoice_id')->constrained()->cascadeOnDelete();
            $table->string('receipt_number', 20)->unique(); // RCV-000001
            $table->unsignedBigInteger('amount_paisa');
            $table->string('method', 20); // cash|card|bank|online|insurance
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('received_at');
            $table->date('payment_date');
            $table->string('reference')->nullable();
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['payment_date', 'method']);
            $table->index(['received_by', 'payment_date']);
        });

        $this->createTableIfMissing('billing_advances', function (Blueprint $table) {
            $table->id();
            $table->string('advance_number', 20)->unique(); // ADV-000001
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->unsignedBigInteger('applied_paisa')->default(0);
            $table->string('method', 20)->default('cash');
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('received_at');
            $table->date('payment_date');
            $table->string('reference')->nullable();
            $table->string('source', 20)->default('manual'); // manual|ipd_deposit
            $table->string('source_key', 120)->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['patient_id', 'admission_id']);
        });

        $this->createTableIfMissing('billing_advance_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_advance_id')->constrained()->cascadeOnDelete();
            $table->foreignId('billing_invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->foreignId('applied_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('applied_at');
            $table->timestamps();

            $table->unique(['billing_advance_id', 'billing_invoice_id'], 'baa_advance_invoice_unique');
        });

        // Self-heal: an earlier failed run (MySQL 1059, identifier too long)
        // created this table WITHOUT its unique index. Add it if missing so a
        // plain `php artisan migrate` repairs the partial state — no manual
        // SQL needed on the user's machine.
        $advanceApplicationIndexes = collect(Schema::getIndexes('billing_advance_applications'))->pluck('name')->all();
        if (! in_array('baa_advance_invoice_unique', $advanceApplicationIndexes, true)) {
            Schema::table('billing_advance_applications', function (Blueprint $table) {
                $table->unique(['billing_advance_id', 'billing_invoice_id'], 'baa_advance_invoice_unique');
            });
        }

        $this->createTableIfMissing('billing_refunds', function (Blueprint $table) {
            $table->id();
            $table->string('refund_number', 20)->unique(); // REF-000001
            $table->foreignId('billing_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('billing_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->string('method', 20)->default('cash');
            $table->text('reason');
            $table->foreignId('refunded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('refunded_at');
            $table->date('payment_date');
            $table->string('idempotency_key', 80)->nullable()->unique();
            $table->timestamps();

            $table->index(['payment_date', 'method']);
        });

        $this->createTableIfMissing('billing_discount_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('billing_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('requested_percent', 5, 2);
            $table->unsignedBigInteger('requested_paisa')->default(0);
            $table->text('reason');
            $table->string('status', 20)->default('pending'); // pending|approved|rejected
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('decided_at')->nullable();
            $table->text('decision_reason')->nullable();
            $table->timestamps();

            $table->index(['billing_invoice_id', 'status']);
        });

        $this->createTableIfMissing('billing_expenses', function (Blueprint $table) {
            $table->id();
            $table->string('expense_number', 20)->unique(); // EXP-000001
            $table->string('category', 80);
            $table->string('description');
            $table->unsignedBigInteger('amount_paisa');
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('expense_date');
            $table->string('method', 20)->default('cash'); // cash|card|bank|online
            $table->string('receipt_path')->nullable(); // private disk only
            $table->string('receipt_name')->nullable();
            $table->string('reference')->nullable();
            $table->timestamps();

            $table->index(['expense_date', 'method']);
            $table->index(['paid_by', 'expense_date']);
        });

        $this->createTableIfMissing('billing_opening_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->date('balance_date');
            $table->unsignedBigInteger('opening_paisa')->default(0);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['cashier_id', 'balance_date']);
        });

        $this->createTableIfMissing('billing_day_closings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cashier_id')->constrained('users')->cascadeOnDelete();
            $table->date('closing_date');
            $table->unsignedBigInteger('opening_paisa')->default(0);
            $table->unsignedBigInteger('cash_receipts_paisa')->default(0); // cash payments + cash advances
            $table->unsignedBigInteger('cash_refunds_paisa')->default(0);
            $table->unsignedBigInteger('cash_expenses_paisa')->default(0);
            $table->bigInteger('expected_paisa')->default(0);
            $table->unsignedBigInteger('counted_paisa')->default(0);
            $table->bigInteger('difference_paisa')->default(0); // counted - expected
            $table->text('difference_reason')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('closed_at');
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['cashier_id', 'closing_date']);
        });

        // OT surgeries gain a price so completed surgeries can be charged
        // (existing rows keep 0 and fall back to a same-named service).
        if (Schema::hasTable('surgeries') && ! Schema::hasColumn('surgeries', 'price_paisa')) {
            Schema::table('surgeries', function (Blueprint $table) {
                $table->unsignedBigInteger('price_paisa')->default(0);
            });
        }

        $this->syncPhase5aPermissions();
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

    /**
     * Phase 5A permissions: billing.collect (cashier / accountant / admin /
     * reception desk), billing.manage (accountant + admin: invoices,
     * expenses, closings, services), billing.discount_approve + billing.void
     * (admin only), billing.refund (accountant + admin). Doctors get
     * billing.view so they can see their own patients' billing status —
     * the controller scopes them to their own patients. Grants run on
     * migrate so existing installs get working sidebar links without
     * re-seeding (Phase 3/4 pattern).
     */
    private function syncPhase5aPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $newPermissions = [
            'billing.collect', 'billing.manage', 'billing.discount_approve',
            'billing.void', 'billing.refund',
        ];

        $referencedPermissions = [
            ...$newPermissions,
            'billing.view', 'billing.create', 'billing.update', 'billing.delete',
            'patients.view', 'reports.view', 'notifications.view', 'notifications.update',
        ];
        foreach ($referencedPermissions as $name) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $grants = [
            'Super Admin' => $newPermissions,
            // Hospital Administrator is the "Admin" who approves discounts
            // above the cashier limit and voids invoices.
            'Hospital Administrator' => $newPermissions,
            'Accountant' => ['billing.view', 'billing.create', 'billing.update', 'billing.collect', 'billing.manage', 'billing.refund'],
            'Cashier' => ['billing.view', 'billing.create', 'billing.update', 'billing.collect'],
            // Front desk generates invoices and collects at the OPD counter.
            'Receptionist' => ['billing.view', 'billing.create', 'billing.update', 'billing.collect'],
            // Doctors see only their own patients' billing status (scoped
            // in BillingController) — never collect / discount / refund.
            'Doctor' => ['billing.view'],
            'Consultant' => ['billing.view'],
            'Medical Director' => ['billing.view'],
        ];

        foreach ($grants as $roleName => $permissions) {
            $role = \Spatie\Permission\Models\Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo($permissions);
        }

        // Safety: discount approval and void are admin-only — a cashier or
        // accountant must never hold them, even if an older install granted
        // billing.* wholesale.
        foreach (['Cashier', 'Accountant', 'Receptionist', 'Doctor', 'Consultant'] as $roleName) {
            $role = \Spatie\Permission\Models\Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->revokePermissionTo(['billing.discount_approve', 'billing.void']);
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasTable('surgeries') && Schema::hasColumn('surgeries', 'price_paisa')) {
            Schema::table('surgeries', fn (Blueprint $t) => $t->dropColumn('price_paisa'));
        }
        Schema::dropIfExists('billing_day_closings');
        Schema::dropIfExists('billing_opening_balances');
        Schema::dropIfExists('billing_expenses');
        Schema::dropIfExists('billing_discount_requests');
        Schema::dropIfExists('billing_refunds');
        Schema::dropIfExists('billing_advance_applications');
        Schema::dropIfExists('billing_advances');
        Schema::dropIfExists('billing_payments');
        Schema::dropIfExists('billing_charges');
        Schema::dropIfExists('billing_invoices');
        Schema::dropIfExists('billing_services');
    }
};
