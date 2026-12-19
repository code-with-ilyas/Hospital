<?php

namespace App\Http\Controllers;

use App\Exports\ReportExport;
use App\Models\Department;
use App\Models\Doctor;
use App\Models\Setting;
use App\Services\ReportService;
use App\Support\AuditLogger;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Phase 7 Reports Center. Every screen/export runs through
 * ReportService::run() so the table, PDF, Excel and print view always
 * show identical rows and totals.
 *
 * Access: reports.view opens the center; each report additionally needs
 * its module permission, and financial reports are restricted to
 * Super Admin / Hospital Administrator / Accountant (billing.manage).
 * Exports additionally need reports.export.
 */
class ReportsController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function index(): View
    {
        return view('reports.index', [
            'groups' => $this->reports->groupedCatalog(auth()->user()),
            'canExport' => auth()->user()->can('reports.export'),
        ]);
    }

    public function analytics(): View
    {
        $analytics = $this->reports->analytics();

        return view('reports.analytics', [
            'kpis' => $analytics['kpis'],
            'charts' => $analytics['charts'],
        ]);
    }

    public function show(Request $request, string $report): View
    {
        $def = $this->authorizeReport($request, $report);
        $result = $this->reports->run($report, $request->only(['from', 'to', 'department_id', 'doctor_id']));

        $perPage = 10;
        $page = max(1, (int) $request->input('page', 1));
        $rows = collect($result['rows']);
        $paginator = new LengthAwarePaginator(
            $rows->forPage($page, $perPage)->values(),
            $rows->count(),
            $perPage,
            $page,
            ['path' => $request->url(), 'query' => $request->query()],
        );

        return view('reports.show', [
            'report' => $result,
            'rows' => $paginator,
            'departments' => Department::active()->orderBy('name')->get(),
            'doctors' => Doctor::active()->orderBy('name')->get(),
            'canExport' => $this->reports->canExport($request->user(), $def),
        ]);
    }

    public function print(Request $request, string $report): View
    {
        $this->authorizeReport($request, $report);
        $result = $this->reports->run($report, $request->only(['from', 'to', 'department_id', 'doctor_id']));

        AuditLogger::log('reports.printed', null, "Report printed: {$result['definition']['title']} ({$result['filter_summary']})");

        return view('reports.print', $this->branding($result) + ['report' => $result]);
    }

    public function pdf(Request $request, string $report): Response
    {
        $this->authorizeExport($request, $report);
        $result = $this->reports->run($report, $request->only(['from', 'to', 'department_id', 'doctor_id']));

        AuditLogger::log('reports.exported', null, "Report PDF exported: {$result['definition']['title']} ({$result['filter_summary']})");

        $pdf = Pdf::loadView('reports.pdf', $this->branding($result) + ['report' => $result])
            ->setPaper('a4', count($result['columns']) > 6 ? 'landscape' : 'portrait');

        return $pdf->download('report-'.$report.'-'.now()->format('Ymd-His').'.pdf');
    }

    public function excel(Request $request, string $report): BinaryFileResponse
    {
        $this->authorizeExport($request, $report);
        $result = $this->reports->run($report, $request->only(['from', 'to', 'department_id', 'doctor_id']));

        AuditLogger::log('reports.exported', null, "Report Excel exported: {$result['definition']['title']} ({$result['filter_summary']})");

        return Excel::download(
            new ReportExport($result),
            'report-'.$report.'-'.now()->format('Ymd-His').'.xlsx',
        );
    }

    private function authorizeReport(Request $request, string $report): array
    {
        $def = $this->reports->definition($report);
        abort_unless($def, 404);
        abort_unless($this->reports->canView($request->user(), $def), 403, 'You do not have access to this report.');

        return $def;
    }

    private function authorizeExport(Request $request, string $report): array
    {
        $def = $this->authorizeReport($request, $report);
        abort_unless($request->user()->can('reports.export'), 403, 'You do not have permission to export reports.');

        return $def;
    }

    /** Hospital branding shared by the PDF + print views. */
    private function branding(array $result): array
    {
        return [
            'hospitalName' => Setting::get('hospital_name'),
            'tagline' => Setting::get('tagline'),
            'address' => Setting::get('address'),
            'phone' => Setting::get('phone'),
            'logoUrl' => Setting::logoUrl(),
            'generatedBy' => auth()->user()?->name ?? 'System',
        ];
    }
}
