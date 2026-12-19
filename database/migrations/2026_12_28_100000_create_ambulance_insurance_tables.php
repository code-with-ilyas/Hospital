<?php

use App\Support\AccessControl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Phase 6A — Ambulance + Insurance.
 *
 * Safety rules enforced at the database level where possible:
 *  - one active trip per ambulance AND per driver (unique active keys on
 *    ambulance_trips, freed on completion/cancellation);
 *  - one active insurance claim per invoice (unique active_invoice_key,
 *    freed when a claim is rejected/cancelled so a new claim can follow);
 *  - claim payments carry a unique idempotency key, and the Phase 5
 *    billing payment they create carries the same key, so company money
 *    can never be recorded twice;
 *  - every amount is integer paisa (never float).
 *
 * Resumable like Phase 5: every table is created only when missing, so a
 * partially-applied run can simply be re-run.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createTableIfMissing('ambulances', function (Blueprint $table) {
            $table->id();
            $table->string('code', 20)->unique(); // AMB-01
            $table->string('plate_number', 30)->unique();
            $table->string('type', 20)->default('bls'); // bls|als|transport|neonatal
            $table->string('status', 20)->default('available'); // available|on_trip|maintenance
            $table->foreignId('driver_employee_id')->nullable()->constrained('hr_employees')->nullOnDelete();
            $table->foreignId('paramedic_employee_id')->nullable()->constrained('hr_employees')->nullOnDelete();
            $table->string('fuel_notes')->nullable();
            $table->string('oxygen_notes')->nullable();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'is_active']);
        });

        $this->createTableIfMissing('ambulance_trips', function (Blueprint $table) {
            $table->id();
            $table->string('trip_number', 20)->unique(); // TRP-000001
            $table->foreignId('ambulance_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('driver_employee_id')->nullable()->constrained('hr_employees')->nullOnDelete();
            $table->foreignId('paramedic_employee_id')->nullable()->constrained('hr_employees')->nullOnDelete();
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('emergency_visit_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('admission_id')->nullable()->constrained()->nullOnDelete();
            $table->string('source', 20)->default('direct_call'); // er|ipd|direct_call|transfer|discharge
            $table->string('caller_name')->nullable();
            $table->string('caller_phone', 30)->nullable();
            $table->string('pickup_location');
            $table->string('destination')->nullable();
            $table->string('condition')->nullable();
            // requested|dispatched|en_route|picked_up|arrived|completed|cancelled
            $table->string('status', 20)->default('requested');
            $table->dateTime('call_at');
            $table->dateTime('dispatched_at')->nullable();
            $table->dateTime('en_route_at')->nullable();
            $table->dateTime('pickup_at')->nullable();
            $table->dateTime('arrival_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->text('cancel_reason')->nullable();
            $table->decimal('distance_km', 8, 2)->default(0);
            // Price snapshot taken at completion (Settings rates at that moment).
            $table->unsignedBigInteger('charge_base_paisa')->default(0);
            $table->unsignedBigInteger('charge_per_km_paisa')->default(0);
            $table->unsignedBigInteger('charge_paisa')->default(0);
            $table->string('charge_status', 20)->default('pending'); // pending|posted|waived|none
            $table->text('waive_reason')->nullable();
            $table->foreignId('billing_invoice_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('billing_charge_id')->nullable()->constrained()->nullOnDelete();
            // One active trip per ambulance / per driver (unique, freed at end).
            $table->string('active_ambulance_key', 40)->nullable()->unique();
            $table->string('active_driver_key', 40)->nullable()->unique();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'call_at']);
            $table->index('patient_id');
            $table->index('ambulance_id');
        });

        $this->createTableIfMissing('ambulance_maintenances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ambulance_id')->constrained()->cascadeOnDelete();
            $table->string('description');
            $table->date('from_date');
            $table->date('expected_back_date')->nullable();
            $table->unsignedBigInteger('cost_paisa')->default(0);
            $table->foreignId('marked_fit_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('marked_fit_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ambulance_id', 'marked_fit_at']);
        });

        $this->createTableIfMissing('ambulance_fuel_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ambulance_id')->constrained()->cascadeOnDelete();
            $table->date('fuel_date');
            $table->decimal('litres', 8, 2)->default(0);
            $table->unsignedBigInteger('cost_paisa')->default(0);
            $table->unsignedInteger('odometer_km')->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['ambulance_id', 'fuel_date']);
        });

        $this->createTableIfMissing('insurance_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('contact_person')->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('email')->nullable();
            $table->string('address')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $this->createTableIfMissing('patient_policies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('insurance_company_id')->constrained()->cascadeOnDelete();
            $table->string('policy_number', 60);
            $table->decimal('coverage_percent', 5, 2)->nullable();
            $table->unsignedBigInteger('coverage_limit_paisa')->nullable();
            $table->date('start_date');
            $table->date('expiry_date');
            $table->string('status', 20)->default('active'); // active|cancelled (expiry is date-driven)
            $table->string('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['insurance_company_id', 'policy_number'], 'patient_policies_company_policy_unique');
            $table->index(['patient_id', 'expiry_date']);
            $table->index('expiry_date');
        });

        $this->createTableIfMissing('insurance_claims', function (Blueprint $table) {
            $table->id();
            $table->string('claim_number', 20)->unique(); // CLM-000001
            $table->foreignId('billing_invoice_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_policy_id')->constrained()->cascadeOnDelete();
            $table->foreignId('patient_id')->constrained()->cascadeOnDelete();
            $table->foreignId('previous_claim_id')->nullable()->constrained('insurance_claims')->nullOnDelete();
            $table->unsignedBigInteger('claimed_paisa')->default(0);
            $table->unsignedBigInteger('approved_paisa')->nullable();
            $table->unsignedBigInteger('paid_paisa')->default(0); // company money received so far
            // draft|submitted|approved|rejected|paid|cancelled
            $table->string('status', 20)->default('draft');
            $table->text('rejection_reason')->nullable();
            $table->dateTime('submitted_at')->nullable();
            $table->dateTime('decided_at')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('paid_at')->nullable();
            $table->text('notes')->nullable();
            // One active claim per invoice; rejected/cancelled frees the key.
            $table->string('active_invoice_key', 40)->nullable()->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'submitted_at']);
            $table->index('patient_id');
        });

        $this->createTableIfMissing('claim_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insurance_claim_id')->constrained()->cascadeOnDelete();
            $table->string('doc_type', 20)->default('other'); // form|report|bill|other
            $table->string('original_name');
            $table->string('file_path'); // private disk path — never a public URL
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('insurance_claim_id');
        });

        $this->createTableIfMissing('claim_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('insurance_claim_id')->constrained()->cascadeOnDelete();
            $table->foreignId('billing_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('amount_paisa');
            $table->date('payment_date');
            $table->string('reference')->nullable();
            $table->string('idempotency_key', 80)->unique();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index('insurance_claim_id');
        });

        $this->syncPermissions();
    }

    public function down(): void
    {
        foreach (['claim_payments', 'claim_documents', 'insurance_claims', 'patient_policies', 'insurance_companies', 'ambulance_fuel_logs', 'ambulance_maintenances', 'ambulance_trips', 'ambulances'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    private function createTableIfMissing(string $table, callable $callback): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $callback);
        }
    }

    /**
     * Existing installs: create the Phase 6A permissions and grant them to
     * the roles the AccessControl matrix assigns them to, so the new menu
     * links light up without re-running the full seeder. Grants only —
     * custom role edits made by the hospital are never removed here.
     */
    private function syncPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $newPermissions = array_values(array_filter(
            AccessControl::permissions(),
            fn (string $p) => str_starts_with($p, 'ambulance.') || str_starts_with($p, 'insurance.')
        ));

        DB::transaction(function () use ($newPermissions) {
            foreach ($newPermissions as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            }

            foreach (AccessControl::matrix() as $roleName => $patterns) {
                $role = Role::where('name', $roleName)->where('guard_name', 'web')->first();
                if (! $role) {
                    continue;
                }
                $grant = array_values(array_intersect(AccessControl::expand($patterns), $newPermissions));
                if ($grant !== []) {
                    $role->givePermissionTo($grant);
                }
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
