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
 * Phase 6B — Patient Portal + Notifications.
 *
 * Safety rules enforced at the database level where possible:
 *  - portal OTPs are stored hashed only (otp_hash), single-use
 *    (consumed_at), with a 5-minute expiry and a lockout timestamp after
 *    5 failed attempts — the plain code never touches the database;
 *  - notification_messages.event_key is UNIQUE, so one clinical/financial
 *    event can never produce two messages on the same channel
 *    (idempotent triggers and reminder re-runs);
 *  - a message is only ever "sent" after a real dispatch (WhatsApp waits
 *    in "queued" until a staff member confirms the human dispatch).
 *
 * The Phase 1 in-app bell (app_notifications) is untouched — this phase
 * adds notification_templates / notification_messages /
 * notification_preferences alongside it.
 *
 * Resumable like Phase 5/6A: every table is created only when missing.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createTableIfMissing('patient_portal_otps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->string('mr_number', 20);
            $table->string('phone', 30); // number the code was sent to
            $table->string('purpose', 20)->default('login'); // login|phone_update
            $table->string('otp_hash'); // Hash::make — never the plain code
            $table->timestamp('expires_at');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('consumed_at')->nullable();
            $table->timestamp('locked_until')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();

            $table->index(['mr_number', 'purpose'], 'ppo_mr_purpose_idx');
            $table->index(['patient_id', 'purpose'], 'ppo_patient_purpose_idx');
        });

        $this->createTableIfMissing('notification_templates', function (Blueprint $table) {
            $table->id();
            $table->string('key', 60); // appointment_booked, lab_report_ready, …
            $table->string('channel', 20); // whatsapp|sms|email|in_app
            $table->string('subject')->nullable();
            $table->text('body'); // placeholders {name} {date} {time} {doctor} {amount} {hospital} …
            $table->boolean('is_active')->default(true);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['key', 'channel'], 'nt_tpl_key_ch_uq');
        });

        $this->createTableIfMissing('notification_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('template_key', 60);
            $table->string('channel', 20); // whatsapp|sms|email|in_app
            $table->string('recipient', 160)->nullable();
            $table->string('subject')->nullable();
            $table->text('body_snapshot');
            $table->string('status', 20)->default('queued'); // queued|sent|failed|skipped
            $table->string('failure_reason')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('wa_url')->nullable(); // wa.me dispatch link (WhatsApp channel)
            $table->string('related_type')->nullable();
            $table->unsignedBigInteger('related_id')->nullable();
            // Idempotency: one message per event per channel, enforced here.
            $table->string('event_key', 180)->nullable()->unique('nm_event_uq');
            $table->timestamps();

            $table->index(['status', 'channel'], 'nm_status_channel_idx');
            $table->index(['patient_id', 'created_at'], 'nm_patient_created_idx');
            $table->index(['related_type', 'related_id'], 'nm_related_idx');
        });

        $this->createTableIfMissing('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('patient_id')->unique()->constrained()->cascadeOnDelete();
            $table->boolean('whatsapp_opt_in')->default(true);
            $table->boolean('sms_opt_in')->default(true);
            $table->boolean('email_opt_in')->default(true);
            $table->boolean('in_app_opt_in')->default(true);
            $table->timestamps();
        });

        $this->syncPermissions();
        $this->seedTemplates();
    }

    public function down(): void
    {
        foreach (['notification_preferences', 'notification_messages', 'notification_templates', 'patient_portal_otps'] as $table) {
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
     * Existing installs: create the Phase 6B notification permissions and
     * grant them per the AccessControl matrix (templates stay Admin-only;
     * send/retry go to front-desk and billing roles). Grants only.
     */
    private function syncPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $newPermissions = ['notifications.send', 'notifications.templates', 'notifications.retry'];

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

    /** Default templates so triggers work on a fresh install (Admin-editable). */
    private function seedTemplates(): void
    {
        if (! Schema::hasTable('notification_templates')) {
            return;
        }

        $now = now();
        $rows = [];
        foreach (\App\Services\NotificationService::defaultTemplates() as $key => $channels) {
            foreach ($channels as $channel => $body) {
                $rows[] = [
                    'key' => $key,
                    'channel' => $channel,
                    'subject' => \App\Services\NotificationService::defaultSubject($key),
                    'body' => $body,
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        DB::table('notification_templates')->insertOrIgnore($rows);
    }
};
