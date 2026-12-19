<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

/*
|--------------------------------------------------------------------------
| Resumable Phase 5 migrations (self-healing partial state)
|--------------------------------------------------------------------------
|
| MySQL DDL is not transactional: when the Phase 5A migration died midway
| on a real Laragon install (error 1059, identifier too long), the tables
| created before the failure stayed behind and a plain re-run of
| `php artisan migrate` then died with "table already exists" (1050).
|
| These tests recreate that exact partial state and prove that re-running
| up() heals it — missing tables/columns/indexes are created, existing
| ones are skipped — and that up() is fully idempotent.
|
*/

function runPhaseFiveMigration(string $file): void
{
    $migration = require database_path('migrations/'.$file);
    $migration->up();
}

it('heals a partial Phase 5A state and is idempotent', function () {
    // Recreate the user's partial state: the last five tables never got
    // created, billing_advance_applications exists WITHOUT its unique
    // index, and surgeries.price_paisa was never added.
    Schema::dropIfExists('billing_day_closings');
    Schema::dropIfExists('billing_opening_balances');
    Schema::dropIfExists('billing_expenses');
    Schema::dropIfExists('billing_discount_requests');
    Schema::dropIfExists('billing_refunds');

    Schema::table('billing_advance_applications', function (Blueprint $table) {
        $table->dropUnique('baa_advance_invoice_unique');
    });

    if (Schema::hasColumn('surgeries', 'price_paisa')) {
        Schema::table('surgeries', fn (Blueprint $t) => $t->dropColumn('price_paisa'));
    }

    expect(Schema::hasTable('billing_refunds'))->toBeFalse()
        ->and(collect(Schema::getIndexes('billing_advance_applications'))->pluck('name')->all())
        ->not->toContain('baa_advance_invoice_unique')
        ->and(Schema::hasColumn('surgeries', 'price_paisa'))->toBeFalse();

    runPhaseFiveMigration('2026_12_26_100000_create_billing_accounts_tables.php');

    foreach ([
        'billing_services', 'billing_invoices', 'billing_charges', 'billing_payments',
        'billing_advances', 'billing_advance_applications', 'billing_refunds',
        'billing_discount_requests', 'billing_expenses', 'billing_opening_balances',
        'billing_day_closings',
    ] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("table {$table} should exist after heal");
    }

    expect(collect(Schema::getIndexes('billing_advance_applications'))->pluck('name')->all())
        ->toContain('baa_advance_invoice_unique')
        ->and(Schema::hasColumn('surgeries', 'price_paisa'))->toBeTrue();

    // Second run: fully idempotent, no exception.
    runPhaseFiveMigration('2026_12_26_100000_create_billing_accounts_tables.php');

    expect(Schema::hasTable('billing_day_closings'))->toBeTrue();
});

it('heals a partial Phase 5B state and is idempotent', function () {
    // Simulate a partial 5B run: commission column and a couple of tables
    // never landed.
    if (Schema::hasColumn('doctors', 'commission_percent')) {
        Schema::table('doctors', fn (Blueprint $t) => $t->dropColumn('commission_percent'));
    }
    Schema::dropIfExists('inv_stock_movements');
    Schema::dropIfExists('hr_attendances');

    expect(Schema::hasColumn('doctors', 'commission_percent'))->toBeFalse()
        ->and(Schema::hasTable('inv_stock_movements'))->toBeFalse()
        ->and(Schema::hasTable('hr_attendances'))->toBeFalse();

    runPhaseFiveMigration('2026_12_27_100000_create_hr_inventory_tables.php');

    expect(Schema::hasColumn('doctors', 'commission_percent'))->toBeTrue()
        ->and(Schema::hasTable('inv_stock_movements'))->toBeTrue()
        ->and(Schema::hasTable('hr_attendances'))->toBeTrue();

    // Second run: fully idempotent, no exception.
    runPhaseFiveMigration('2026_12_27_100000_create_hr_inventory_tables.php');

    expect(Schema::hasTable('inv_stock_movements'))->toBeTrue();
});
