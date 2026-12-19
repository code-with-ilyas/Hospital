<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ---------- Pharmacy (Phase 4A) — stock kept separate from general
        // inventory (approved decision #1): medicines have batch/expiry/FEFO
        // rules that general items do not. Money is integer paisa.
        Schema::create('medicines', function (Blueprint $table) {
            $table->id();
            $table->string('name'); // brand name, e.g. Panadol
            $table->string('generic_name')->nullable(); // e.g. Paracetamol
            $table->string('form', 50)->nullable(); // Tablet | Syrup | Injection | Capsule …
            $table->string('strength', 50)->nullable(); // 500mg, 10ml …
            $table->string('unit', 30)->default('tablet'); // tablet | vial | bottle | sachet …
            $table->string('category', 80)->nullable();
            $table->unsignedInteger('sale_price_paisa')->default(0);
            $table->unsignedInteger('reorder_level')->default(0);
            // Allergy group tag (e.g. penicillin, sulfa, nsaid) — the dispense
            // allergy check matches the patient's allergy text against this.
            $table->string('allergy_group', 50)->nullable()->index();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
            $table->index(['is_active', 'name']);
        });

        Schema::create('medicine_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_id')->constrained()->cascadeOnDelete();
            $table->string('batch_number', 80);
            $table->date('expiry_date')->index();
            $table->unsignedInteger('quantity')->default(0);
            $table->unsignedInteger('initial_quantity')->default(0);
            $table->unsignedInteger('purchase_price_paisa')->default(0);
            $table->string('supplier')->nullable();
            $table->date('received_at')->nullable();
            // active | returned | destroyed — "expired" is computed from
            // expiry_date so a batch becomes blocked automatically.
            $table->string('status', 20)->default('active')->index();
            $table->timestamps();
            $table->unique(['medicine_id', 'batch_number']);
            $table->index(['medicine_id', 'expiry_date']);
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('medicine_batch_id')->constrained()->cascadeOnDelete();
            $table->string('type', 30); // increase | decrease | damage | return | destroy
            $table->integer('quantity_change'); // signed
            $table->unsignedInteger('quantity_after')->default(0);
            $table->text('reason');
            $table->foreignId('adjusted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('pharmacy_bills', function (Blueprint $table) {
            $table->id();
            $table->string('bill_number', 20)->unique(); // PHB-000001
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->string('walk_in_name')->nullable();
            $table->string('source_type', 30)->default('walk_in'); // opd_prescription | ipd_order | walk_in
            $table->unsignedInteger('total_paisa')->default(0);
            // unpaid — full billing arrives in Phase 5; the amount is recorded now.
            $table->string('status', 20)->default('unpaid')->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('dispensations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_bill_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source_type', 30)->default('walk_in'); // opd_prescription | ipd_order | walk_in
            $table->foreignId('prescription_item_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('doctor_order_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('medicine_id')->constrained()->cascadeOnDelete();
            $table->foreignId('medicine_batch_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('unit_price_paisa')->default(0);
            $table->unsignedInteger('total_paisa')->default(0);
            $table->foreignId('dispensed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('dispensed_at');
            $table->boolean('allergy_warning')->default(false);
            $table->text('allergy_override_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'dispensed_at']);
            $table->index(['medicine_id', 'dispensed_at']);
        });

        Schema::create('pharmacy_bill_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pharmacy_bill_id')->constrained()->cascadeOnDelete();
            $table->foreignId('dispensation_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('medicine_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedInteger('unit_price_paisa')->default(0);
            $table->unsignedInteger('total_paisa')->default(0);
            $table->timestamps();
        });

        // Link existing OPD prescription rows + IPD doctor orders to the
        // pharmacy catalog and track partial dispensing on the source row.
        if (Schema::hasTable('prescription_items') && ! Schema::hasColumn('prescription_items', 'medicine_id')) {
            Schema::table('prescription_items', function (Blueprint $table) {
                $table->foreignId('medicine_id')->nullable()->constrained()->nullOnDelete();
                $table->unsignedInteger('quantity')->nullable(); // prescribed qty (null = computed from frequency × days)
                $table->unsignedInteger('dispensed_quantity')->default(0);
                $table->string('dispense_status', 20)->default('pending')->index(); // pending | partial | dispensed
            });
        }
        if (Schema::hasTable('doctor_orders') && ! Schema::hasColumn('doctor_orders', 'medicine_id')) {
            Schema::table('doctor_orders', function (Blueprint $table) {
                $table->foreignId('medicine_id')->nullable()->constrained()->nullOnDelete();
                $table->unsignedInteger('quantity')->nullable(); // null = number of MAR doses
                $table->unsignedInteger('dispensed_quantity')->default(0);
                $table->string('dispense_status', 20)->default('pending')->index();
            });
        }

        // ---------- Laboratory (Phase 4A) ----------
        Schema::create('lab_tests', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 30)->unique();
            $table->string('category', 80)->nullable();
            $table->string('sample_type', 50)->nullable(); // Blood | Urine | Sputum …
            $table->unsignedInteger('price_paisa')->default(0);
            $table->unsignedSmallInteger('turnaround_hours')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('lab_test_parameters', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_test_id')->constrained()->cascadeOnDelete();
            $table->string('name'); // e.g. Haemoglobin (Hb)
            $table->string('unit', 40)->nullable(); // g/dL, ×10⁹/L …
            $table->boolean('is_numeric')->default(true);
            $table->decimal('critical_low', 12, 3)->nullable();
            $table->decimal('critical_high', 12, 3)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('lab_reference_ranges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_test_parameter_id')->constrained()->cascadeOnDelete();
            $table->string('gender', 10)->default('any'); // male | female | any
            $table->unsignedSmallInteger('age_from')->nullable();
            $table->unsignedSmallInteger('age_to')->nullable();
            $table->decimal('min_value', 12, 3)->nullable();
            $table->decimal('max_value', 12, 3)->nullable();
            $table->string('unit', 40)->nullable();
            $table->timestamps();
        });

        Schema::create('lab_orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_number', 20)->unique(); // LAB-000001
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('source', 20)->default('direct'); // opd | ipd | direct
            $table->foreignId('opd_visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->string('priority', 20)->default('routine')->index(); // routine | urgent
            // ordered | sample_collected | processing | result_entered | verified | cancelled
            $table->string('status', 25)->default('ordered')->index();
            $table->dateTime('ordered_at');
            $table->unsignedInteger('total_paisa')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['patient_id', 'ordered_at']);
            $table->index(['status', 'priority']);
        });

        Schema::create('lab_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lab_test_id')->constrained()->cascadeOnDelete();
            // ordered | sample_collected | processing | result_entered | sent_back | verified
            $table->string('status', 25)->default('ordered')->index();
            $table->string('sample_id', 40)->nullable()->unique();
            $table->dateTime('sample_collected_at')->nullable();
            $table->foreignId('sample_collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('result_entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('result_entered_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->text('sent_back_reason')->nullable();
            $table->boolean('has_critical')->default(false)->index();
            $table->unsignedInteger('price_paisa')->default(0); // snapshot at order time
            $table->timestamps();
            $table->index(['status', 'verified_at']);
        });

        Schema::create('lab_results', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lab_order_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lab_test_parameter_id')->nullable()->constrained()->nullOnDelete();
            $table->string('parameter_name');
            $table->string('value')->nullable();
            $table->decimal('numeric_value', 12, 3)->nullable();
            $table->string('unit', 40)->nullable();
            $table->decimal('reference_min', 12, 3)->nullable();
            $table->decimal('reference_max', 12, 3)->nullable();
            // normal | high | low | critical_high | critical_low | abnormal | none
            $table->string('flag', 20)->default('none');
            $table->boolean('is_critical')->default(false);
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['lab_order_item_id', 'lab_test_parameter_id']);
        });

        // Link OPD lab requests to the lab order created from them.
        if (Schema::hasTable('opd_requests') && ! Schema::hasColumn('opd_requests', 'lab_order_id')) {
            Schema::table('opd_requests', function (Blueprint $table) {
                $table->foreignId('lab_order_id')->nullable()->constrained()->nullOnDelete();
            });
        }

        $this->syncPhase4aPermissions();
    }

    /**
     * Phase 4A adds pharmacy.dispense / pharmacy.adjust and lab.collect /
     * lab.results / lab.verify, plus the Pathologist role (approved decision
     * #2: only Pathologist / Lab Incharge verifies — the Laboratory
     * Technician collects and enters results but can NEVER verify).
     * Grants are applied on migrate so existing installs get working sidebar
     * links without re-seeding (Phase 3A/3B pattern).
     */
    private function syncPhase4aPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $newPermissions = [
            'pharmacy.dispense', 'pharmacy.adjust',
            'lab.collect', 'lab.results', 'lab.verify',
        ];
        // Create every permission referenced below first — on a fresh install
        // the seeder has not run yet when this migration executes.
        $referencedPermissions = [
            ...$newPermissions,
            'pharmacy.view', 'pharmacy.create', 'pharmacy.update', 'pharmacy.delete',
            'lab.view', 'lab.create', 'lab.update', 'lab.delete',
            'patients.view', 'reports.view', 'notifications.view', 'notifications.update',
            'ipd.view', 'orders.view',
        ];
        foreach ($referencedPermissions as $name) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        // The Pathologist (Lab Incharge) role — verify authority lives here.
        $pathologist = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Pathologist', 'guard_name' => 'web']);
        $pathologist->givePermissionTo([
            'lab.view', 'lab.create', 'lab.update', 'lab.delete',
            'lab.collect', 'lab.results', 'lab.verify',
            'patients.view', 'reports.view', 'notifications.view', 'notifications.update',
        ]);

        $grants = [
            // Pharmacist dispenses + manages stock (incl. adjustments).
            'Pharmacist' => ['pharmacy.view', 'pharmacy.create', 'pharmacy.update', 'pharmacy.delete', 'pharmacy.dispense', 'pharmacy.adjust', 'ipd.view', 'orders.view'],
            // Technician collects samples + enters results — NOT verify.
            'Laboratory Technician' => ['lab.view', 'lab.create', 'lab.update', 'lab.collect', 'lab.results'],
            // Doctors view pharmacy stock and order lab tests; verified
            // results reach them, unverified ones never do (query-level).
            'Doctor' => ['pharmacy.view', 'lab.create'],
            'Consultant' => ['pharmacy.view', 'lab.create'],
            'Medical Director' => ['pharmacy.view', 'lab.create'],
            'Super Admin' => $newPermissions,
        ];

        foreach ($grants as $roleName => $permissions) {
            $role = \Spatie\Permission\Models\Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo($permissions);
        }

        // Safety: a technician must never hold lab.verify, even if an older
        // install granted lab.* wholesale.
        $technician = \Spatie\Permission\Models\Role::where('name', 'Laboratory Technician')->where('guard_name', 'web')->first();
        $technician?->revokePermissionTo('lab.verify');

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        if (Schema::hasColumn('opd_requests', 'lab_order_id')) {
            Schema::table('opd_requests', fn (Blueprint $t) => $t->dropConstrainedForeignId('lab_order_id'));
        }
        Schema::dropIfExists('lab_results');
        Schema::dropIfExists('lab_order_items');
        Schema::dropIfExists('lab_orders');
        Schema::dropIfExists('lab_reference_ranges');
        Schema::dropIfExists('lab_test_parameters');
        Schema::dropIfExists('lab_tests');
        if (Schema::hasColumn('doctor_orders', 'medicine_id')) {
            Schema::table('doctor_orders', function (Blueprint $t) {
                $t->dropConstrainedForeignId('medicine_id');
                $t->dropColumn(['quantity', 'dispensed_quantity', 'dispense_status']);
            });
        }
        if (Schema::hasColumn('prescription_items', 'medicine_id')) {
            Schema::table('prescription_items', function (Blueprint $t) {
                $t->dropConstrainedForeignId('medicine_id');
                $t->dropColumn(['quantity', 'dispensed_quantity', 'dispense_status']);
            });
        }
        Schema::dropIfExists('pharmacy_bill_lines');
        Schema::dropIfExists('dispensations');
        Schema::dropIfExists('pharmacy_bills');
        Schema::dropIfExists('stock_adjustments');
        Schema::dropIfExists('medicine_batches');
        Schema::dropIfExists('medicines');
    }
};
