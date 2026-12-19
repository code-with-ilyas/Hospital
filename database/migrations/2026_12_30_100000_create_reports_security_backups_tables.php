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
 * Phase 7 — Reports / Analytics + Security / Backups.
 *
 * - `backups` records every backup zip created by BackupService (the zip
 *   itself lives on the private disk under backups/ — never web-accessible;
 *   downloads go through the authorized, audited route only).
 * - Security settings (session timeout, password policy, backup retention)
 *   are seeded into `settings` with safe defaults; existing values are
 *   never overwritten.
 * - New permissions (backups.view/create/restore + reports.export grants
 *   for module heads) are created and granted per the AccessControl
 *   matrix. Grants only — nothing is revoked from existing roles.
 *
 * Resumable like Phase 5/6: the table is created only when missing and
 * every seed step is idempotent, so a partial run heals on re-migrate.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->createTableIfMissing('backups', function (Blueprint $table) {
            $table->id();
            $table->string('filename', 160)->unique();
            $table->string('path', 255); // private-disk relative path (backups/…)
            $table->unsignedBigInteger('size_bytes')->default(0);
            $table->string('type', 20)->default('manual'); // manual|scheduled|pre_restore
            $table->string('status', 20)->default('completed'); // completed|failed
            $table->string('db_driver', 20)->nullable();
            $table->unsignedInteger('file_count')->default(0);
            $table->json('manifest')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('created_at', 'bk_created_idx');
            $table->index('type', 'bk_type_idx');
        });

        $this->seedSecuritySettings();
        $this->syncPermissions();
    }

    public function down(): void
    {
        Schema::dropIfExists('backups');
    }

    private function createTableIfMissing(string $table, callable $callback): void
    {
        if (! Schema::hasTable($table)) {
            Schema::create($table, $callback);
        }
    }

    /** Security + backup defaults — firstOrCreate semantics, never overwrite. */
    private function seedSecuritySettings(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $defaults = [
            'session_timeout_minutes' => '120',
            'password_min_length' => '10',
            'password_require_mixed_case' => '1',
            'password_require_number' => '1',
            'backup_retention_count' => '7',
        ];

        foreach ($defaults as $key => $value) {
            DB::table('settings')->insertOrIgnore([
                'key' => $key,
                'value' => $value,
                'group' => 'security',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    /**
     * Existing installs: create the Phase 7 permissions and grant them per
     * the AccessControl matrix (backups.* goes to Super Admin + Hospital
     * Administrator; reports.export additionally to module heads).
     * Grants only.
     */
    private function syncPermissions(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('roles')) {
            return;
        }

        $newPermissions = ['backups.view', 'backups.create', 'backups.restore', 'reports.export'];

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
