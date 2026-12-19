<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->date('date');
            $table->time('slot_start');
            $table->time('slot_end');
            $table->string('type', 30)->default('consultation');
            $table->decimal('fee', 10, 2)->default(0);
            $table->string('status', 20)->default('scheduled')->index();
            // Double-booking guard: "doctorId|date|slotStart" while the booking is
            // active (scheduled/confirmed/checked_in), NULL otherwise. The UNIQUE
            // index makes double-booking impossible at the database level;
            // cancel / no-show / complete null the key and free the slot.
            $table->string('active_slot_key', 60)->nullable()->unique();
            $table->text('notes')->nullable();
            $table->text('cancelled_reason')->nullable();
            $table->foreignId('rescheduled_from_id')->nullable()->constrained('appointments')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['doctor_id', 'date']);
            $table->index(['patient_id', 'date']);
            $table->index(['date', 'status']);
        });

        Schema::create('appointment_waitlist', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->date('preferred_date');
            $table->time('preferred_slot_start')->nullable();
            $table->text('note')->nullable();
            $table->string('status', 20)->default('waiting')->index(); // waiting | notified | booked | cancelled
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['doctor_id', 'preferred_date', 'status']);
        });

        Schema::create('opd_visits', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->date('visit_date');
            $table->unsignedInteger('token_number');
            $table->string('token', 20);
            $table->string('source', 20)->default('walk_in'); // appointment | walk_in
            $table->string('status', 20)->default('waiting')->index(); // waiting | in_consultation | completed | cancelled
            $table->dateTime('checked_in_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->text('chief_complaint')->nullable();
            $table->text('symptoms')->nullable();
            $table->unsignedSmallInteger('bp_systolic')->nullable();
            $table->unsignedSmallInteger('bp_diastolic')->nullable();
            $table->decimal('temperature', 5, 1)->nullable();
            $table->unsignedSmallInteger('pulse')->nullable();
            $table->decimal('weight', 6, 2)->nullable();
            $table->decimal('height', 6, 2)->nullable();
            $table->unsignedSmallInteger('spo2')->nullable();
            $table->unsignedSmallInteger('respiratory_rate')->nullable();
            $table->text('diagnosis')->nullable();
            $table->text('clinical_notes')->nullable();
            $table->date('follow_up_date')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['doctor_id', 'visit_date', 'token_number']);
            $table->index(['doctor_id', 'visit_date', 'status']);
            $table->index(['patient_id', 'visit_date']);
        });

        Schema::create('prescriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opd_visit_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('prescription_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prescription_id')->constrained()->cascadeOnDelete();
            $table->string('medicine_name');
            $table->string('dosage')->nullable();
            $table->string('frequency')->nullable();
            $table->unsignedSmallInteger('duration_days')->nullable();
            $table->text('instructions')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('opd_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opd_visit_id')->constrained()->cascadeOnDelete();
            $table->string('type', 20); // lab | radiology
            $table->string('test_name');
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending')->index(); // pending — Phase 4 processes
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('opd_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('opd_visit_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->constrained()->cascadeOnDelete();
            $table->decimal('consultation_fee', 10, 2)->default(0);
            $table->decimal('services_total', 10, 2)->default(0);
            $table->decimal('discount', 10, 2)->default(0);
            $table->decimal('total', 10, 2)->default(0);
            $table->decimal('paid', 10, 2)->default(0);
            $table->string('status', 20)->default('unpaid')->index(); // unpaid | partial | paid
            $table->string('payment_method', 30)->nullable(); // cash | card | bank
            $table->dateTime('paid_at')->nullable();
            $table->foreignId('collected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('opd_bills');
        Schema::dropIfExists('opd_requests');
        Schema::dropIfExists('prescription_items');
        Schema::dropIfExists('prescriptions');
        Schema::dropIfExists('opd_visits');
        Schema::dropIfExists('appointment_waitlist');
        Schema::dropIfExists('appointments');
    }
};
