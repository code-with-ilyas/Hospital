<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wards', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            // general | private | icu | hdu | emergency | ot_recovery | paeds | other
            $table->string('type', 30)->default('general')->index();
            $table->string('floor', 50)->nullable();
            // Stored now, billed in Phase 5 (approved plan decision #1).
            $table->decimal('daily_charge', 12, 2)->default(0);
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true)->index();
            $table->timestamps();
        });

        Schema::create('beds', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ward_id')->constrained()->cascadeOnDelete();
            $table->string('bed_number', 30);
            // general | semi_private | private | icu | ventilator | paediatric | other
            $table->string('bed_type', 30)->default('general');
            // available | occupied | reserved | cleaning | maintenance
            $table->string('status', 20)->default('available')->index();
            // Optional per-bed override of the ward daily charge (Phase 5 billing).
            $table->decimal('daily_charge', 12, 2)->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['ward_id', 'bed_number']);
            $table->index(['ward_id', 'status']);
        });

        Schema::create('admissions', function (Blueprint $table) {
            $table->id();
            $table->string('admission_number', 20)->unique(); // ADM-000001
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained()->restrictOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ward_id')->constrained()->restrictOnDelete();
            $table->foreignId('bed_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('opd_visit_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('admitted_at');
            $table->string('admission_type', 20)->default('elective'); // elective | emergency | transfer_in
            $table->string('source', 20)->default('direct'); // opd | emergency | direct
            $table->text('diagnosis')->nullable();
            $table->text('reason')->nullable();
            $table->string('attendant_name')->nullable();
            $table->string('attendant_phone', 30)->nullable();
            $table->string('attendant_relation', 50)->nullable();
            $table->date('expected_discharge_at')->nullable();
            // Deposit is recorded only in Phase 3A; billing arrives in Phase 5.
            $table->decimal('deposit_amount', 12, 2)->default(0);
            $table->string('deposit_method', 30)->nullable(); // cash | card | bank
            // admitted | under_observation | under_treatment | discharge_planned
            // | discharged | transferred | deceased | absconded | cancelled
            $table->string('status', 25)->default('admitted')->index();
            // Double-allocation guards (same pattern as appointments.active_slot_key):
            // "bed:{id}" / "patient:{id}" while the admission is active, NULL after
            // discharge / transfer-out / cancel. UNIQUE makes double allocation and
            // a second active admission for the same patient impossible at DB level.
            $table->string('active_bed_key', 40)->nullable()->unique();
            $table->string('active_patient_key', 40)->nullable()->unique();
            $table->dateTime('discharged_at')->nullable();
            $table->text('discharge_summary')->nullable();
            $table->string('discharge_condition', 30)->nullable(); // stable | improved | referred | critical | deceased
            $table->date('follow_up_date')->nullable();
            $table->foreignId('discharged_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['patient_id', 'status']);
            $table->index(['bed_id', 'status']);
            $table->index(['doctor_id', 'status']);
            $table->index(['admitted_at', 'status']);
        });

        Schema::create('bed_transfers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('from_bed_id')->nullable()->constrained('beds')->nullOnDelete();
            $table->foreignId('to_bed_id')->nullable()->constrained('beds')->nullOnDelete();
            $table->foreignId('from_ward_id')->nullable()->constrained('wards')->nullOnDelete();
            $table->foreignId('to_ward_id')->nullable()->constrained('wards')->nullOnDelete();
            $table->dateTime('transferred_at');
            $table->foreignId('transferred_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('reason')->nullable();
            $table->timestamps();
            $table->index(['admission_id', 'transferred_at']);
        });

        $this->syncIpdPermissions();
    }

    /**
     * Phase 3A adds ipd.transfer + ipd.discharge and widens a few existing
     * roles (bed-board visibility for staff who admit). Existing installs
     * must get these on migrate — without re-seeding — so the new sidebar
     * links work for users created before Phase 3A (Jalil links lesson).
     * Fresh installs get the same result from RolePermissionSeeder.
     */
    private function syncIpdPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        foreach (['ipd.transfer', 'ipd.discharge'] as $name) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $grants = [
            // Doctors admit (incl. from OPD), transfer and discharge their
            // own patients (controller enforces discharge ownership).
            'Doctor' => ['ipd.create', 'ipd.update', 'ipd.transfer', 'ipd.discharge', 'wards.view'],
            'Consultant' => ['ipd.create', 'ipd.update', 'ipd.transfer', 'ipd.discharge', 'wards.view'],
            'Medical Director' => ['ipd.create', 'ipd.update', 'ipd.transfer', 'ipd.discharge', 'wards.view'],
            'Hospital Administrator' => ['ipd.transfer', 'ipd.discharge'],
            'Super Admin' => ['ipd.transfer', 'ipd.discharge'],
            // Reception / ward staff admit + transfer, but never discharge.
            'Receptionist' => ['ipd.update', 'ipd.transfer', 'wards.view'],
            'Ward Manager' => ['ipd.create', 'ipd.transfer'],
            // Nurses see the bed board; discharge stays doctor/admin only.
            'Nurse' => ['wards.view'],
        ];

        foreach ($grants as $roleName => $permissions) {
            $role = \Spatie\Permission\Models\Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo($permissions);
        }

        // Ward delete is admin-only: make sure Ward Manager never carries it.
        \Spatie\Permission\Models\Role::where('name', 'Ward Manager')->where('guard_name', 'web')
            ->first()?->revokePermissionTo('wards.delete');

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('bed_transfers');
        Schema::dropIfExists('admissions');
        Schema::dropIfExists('beds');
        Schema::dropIfExists('wards');
    }
};
