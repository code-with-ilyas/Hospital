<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 4B — Radiology + Operation Theatre.
 *
 * Radiology study images are PRIVATE (storage/app/private via the
 * 'private' disk, authorized download route only — like patient
 * documents). Each study carries a PACS-ready Study UID (RAD-000001)
 * plus a DICOM UID-style identifier so a future PACS can join on it.
 *
 * OT double-booking is prevented in SurgeryService: a transaction locks
 * the theatre row and re-checks time overlap before saving.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('radiology_investigations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('code', 30)->unique();
            $table->string('modality', 30)->default('xray'); // xray|ultrasound|ct|mri|ecg|other
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->text('preparation_instructions')->nullable();
            $table->string('default_room', 50)->nullable();
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('radiology_studies', function (Blueprint $table) {
            $table->id();
            $table->string('study_number', 20)->unique(); // RAD-000001 (Study UID)
            $table->string('dicom_uid', 100)->unique(); // DICOM UID-style identifier
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('doctor_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('ordered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('radiology_investigation_id')->constrained()->restrictOnDelete();
            $table->string('source', 20)->default('direct'); // opd|ipd|direct
            $table->foreignId('opd_visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->string('priority', 20)->default('routine'); // routine|urgent
            $table->text('clinical_indication')->nullable();
            $table->string('room', 50)->nullable();
            $table->dateTime('scheduled_at')->nullable();
            $table->unsignedSmallInteger('duration_minutes')->default(30);
            // requested|scheduled|performed|report_writing|verified|cancelled
            $table->string('status', 30)->default('requested');
            $table->dateTime('performed_at')->nullable();
            $table->foreignId('performed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('price_paisa')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['room', 'scheduled_at']);
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('radiology_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radiology_study_id')->constrained()->cascadeOnDelete();
            $table->string('file_path'); // private disk path — never a public URL
            $table->string('original_name');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('file_size')->default(0);
            $table->boolean('is_dicom')->default(false);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('radiology_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('radiology_study_id')->unique()->constrained()->cascadeOnDelete();
            $table->text('findings')->nullable();
            $table->text('impression')->nullable();
            $table->boolean('is_critical')->default(false);
            $table->string('critical_note')->nullable();
            $table->foreignId('reported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('verified_at')->nullable();
            $table->string('status', 20)->default('draft'); // draft|verified
            $table->text('sent_back_reason')->nullable();
            $table->timestamps();
        });

        // OPD radiology requests convert into studies (Phase 4B).
        Schema::table('opd_requests', function (Blueprint $table) {
            $table->foreignId('radiology_study_id')->nullable()->after('lab_order_id')
                ->constrained('radiology_studies')->nullOnDelete();
        });

        Schema::create('operation_theatres', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique(); // OT-1, OT-2…
            $table->string('type', 80)->nullable(); // General, Ortho, Gynae…
            $table->string('status', 20)->default('active'); // active|maintenance
            $table->timestamps();
        });

        Schema::create('surgeries', function (Blueprint $table) {
            $table->id();
            $table->string('surgery_number', 20)->unique(); // SURG-000001
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('operation_theatre_id')->constrained()->restrictOnDelete();
            $table->string('procedure_name');
            $table->foreignId('surgeon_id')->constrained('doctors')->restrictOnDelete();
            $table->foreignId('anaesthetist_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->foreignId('assistant_id')->nullable()->constrained('doctors')->nullOnDelete();
            $table->foreignId('scrub_nurse_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 20)->default('elective'); // elective|emergency
            $table->dateTime('scheduled_at');
            $table->unsignedSmallInteger('expected_minutes')->default(60);
            // scheduled|in_progress|completed|cancelled|postponed
            $table->string('status', 20)->default('scheduled');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('ended_at')->nullable();
            $table->text('findings')->nullable();
            $table->text('complications')->nullable();
            $table->text('post_op_instructions')->nullable();
            $table->foreignId('post_op_admission_id')->nullable()->constrained('admissions')->nullOnDelete();
            $table->foreignId('post_op_bed_id')->nullable()->constrained('beds')->nullOnDelete();
            $table->text('cancel_reason')->nullable();
            $table->foreignId('scheduled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['operation_theatre_id', 'scheduled_at']);
            $table->index(['status', 'scheduled_at']);
        });

        Schema::create('surgery_checklist_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('surgery_id')->constrained()->cascadeOnDelete();
            $table->string('item_key', 50);
            $table->string('label');
            $table->boolean('is_done')->default(false);
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('done_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['surgery_id', 'item_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('surgery_checklist_items');
        Schema::dropIfExists('surgeries');
        Schema::dropIfExists('operation_theatres');
        Schema::table('opd_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('radiology_study_id');
        });
        Schema::dropIfExists('radiology_reports');
        Schema::dropIfExists('radiology_images');
        Schema::dropIfExists('radiology_studies');
        Schema::dropIfExists('radiology_investigations');
    }
};
