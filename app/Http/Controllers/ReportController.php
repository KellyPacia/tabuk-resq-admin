<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\MonthlyReport;
use App\Models\PcrPatient;
use App\Models\PrintExportAudit;
use App\Support\ReportBuilder;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Response as ResponseFacade;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

class ReportController extends Controller
{
    private ReportBuilder $builder;

    public function __construct(ReportBuilder $builder)
    {
        $this->builder = $builder;
    }

    public function index(Request $request): Response
    {
        $reports = MonthlyReport::query()
            ->latest('period_start')
            ->paginate(10)
            ->through(function (MonthlyReport $report): array {
                $totals = $this->totalsFor($report);

                return [
                    'id' => $report->id,
                    'title' => $report->title,
                    'type' => $report->report_type ?? 'monthly',
                    'period' => $report->period_start->format('M j').' - '.$report->period_end->format('M j, Y'),
                    'incidents' => $totals['incidents'],
                    'patients' => $totals['patients'],
                    'resolved' => $totals['resolved'],
                    'preparedBy' => $report->prepared_by,
                    'status' => $report->status,
                ];
            });

        return Inertia::render('reports/index', [
            'reports' => $reports,
            'stats' => [
                'total' => MonthlyReport::query()->count(),
                'approved' => MonthlyReport::query()->where('status', 'approved')->count(),
                'drafts' => MonthlyReport::query()->where('status', 'draft')->count(),
            ],
        ]);
    }

    public function generate(Request $request)
    {
        $validated = $request->validate([
            'type' => ['required', 'in:monthly,annual'],
            'month' => ['nullable', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2020,2100'],
        ]);

        $type = $validated['type'];
        if ($type === 'monthly') {
            if (empty($validated['month'])) {
                return back()->withErrors(['month' => 'Month is required for monthly reports.']);
            }
            $start = Carbon::create((int) $validated['year'], (int) $validated['month'], 1)->startOfMonth();
            $end = $start->copy()->endOfMonth();
            $title = 'Monthly Report - '.$start->format('F Y');
        } else {
            $start = Carbon::create((int) $validated['year'], 1, 1)->startOfYear();
            $end = $start->copy()->endOfYear();
            $title = 'Annual Report - '.$validated['year'];
        }

        $report = MonthlyReport::create([
            'title' => $title,
            'report_type' => $type,
            'period_start' => $start->toDateString(),
            'period_end' => $end->toDateString(),
            'prepared_by' => $request->user()?->name,
            'generated_by' => $request->user()?->id,
            'status' => 'draft',
        ]);

        $this->logAudit($request, 'generate', 'report', $report->id, 'html');

        return redirect()->route('reports.show', ['current_team' => $request->route('current_team'), 'report' => $report->id]);
    }

    public function show(Request $request)
    {
        $report = MonthlyReport::query()->findOrFail($request->route('report'));
        $data = $this->reportData($report);

        return Inertia::render('reports/show', [
            'report' => $data,
        ]);
    }

    public function print(Request $request)
    {
        $report = MonthlyReport::query()->findOrFail($request->route('report'));
        $data = $this->reportData($report);
        $this->logAudit($request, 'print', 'report', $report->id, 'html');

        return view('reports.print', ['data' => $data]);
    }

    public function pdf(Request $request)
    {
        $report = MonthlyReport::query()->findOrFail($request->route('report'));
        $data = $this->reportData($report);
        $this->logAudit($request, 'download_pdf', 'report', $report->id, 'pdf');

        $pdf = Pdf::loadView('reports.print', ['data' => $data]);

        return $pdf->download('report-'.$report->id.'.pdf');
    }

    public function excel(Request $request)
    {
        $report = MonthlyReport::query()->findOrFail($request->route('report'));
        $data = $this->reportData($report);
        $this->logAudit($request, 'download_excel', 'report', $report->id, 'xlsx');

        $filename = 'report-'.$report->id.'.xlsx';
        $writer = new Writer;
        $writer->openToFile(storage_path('app/'.$filename));
        // summary
        $writer->addRow(Row::fromValues(['Summary']));
        foreach ($data['summary'] as $k => $v) {
            $writer->addRow(Row::fromValues([$k, $v]));
        }
        $writer->addRow(Row::fromValues([]));
        $writer->addRow(Row::fromValues(['Accident type', 'Count', 'Percentage', 'Patients', 'Minor', 'Serious', 'Life threatening']));
        foreach ($data['by_accident_type'] as $row) {
            $writer->addRow(Row::fromValues([$row['label'], $row['count'], $row['percentage'], $row['patients'], $row['minor'], $row['serious'], $row['life_threatening']]));
        }
        $writer->close();

        return ResponseFacade::download(storage_path('app/'.$filename))->deleteFileAfterSend(true);
    }

    private function reportData(MonthlyReport $report): array
    {
        $start = Carbon::parse($report->period_start);
        $end = Carbon::parse($report->period_end);
        $type = $report->report_type ?? 'monthly';

        $previousYearTotal = null;
        if ($type === 'annual') {
            $prevStart = $start->copy()->subYear();
            $prevEnd = $end->copy()->subYear();
            $previousYearTotal = Incident::query()
                ->whereBetween('reported_at', [$prevStart->copy()->startOfDay(), $prevEnd->copy()->endOfDay()])
                ->count();
            if ($previousYearTotal === 0) {
                $previousYearTotal = null;
            }
        }

        $payload = $this->builder->build($type, $start, $end, $previousYearTotal);
        $payload['report'] = [
            'id' => $report->id,
            'type' => $type,
            'title' => $report->title,
            'period' => $start->format('M j, Y').' - '.$end->format('M j, Y'),
            'generated_by' => $report->prepared_by,
            'generated_at' => $report->created_at?->toIso8601String(),
        ];

        return $payload;
    }

    private function totalsFor(MonthlyReport $report): array
    {
        $totals = Incident::query()
            ->whereBetween('reported_at', [
                $report->period_start->copy()->startOfDay(),
                $report->period_end->copy()->endOfDay(),
            ])
            ->selectRaw('count(*) as incidents')
            ->selectRaw('coalesce(sum(coalesce(casualties_count, patients_count)), 0) as patients')
            ->selectRaw("sum(case when status = 'resolved' then 1 else 0 end) as resolved")
            ->first();

        // Incidents that recorded neither figure fall back to the patients
        // listed on their PCR.
        $pcrFallback = PcrPatient::query()
            ->join('pcr_reports', 'pcr_reports.id', '=', 'pcr_patients.pcr_report_id')
            ->join('incidents', 'incidents.id', '=', 'pcr_reports.incident_id')
            ->whereBetween('incidents.reported_at', [
                $report->period_start->copy()->startOfDay(),
                $report->period_end->copy()->endOfDay(),
            ])
            ->whereNull('incidents.casualties_count')
            ->whereNull('incidents.patients_count')
            ->count();

        return [
            'incidents' => (int) $totals->incidents,
            'patients' => (int) $totals->patients + $pcrFallback,
            'resolved' => (int) $totals->resolved,
        ];
    }

    private function logAudit(Request $request, string $action, string $type, ?int $id, ?string $format): void
    {
        PrintExportAudit::create([
            'user_id' => $request->user()?->id,
            'action' => $action,
            'resource_type' => $type,
            'resource_id' => $id,
            'format' => $format,
            'ip_address' => $request->ip(),
        ]);
    }
}
