<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

/**
 * Excel export for any Phase 7 report. Consumes the exact rows + totals
 * produced by ReportService::run() — the same data shown on screen and in
 * the PDF — so exports always reconcile with the on-screen report.
 */
class ReportExport implements FromArray, ShouldAutoSize, WithHeadings, WithTitle
{
    public function __construct(private array $report) {}

    public function headings(): array
    {
        return array_values($this->report['columns']);
    }

    public function array(): array
    {
        $keys = array_keys($this->report['columns']);
        $rows = [];

        foreach ($this->report['rows'] as $row) {
            $rows[] = array_map(fn ($key) => $row[$key] ?? '', $keys);
        }

        if ($this->report['totals'] !== []) {
            $totalRow = [];
            foreach ($keys as $index => $key) {
                $totalRow[] = $index === 0
                    ? 'Total'
                    : ($this->report['totals'][$key] ?? '');
            }
            $rows[] = $totalRow;
        }

        return $rows;
    }

    public function title(): string
    {
        return mb_substr($this->report['definition']['title'], 0, 31);
    }
}
