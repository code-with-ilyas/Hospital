<?php

/*
|--------------------------------------------------------------------------
| MySQL identifier length guard
|--------------------------------------------------------------------------
|
| MySQL caps every identifier (index, unique, foreign key) at 64 chars.
| SQLite — our test database — does not, so an over-long Laravel-generated
| constraint name passes every test here and then kills `php artisan
| migrate` on a real MySQL/Laragon install with error 1059. That is exactly
| what happened with
| `billing_advance_applications_billing_advance_id_billing_invoice_id_unique`
| (73 chars) in the Phase 5A migration.
|
| This test statically parses every migration, regenerates each constraint
| name the way Laravel does ({table}_{columns}_{type}), and asserts that
| every generated or explicit name fits in 64 chars.
|
*/

function mysqlIdentifierViolations(): array
{
    $violations = [];
    $checked = 0;

    $record = function (string $name, string $file) use (&$violations, &$checked) {
        $checked++;
        if (strlen($name) > 64) {
            $violations[] = $file.': "'.$name.'" is '.strlen($name).' chars (MySQL max 64)';
        }
    };

    $columnTypes = 'string|integer|bigInteger|unsignedBigInteger|foreignId|foreignUlid|foreignUuid|boolean|date|dateTime|timestamp|text|decimal|enum|json|uuid|ulid|char|float|double|tinyInteger|smallInteger|mediumInteger|time|year|binary|ipAddress|macAddress';

    foreach (glob(database_path('migrations/*.php')) as $path) {
        $file = basename($path);
        $content = file_get_contents($path);

        // Split the file into per-table segments at each Schema::create/table.
        preg_match_all("/Schema::(?:create|table)\\(\\s*'([^']+)'/", $content, $tableMatches, PREG_OFFSET_CAPTURE);

        foreach ($tableMatches[1] as $i => $match) {
            $table = $match[0];
            $start = $tableMatches[0][$i][1];
            $end = $tableMatches[0][$i + 1][1] ?? strlen($content);
            $segment = substr($content, $start, $end - $start);

            foreach (explode(';', $segment) as $statement) {
                // Composite unique/index/primary: ->unique(['a', 'b']) or with explicit name.
                if (preg_match_all("/->(unique|index|primary)\\(\\s*\\[(.*?)\\]\\s*(?:,\\s*'([^']+)')?\\s*\\)/s", $statement, $composites, PREG_SET_ORDER)) {
                    foreach ($composites as $composite) {
                        [, $type, $columnsRaw, $explicit] = array_pad($composite, 4, null);

                        if ($explicit) {
                            $record($explicit, $file);
                        } elseif (! str_contains($columnsRaw, '$')) {
                            // Variable column lists (Spatie permission migration)
                            // cannot be resolved statically; that package's
                            // names are MySQL-safe and carry explicit names
                            // where they would otherwise grow long.
                            preg_match_all("/'([^']+)'/", $columnsRaw, $cols);
                            $record($table.'_'.implode('_', $cols[1]).'_'.$type, $file);
                        }
                    }
                }

                // Column defined in this statement (for chained ->unique() etc.).
                $column = null;
                if (preg_match('/\$(?:table|t)->(?:'.$columnTypes.")\\(\\s*'([^']+)'/", $statement, $colMatch)) {
                    $column = $colMatch[1];
                }

                // Column-level or standalone single-column unique/index/primary.
                if (preg_match_all("/->(unique|index|primary)\\(\\s*(?:'([^']+)')?\\s*\\)/", $statement, $singles, PREG_SET_ORDER)) {
                    foreach ($singles as $single) {
                        [, $type, $arg] = array_pad($single, 3, null);

                        if ($column !== null) {
                            // Chained on a column definition: string arg is an explicit name.
                            $record($arg ?: $table.'_'.$column.'_'.$type, $file);
                        } elseif ($arg !== null) {
                            // Standalone $table->index('col'): string arg is the column.
                            $record($table.'_'.$arg.'_'.$type, $file);
                        }
                    }
                }

                // Foreign keys: foreignId(...)->constrained() and ->foreign(...).
                if ($column !== null && str_contains($statement, '->constrained(')) {
                    $record($table.'_'.$column.'_foreign', $file);
                }
                if (preg_match("/->foreign\\(\\s*'([^']+)'\\s*(?:,\\s*'([^']+)')?\\s*\\)/", $statement, $fk)) {
                    $record($fk[2] ?? $table.'_'.$fk[1].'_foreign', $file);
                }
                if (preg_match("/->foreign\\(\\s*\\[(.*?)\\]\\s*(?:,\\s*'([^']+)')?\\s*\\)/s", $statement, $fkComposite)) {
                    if (! empty($fkComposite[2])) {
                        $record($fkComposite[2], $file);
                    } elseif (! str_contains($fkComposite[1], '$')) {
                        preg_match_all("/'([^']+)'/", $fkComposite[1], $cols);
                        $record($table.'_'.implode('_', $cols[1]).'_foreign', $file);
                    }
                }
            }
        }
    }

    return [$violations, $checked];
}

test('every migration constraint name fits MySQL 64-char identifier limit', function () {
    [$violations, $checked] = mysqlIdentifierViolations();

    // Guard against the parser silently matching nothing.
    expect($checked)->toBeGreaterThan(100)
        ->and($violations)->toBeEmpty();
});

test('billing advance applications unique uses the short explicit name', function () {
    $migration = file_get_contents(database_path('migrations/2026_12_26_100000_create_billing_accounts_tables.php'));

    expect($migration)->toContain("unique(['billing_advance_id', 'billing_invoice_id'], 'baa_advance_invoice_unique')");
});
