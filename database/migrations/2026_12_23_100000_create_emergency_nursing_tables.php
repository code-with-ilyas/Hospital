<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Unknown emergency patients get a placeholder record (MR kept after
        // the full registration is completed later).
        if (Schema::hasTable('patients') && ! Schema::hasColumn('patients', 'is_unknown')) {
            Schema::table('patients', function (Blueprint $table) {
                $table->boolean('is_unknown')->default(false)->index();
            });
        }

        Schema::create('emergency_visits', function (Blueprint $table) {
            $table->id();
            $table->string('visit_number', 20)->unique(); // ER-000001
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->dateTime('arrived_at');
            $table->string('arrival_mode', 20)->default('walk_in'); // walk_in | ambulance | police
            $table->text('chief_complaint')->nullable();
            $table->string('triage_level', 20)->default('stable')->index(); // critical | urgent | stable
            // waiting | in_treatment | admitted | sent_to_opd | discharged | transferred_out | deceased
            $table->string('status', 25)->default('waiting')->index();
            $table->string('outcome', 25)->nullable(); // admitted | sent_to_opd | discharged | transferred_out | deceased
            $table->foreignId('er_doctor_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('opd_visit_id')->nullable()->constrained('opd_visits')->nullOnDelete();
            $table->unsignedSmallInteger('age_approx')->nullable();
            // Vitals captured at triage (full nursing vitals live on the admission).
            $table->unsignedSmallInteger('bp_systolic')->nullable();
            $table->unsignedSmallInteger('bp_diastolic')->nullable();
            $table->decimal('temperature_f', 4, 1)->nullable();
            $table->unsignedSmallInteger('pulse')->nullable();
            $table->unsignedSmallInteger('spo2')->nullable();
            $table->unsignedSmallInteger('respiratory_rate')->nullable();
            $table->text('disposition_notes')->nullable();
            $table->dateTime('disposed_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['status', 'triage_level', 'arrived_at']);
            $table->index(['patient_id', 'arrived_at']);
        });

        Schema::create('emergency_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('emergency_visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at');
            $table->string('note_type', 20)->default('treatment'); // triage | treatment | disposition
            $table->text('note');
            $table->timestamps();
            $table->index(['emergency_visit_id', 'recorded_at']);
        });

        // Link admissions back to the ER visit they came from.
        if (Schema::hasTable('admissions') && ! Schema::hasColumn('admissions', 'emergency_visit_id')) {
            Schema::table('admissions', function (Blueprint $table) {
                $table->foreignId('emergency_visit_id')->nullable()->constrained()->nullOnDelete();
            });
        }

        Schema::create('nursing_vitals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at');
            $table->unsignedSmallInteger('bp_systolic')->nullable();
            $table->unsignedSmallInteger('bp_diastolic')->nullable();
            $table->decimal('temperature_f', 4, 1)->nullable();
            $table->unsignedSmallInteger('pulse')->nullable();
            $table->unsignedSmallInteger('spo2')->nullable();
            $table->unsignedSmallInteger('respiratory_rate')->nullable();
            $table->decimal('weight_kg', 5, 2)->nullable();
            $table->unsignedTinyInteger('pain_score')->nullable(); // 0–10
            $table->unsignedSmallInteger('blood_sugar')->nullable(); // mg/dL, optional
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['admission_id', 'recorded_at']);
        });

        Schema::create('nursing_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at');
            $table->string('shift', 20)->default('general'); // morning | evening | night | general
            $table->text('note');
            $table->timestamps();
            $table->index(['admission_id', 'recorded_at']);
        });

        Schema::create('doctor_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('medicine');
            $table->string('dose', 100);
            $table->string('frequency', 30); // once | once_daily | twice_daily | three_times | four_times | every_6h | every_8h | every_12h | sos
            $table->text('instructions')->nullable();
            $table->dateTime('start_at');
            $table->dateTime('end_at')->nullable();
            $table->string('status', 20)->default('active')->index(); // active | stopped | completed
            $table->timestamps();
            $table->index(['admission_id', 'status']);
        });

        Schema::create('medication_administrations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('doctor_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_id')->constrained()->cascadeOnDelete();
            $table->dateTime('scheduled_at');
            $table->string('status', 20)->default('scheduled')->index(); // scheduled | given | missed
            $table->dateTime('given_at')->nullable();
            $table->foreignId('administered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['admission_id', 'scheduled_at']);
            $table->index(['doctor_order_id', 'scheduled_at']);
        });

        Schema::create('intake_output_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at');
            $table->string('type', 10); // intake | output
            $table->string('item', 100);
            $table->unsignedInteger('volume_ml');
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['admission_id', 'recorded_at']);
        });

        Schema::create('progress_notes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('admission_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at');
            $table->text('note');
            $table->timestamps();
            $table->index(['admission_id', 'recorded_at']);
        });

        Schema::create('shift_handovers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ward_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('recorded_at');
            $table->string('shift', 20)->default('general'); // morning | evening | night | general
            $table->text('note');
            $table->timestamps();
            $table->index(['ward_id', 'recorded_at']);
            $table->index(['admission_id', 'recorded_at']);
        });

        $this->syncPhase3bPermissions();
    }

    /**
     * Phase 3B adds emergency.disposition, nursing.* and orders.* and grants
     * them to existing roles on migrate — without re-seeding — so the new
     * Emergency / Nursing sidebar links work for users created before 3B
     * (same pattern as Phase 3A). Fresh installs get the same result from
     * RolePermissionSeeder via AccessControl.
     */
    private function syncPhase3bPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $newPermissions = [
            'emergency.disposition',
            'nursing.view', 'nursing.record',
            'orders.view', 'orders.create', 'orders.update',
        ];
        foreach ($newPermissions as $name) {
            \Spatie\Permission\Models\Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }

        $grants = [
            // Doctors run ER treatment + dispositions, write orders/rounds.
            'Doctor' => ['emergency.create', 'emergency.update', 'emergency.disposition', 'nursing.view', 'orders.view', 'orders.create', 'orders.update'],
            'Consultant' => ['emergency.create', 'emergency.update', 'emergency.disposition', 'nursing.view', 'orders.view', 'orders.create', 'orders.update'],
            'Medical Director' => ['emergency.create', 'emergency.update', 'emergency.disposition', 'nursing.view', 'orders.view', 'orders.create', 'orders.update'],
            'Hospital Administrator' => ['emergency.disposition', 'nursing.view', 'nursing.record', 'orders.view', 'orders.create', 'orders.update'],
            'Super Admin' => $newPermissions,
            // Nurses record vitals / MAR / notes and help in ER treatment,
            // but never discharge (ipd.discharge stays doctor/admin only).
            'Nurse' => ['emergency.view', 'emergency.create', 'emergency.update', 'nursing.view', 'nursing.record', 'orders.view'],
            // Reception runs ER quick registration; no nursing records.
            'Receptionist' => ['emergency.view', 'emergency.create', 'emergency.update'],
            'Ward Manager' => ['emergency.view', 'nursing.view', 'orders.view'],
            'Ambulance Staff' => ['emergency.view'],
        ];

        foreach ($grants as $roleName => $permissions) {
            $role = \Spatie\Permission\Models\Role::where('name', $roleName)->where('guard_name', 'web')->first();
            $role?->givePermissionTo($permissions);
        }

        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('shift_handovers');
        Schema::dropIfExists('progress_notes');
        Schema::dropIfExists('intake_output_records');
        Schema::dropIfExists('medication_administrations');
        Schema::dropIfExists('doctor_orders');
        Schema::dropIfExists('nursing_notes');
        Schema::dropIfExists('nursing_vitals');
        Schema::dropIfExists('emergency_notes');
        Schema::dropIfExists('emergency_visits');
        if (Schema::hasColumn('admissions', 'emergency_visit_id')) {
            Schema::table('admissions', fn (Blueprint $t) => $t->dropConstrainedForeignId('emergency_visit_id'));
        }
        if (Schema::hasColumn('patients', 'is_unknown')) {
            Schema::table('patients', fn (Blueprint $t) => $t->dropColumn('is_unknown'));
        }
    }
};
