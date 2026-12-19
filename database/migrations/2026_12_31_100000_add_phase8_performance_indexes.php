<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 8 performance indexes for the hot list/report queries (patient
 * search, appointment day lists, OPD queue, admissions, invoices, lab
 * queue, FEFO batches, claims, trips, notifications, audit/login logs).
 *
 * Resumable + MySQL-safe: every index is added only when its table and
 * columns exist and the index is not already present, so re-running the
 * migration after a partial failure is safe. All index names are short
 * (well under MySQL's 64-character identifier limit).
 */
return new class extends Migration
{
    /** @var array<string, array<string, array<int, string>>> table => index name => columns */
    private array $indexes = [
        'patients' => [
            'patients_cnic_idx' => ['cnic'],
            'patients_status_created_idx' => ['status', 'created_at'],
        ],
        'appointments' => [
            'appt_date_doctor_status_idx' => ['date', 'doctor_id', 'status'],
            'appt_patient_date_idx' => ['patient_id', 'date'],
        ],
        'opd_visits' => [
            'opd_date_doctor_status_idx' => ['visit_date', 'doctor_id', 'status'],
            'opd_patient_date_idx' => ['patient_id', 'visit_date'],
        ],
        'admissions' => [
            'adm_status_admitted_idx' => ['status', 'admitted_at'],
            'adm_patient_status_idx' => ['patient_id', 'status'],
        ],
        'beds' => [
            'bed_ward_status_idx' => ['ward_id', 'status'],
        ],
        'emergency_visits' => [
            'er_status_arrived_idx' => ['status', 'arrived_at'],
        ],
        'nursing_vitals' => [
            'vitals_adm_recorded_idx' => ['admission_id', 'recorded_at'],
        ],
        'medicine_batches' => [
            'batch_med_expiry_idx' => ['medicine_id', 'expiry_date'],
            'batch_status_expiry_idx' => ['status', 'expiry_date'],
        ],
        'prescription_items' => [
            'rxitem_dispense_idx' => ['dispense_status'],
        ],
        'lab_orders' => [
            'lab_status_ordered_idx' => ['status', 'ordered_at'],
            'lab_patient_status_idx' => ['patient_id', 'status'],
        ],
        'billing_invoices' => [
            'inv_status_date_idx' => ['status', 'invoice_date'],
            'inv_patient_status_idx' => ['patient_id', 'status'],
        ],
        'billing_payments' => [
            'pay_invoice_created_idx' => ['billing_invoice_id', 'created_at'],
        ],
        'insurance_claims' => [
            'claim_status_created_idx' => ['status', 'created_at'],
            'claim_patient_status_idx' => ['patient_id', 'status'],
        ],
        'ambulance_trips' => [
            'trip_patient_call_idx' => ['patient_id', 'call_at'],
        ],
        'notification_messages' => [
            'notif_status_channel_idx' => ['status', 'channel', 'created_at'],
            'notif_patient_created_idx' => ['patient_id', 'created_at'],
        ],
        'audit_logs' => [
            'audit_user_created_idx' => ['user_id', 'created_at'],
        ],
        'login_histories' => [
            'login_user_created_idx' => ['user_id', 'created_at'],
            'login_success_created_idx' => ['successful', 'created_at'],
        ],
    ];

    public function up(): void
    {
        foreach ($this->indexes as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach ($indexes as $name => $columns) {
                $columnsExist = collect($columns)->every(fn ($c) => Schema::hasColumn($table, $c));
                if (! $columnsExist || Schema::hasIndex($table, $name)) {
                    continue;
                }

                Schema::table($table, function (Blueprint $blueprint) use ($columns, $name) {
                    $blueprint->index($columns, $name);
                });
            }
        }
    }

    public function down(): void
    {
        foreach ($this->indexes as $table => $indexes) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            foreach (array_keys($indexes) as $name) {
                if (Schema::hasIndex($table, $name)) {
                    Schema::table($table, function (Blueprint $blueprint) use ($name) {
                        $blueprint->dropIndex($name);
                    });
                }
            }
        }
    }
};
