<?php

namespace App\Http\Controllers;

use App\Models\PcrPatient;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class RemarksController extends Controller
{
    /**
     * Triage tags a patient care report can carry.
     *
     * @var list<string>
     */
    private const TAGS = ['red', 'yellow', 'green', 'black'];

    /**
     * Show the remarks recorded on patient care reports, newest first.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'tag' => (string) $request->query('tag', ''),
        ];

        $remarks = PcrPatient::query()
            ->whereNotNull('remarks')
            ->where('remarks', '!=', '')
            ->with([
                'report:id,incident_id,date_of_incident,tag,team_id',
                'report.incident:id,reference_no,scene_location',
                'report.team:id,name',
            ])
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $term = '%'.Str::lower($filters['search']).'%';

                $query->where(function ($query) use ($term): void {
                    $query->whereRaw('LOWER(name) LIKE ?', [$term])
                        ->orWhereHas('report.incident', fn ($query) => $query->whereRaw('LOWER(reference_no) LIKE ?', [$term]))
                        ->orWhereHas('report.team', fn ($query) => $query->whereRaw('LOWER(name) LIKE ?', [$term]));
                });
            })
            ->when(
                in_array($filters['tag'], self::TAGS, true),
                fn ($query) => $query->whereHas('report', fn ($query) => $query->where('tag', $filters['tag'])),
            )
            ->latest('id')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (PcrPatient $patient): array => [
                'id' => $patient->id,
                'patientName' => $patient->name,
                'age' => $patient->age,
                'gender' => $patient->gender,
                'condition' => $patient->condition_status,
                'referenceNo' => $patient->report?->incident?->reference_no,
                'location' => $patient->report?->incident?->scene_location,
                'incidentDate' => $patient->report?->date_of_incident?->format('M j, Y'),
                'team' => $patient->report?->team?->name,
                'tag' => $patient->report?->tag,
                'remarks' => $patient->remarks,
                'refusedEvaluation' => (bool) $patient->refused_evaluation,
                'refusedTreatment' => (bool) $patient->refused_treatment,
                'refusedTransport' => (bool) $patient->refused_transport,
            ]);

        $withRemarks = fn () => PcrPatient::query()
            ->whereNotNull('remarks')
            ->where('remarks', '!=', '');

        return Inertia::render('remarks/index', [
            'remarks' => $remarks,
            'filters' => $filters,
            'tags' => self::TAGS,
            'stats' => [
                'total' => $withRemarks()->count(),
                'incidents' => $withRemarks()->distinct()->count('pcr_report_id'),
                'refusals' => $withRemarks()
                    ->where(fn ($query) => $query
                        ->where('refused_evaluation', true)
                        ->orWhere('refused_treatment', true)
                        ->orWhere('refused_transport', true))
                    ->count(),
            ],
        ]);
    }
}
