<?php

namespace App\Http\Controllers;

use App\Models\Barangay;
use App\Models\Incident;
use App\Models\IncidentDeletionAudit;
use App\Models\IncidentPhoto;
use App\Models\PcrCrew;
use App\Models\PcrPatient;
use App\Models\PcrVitalSign;
use App\Models\PrintExportAudit;
use App\Models\User;
use App\Support\IncidentMedia;
use App\Support\Push\IncidentNotifier;
use App\Support\SuggestedEquipment;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer as XlsxWriter;
use Symfony\Component\HttpFoundation\StreamedResponse;

class IncidentController extends Controller
{
    /**
     * Statuses that still need attention from the operations centre.
     *
     * @var list<string>
     */
    private const ACTIVE_STATUSES = ['new', 'verified', 'dispatched', 'en_route', 'on_scene', 'transported'];

    /**
     * Statuses an incident report can hold, in dispatch order.
     *
     * @var list<string>
     */
    private const STATUSES = ['new', 'verified', 'dispatched', 'en_route', 'on_scene', 'transported', 'resolved', 'cancelled'];

    /**
     * Severities recorded on an incident report.
     *
     * @var list<string>
     */
    private const SEVERITIES = ['minor', 'serious', 'life_threatening'];

    /**
     * Accident types a report can be filed under.
     *
     * @var list<string>
     */
    private const ACCIDENT_TYPES = ['motorcycle_collision', 'vehicle_collision', 'pedestrian_hit', 'hit_and_run', 'other'];

    /**
     * Incident categories used by the monthly reports.
     *
     * @var list<string>
     */
    private const CATEGORIES = ['road_accident', 'medical', 'other'];

    /**
     * Where the report came from.
     *
     * @var list<string>
     */
    private const SOURCES = ['concerned_citizen', 'walk_in', 'emergency_response', 'other'];

    /**
     * Tabuk City centre, used when the barangay has no coordinates on file.
     */
    private const DEFAULT_LATITUDE = 17.4136;

    private const DEFAULT_LONGITUDE = 121.4444;

    /**
     * Show the searchable, paginated incident report table.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'status' => (string) $request->query('status', ''),
            'severity' => (string) $request->query('severity', ''),
        ];

        $onDuty = User::onDutyNames();
        $onDutyStaff = User::query()
            ->whereIn('role', User::RESPONDER_ROLES)
            ->where('responder_status', User::RESPONDER_STATUS_APPROVED)
            ->where('on_duty', true)
            ->where('duty_status', '!=', 'off_duty')
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
            ]);

        $incidents = Incident::query()
            ->with(['barangay:id,name', 'assignee:id,name'])
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $term = '%'.Str::lower($filters['search']).'%';

                $query->where(function ($query) use ($term): void {
                    $query->whereRaw('LOWER(reference_no) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(scene_location) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(caller_name) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(caller_phone) LIKE ?', [$term]);
                });
            })
            ->when(
                in_array($filters['status'], self::STATUSES, true),
                fn ($query) => $query->where('status', $filters['status']),
            )
            ->when(
                in_array($filters['severity'], self::SEVERITIES, true),
                fn ($query) => $query->where('severity', $filters['severity']),
            )
            ->latest('reported_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Incident $incident): array => [
                'id' => $incident->id,
                'referenceNo' => $incident->reference_no,
                'accidentType' => $incident->accident_type,
                'severity' => $incident->severity,
                'status' => $incident->status,
                'isSos' => (bool) $incident->is_sos,
                'location' => $incident->scene_location ?: $incident->barangay?->name,
                'barangay' => $incident->barangay?->name,
                'assignee' => $incident->assignee?->name,
                'callerName' => $incident->caller_name,
                'patients' => $incident->patients_count,
                'casualties' => $incident->casualties_count,
                'reportsCount' => (int) ($incident->reports_count ?? 1),
                'reportedAt' => $incident->reported_at?->toIso8601String(),
            ]);

        return Inertia::render('incidents/index', [
            'incidents' => $incidents,
            'filters' => $filters,
            'onDuty' => $onDuty,
            'onDutyStaff' => $onDutyStaff,
            'statuses' => self::STATUSES,
            'severities' => self::SEVERITIES,
            'stats' => [
                'total' => Incident::query()->count(),
                'active' => Incident::query()->whereIn('status', self::ACTIVE_STATUSES)->count(),
                'resolved' => Incident::query()->where('status', 'resolved')->count(),
            ],
        ]);
    }

    /**
     * Everything the operations centre needs about one report: the full story,
     * the attachments and the kit the crew should carry.
     */
    public function show(Request $request): Response
    {
        $incident = Incident::query()
            ->with(['barangay:id,name', 'assignee:id,name,phone', 'hospital', 'statusHistory.user:id,name', 'documentationPhotos.uploader'])
            ->findOrFail($request->route('incident'));

        // Only roles that may view PCRs get the relation eager-loaded/exposed.
        $user = $request->user();
        $canViewPcr = $user !== null && $user->role === 'admin';

        if ($canViewPcr) {
            $incident->load(['pcrReport.patients.vitalSigns', 'pcrReport.patients.injuries', 'pcrReport.patients.interventions', 'pcrReport.crew.user', 'pcrReport.endorsedHospital', 'pcrReport.ambulance', 'pcrReport.team']);
        }

        $currentTeam = $request->route('current_team');

        return Inertia::render('incidents/show', [
            'incident' => [
                'id' => $incident->id,
                'referenceNo' => $incident->reference_no,
                'accidentType' => $incident->accident_type,
                'severity' => $incident->severity,
                'status' => $incident->status,
                'isSos' => (bool) $incident->is_sos,
                'reportsCount' => (int) ($incident->reports_count ?? 1),
                'casualtiesCount' => $incident->casualties_count,
                'pcrPatientsCount' => $canViewPcr ? $incident->pcrReport?->patients->count() : null,
                'description' => $incident->cause_of_incident,
                'voiceTranscript' => $incident->voice_transcript,
                'location' => $incident->scene_location ?: $incident->barangay?->name,
                'barangay' => $incident->barangay?->name,
                'callerName' => $incident->caller_name,
                'callerPhone' => $incident->caller_phone,
                'reportedAt' => $incident->reported_at?->toIso8601String(),
                'responder' => $incident->assignee?->name,
                'responderPhone' => $incident->assignee?->phone,
                'hospital' => $incident->hospital?->name,
                'photoUrl' => $incident->photo_path === null
                    ? null
                    : route('incidents.photo', ['current_team' => $currentTeam, 'incident' => $incident->id]),
                'voiceUrl' => $incident->voice_audio_path === null
                    ? null
                    : route('incidents.voice', ['current_team' => $currentTeam, 'incident' => $incident->id]),
                'suggestedEquipment' => SuggestedEquipment::for($incident->accident_type, $incident->severity),
                'timeline' => $incident->statusHistory
                    ->map(fn ($entry): array => [
                        'status' => $entry->to_status,
                        'note' => $entry->note,
                        'changedAt' => $entry->changed_at?->toIso8601String(),
                        'by' => $entry->user?->name,
                    ])
                    ->values(),
                'pcr' => $canViewPcr ? $this->pcrPayload($incident) : null,
                'documentationPhotos' => $incident->documentationPhotos
                    ->map(fn (IncidentPhoto $photo): array => [
                        'id' => $photo->id,
                        'url' => '/storage/'.$photo->path,
                        'caption' => $photo->caption,
                        'takenAt' => $photo->taken_at?->toIso8601String(),
                        'uploadedBy' => $photo->uploader?->name,
                        'createdAt' => $photo->created_at?->toIso8601String(),
                    ])
                    ->values()
                    ->all(),
            ],
        ] + ['pcr' => $canViewPcr ? $this->pcrPayload($incident) : null]);
    }

    /**
     * Stream the report photo to the operations centre.
     */
    public function photo(Request $request): StreamedResponse
    {
        return IncidentMedia::response(
            Incident::query()->findOrFail($request->route('incident')),
            'photo_path',
        );
    }

    /**
     * Stream the caller's voice recording to the operations centre.
     */
    public function voice(Request $request): StreamedResponse
    {
        return IncidentMedia::response(
            Incident::query()->findOrFail($request->route('incident')),
            'voice_audio_path',
        );
    }

    /**
     * Show the new report form along with the latest reports on file.
     */
    public function create(): Response
    {
        $onDuty = User::onDutyNames();

        $recent = Incident::query()
            ->with(['barangay:id,name'])
            ->latest('reported_at')
            ->limit(8)
            ->get()
            ->map(fn (Incident $incident): array => [
                'id' => $incident->id,
                'referenceNo' => $incident->reference_no,
                'accidentType' => $incident->accident_type,
                'severity' => $incident->severity,
                'status' => $incident->status,
                'location' => $incident->scene_location,
                'barangay' => $incident->barangay?->name,
                'onDuty' => $onDuty,
                'reportedAt' => $incident->reported_at?->toIso8601String(),
            ]);

        return Inertia::render('incidents/create', [
            'barangays' => Barangay::query()->orderBy('name')->get(['id', 'name']),
            'accidentTypes' => self::ACCIDENT_TYPES,
            'severities' => self::SEVERITIES,
            'categories' => self::CATEGORIES,
            'sources' => self::SOURCES,
            'recent' => $recent,
        ]);
    }

    /**
     * Store a newly filed incident report.
     */
    public function store(Request $request): RedirectResponse
    {
        $currentTeam = $request->route('current_team');

        $validated = $request->validate([
            'caller_name' => ['required', 'string', 'max:255'],
            'caller_phone' => ['nullable', 'string', 'max:20'],
            'source' => ['nullable', Rule::in(self::SOURCES)],
            'incident_category' => ['required', Rule::in(self::CATEGORIES)],
            'concern' => ['nullable', 'string', 'max:255'],
            'accident_type' => ['required', Rule::in(self::ACCIDENT_TYPES)],
            'cause_of_incident' => ['nullable', 'string', 'max:255'],
            'severity' => ['required', Rule::in(self::SEVERITIES)],
            'barangay_id' => ['nullable', 'integer', 'exists:barangays,id'],
            'scene_location' => ['required', 'string', 'max:255'],
            'patients_count' => ['nullable', 'integer', 'min:0', 'max:99'],
            'is_sos' => ['nullable', 'boolean'],
        ]);

        $barangay = isset($validated['barangay_id'])
            ? Barangay::query()->find($validated['barangay_id'])
            : null;

        $incident = Incident::create([
            ...$validated,
            'concern' => $validated['concern'] ?? 'Road accident',
            'reference_no' => Incident::nextReferenceNo(),
            'reporter_id' => $request->user()?->id,
            'status' => 'new',
            'is_sos' => $request->boolean('is_sos'),
            'latitude' => $barangay?->latitude ?? self::DEFAULT_LATITUDE,
            'longitude' => $barangay?->longitude ?? self::DEFAULT_LONGITUDE,
            'reported_at' => now(),
        ]);

        IncidentNotifier::newIncident($incident);

        return to_route('incidents.create', ['current_team' => $currentTeam])
            ->with('success', 'Report '.$incident->reference_no.' has been filed.');
    }

    /**
     * Dispatch an incident to a responder who is on duty right now.
     */
    public function dispatch(Request $request): RedirectResponse
    {
        $incident = Incident::query()->findOrFail($request->route('incident'));

        $validated = $request->validate([
            'assigned_user_id' => ['required', 'integer', 'exists:users,id'],
        ]);

        $responder = User::query()
            ->whereKey($validated['assigned_user_id'])
            ->whereIn('role', User::RESPONDER_ROLES)
            ->where('responder_status', User::RESPONDER_STATUS_APPROVED)
            ->where('is_active', true)
            ->where('on_duty', true)
            ->where('duty_status', '!=', 'off_duty')
            ->first();

        if (! $responder) {
            throw ValidationException::withMessages([
                'assigned_user_id' => __('Choose a responder who is on duty right now.'),
            ]);
        }

        $fromStatus = $incident->status;

        $incident->update([
            'assigned_user_id' => $responder->id,
            'status' => in_array($incident->status, ['new', 'verified'], true)
                ? 'dispatched'
                : $incident->status,
            'dispatched_at' => now(),
        ]);

        if ($fromStatus !== $incident->status) {
            $incident->recordStatusChange(
                $fromStatus,
                $incident->status,
                $request->user()?->id,
                'Dispatched to '.$responder->name.' from the dashboard.',
            );
        }

        return back()->with(
            'success',
            'Report '.$incident->reference_no.' dispatched to '.$responder->name.'.',
        );
    }

    /**
     * Update the casualty figure recorded on a report from the dashboard.
     */
    public function updateCasualties(Request $request): RedirectResponse
    {
        $incident = Incident::query()->findOrFail($request->route('incident'));

        $validated = $request->validate([
            'casualties_count' => ['required', 'integer', 'min:0', 'max:99'],
        ]);

        $incident->update(['casualties_count' => (int) $validated['casualties_count']]);

        $incident->recordStatusChange(
            $incident->status,
            $incident->status,
            $request->user()?->id,
            'Casualties updated: '.$validated['casualties_count'],
        );

        return back()->with('success', 'Casualties updated to '.$validated['casualties_count'].'.');
    }

    /**
     * Print-optimized PCR page.
     */
    public function pcrPrint(Request $request): View
    {
        $incident = Incident::query()
            ->with(['barangay:id,name', 'assignee:id,name,phone', 'hospital', 'pcrReport.patients.vitalSigns', 'pcrReport.patients.injuries', 'pcrReport.patients.interventions', 'pcrReport.crew.user', 'pcrReport.endorsedHospital', 'pcrReport.ambulance', 'pcrReport.team'])
            ->findOrFail($request->route('incident'));

        $this->logAudit($request, 'print', 'pcr', $incident->id, 'html');

        return view('incidents.pcr-print', ['incident' => $incident]);
    }

    public function pcrPdf(Request $request)
    {
        $incident = Incident::query()
            ->with(['barangay:id,name', 'assignee:id,name,phone', 'hospital', 'pcrReport.patients.vitalSigns', 'pcrReport.patients.injuries', 'pcrReport.patients.interventions', 'pcrReport.crew.user', 'pcrReport.endorsedHospital', 'pcrReport.ambulance', 'pcrReport.team'])
            ->findOrFail($request->route('incident'));

        $this->logAudit($request, 'download_pdf', 'pcr', $incident->id, 'pdf');

        $pdf = Pdf::loadView('incidents.pcr-print', ['incident' => $incident]);

        return $pdf->download('pcr-'.$incident->reference_no.'.pdf');
    }

    /**
     * Single incident report print page.
     */
    public function reportPrint(Request $request): View
    {
        $incident = Incident::query()
            ->with(['barangay:id,name', 'assignee:id,name,phone', 'hospital', 'statusHistory.user:id,name', 'documentationPhotos.uploader'])
            ->findOrFail($request->route('incident'));

        $this->logAudit($request, 'print', 'incident', $incident->id, 'html');

        return view('incidents.report-print', ['incident' => $incident, 'currentTeam' => $request->route('current_team')]);
    }

    public function reportPdf(Request $request)
    {
        $incident = Incident::query()
            ->with(['barangay:id,name', 'assignee:id,name,phone', 'hospital', 'statusHistory.user:id,name', 'documentationPhotos.uploader'])
            ->findOrFail($request->route('incident'));

        $this->logAudit($request, 'download_pdf', 'incident', $incident->id, 'pdf');

        $pdf = Pdf::loadView('incidents.report-print', ['incident' => $incident, 'currentTeam' => $request->route('current_team')]);

        return $pdf->download('incident-'.$incident->reference_no.'.pdf');
    }

    /**
     * Export filtered incidents list.
     */
    public function export(Request $request)
    {
        $format = $request->query('format', 'csv');

        $query = Incident::query()
            ->with(['barangay:id,name', 'assignee:id,name'])
            ->when($request->filled('date_from'), fn ($q) => $q->whereDate('reported_at', '>=', $request->query('date_from')))
            ->when($request->filled('date_to'), fn ($q) => $q->whereDate('reported_at', '<=', $request->query('date_to')))
            ->when($request->filled('accident_type'), fn ($q) => $q->where('accident_type', $request->query('accident_type')))
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('severity'), fn ($q) => $q->where('severity', $request->query('severity')))
            ->when($request->filled('barangay'), fn ($q) => $q->whereHas('barangay', fn ($b) => $b->where('name', $request->query('barangay'))))
            ->latest('reported_at');

        $incidents = $query->get();

        $this->logAudit($request, 'export', 'incidents_list', null, $format);

        if ($format === 'xlsx') {
            $filename = 'incidents-export.xlsx';
            $writer = new XlsxWriter;
            $writer->openToFile(storage_path('app/'.$filename));
            $writer->addRow(Row::fromValues(['Reference', 'Date', 'Barangay', 'Accident type', 'Severity', 'Status', 'Patients', 'Responder']));
            foreach ($incidents as $incident) {
                $writer->addRow(Row::fromValues([
                    $incident->reference_no,
                    $incident->reported_at?->format('Y-m-d H:i'),
                    $incident->barangay?->name,
                    $incident->accident_type,
                    $incident->severity,
                    $incident->status,
                    $incident->patients_count,
                    $incident->assignee?->name,
                ]));
            }
            $writer->close();

            return \Illuminate\Support\Facades\Response::download(storage_path('app/'.$filename))->deleteFileAfterSend(true);
        }

        $filename = 'incidents-export.csv';
        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ];

        $callback = function () use ($incidents) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, ['Reference', 'Date', 'Barangay', 'Accident type', 'Severity', 'Status', 'Patients', 'Responder']);
            foreach ($incidents as $incident) {
                fputcsv($handle, [
                    $incident->reference_no,
                    $incident->reported_at?->format('Y-m-d H:i'),
                    $incident->barangay?->name,
                    $incident->accident_type,
                    $incident->severity,
                    $incident->status,
                    $incident->patients_count,
                    $incident->assignee?->name,
                ]);
            }
            fclose($handle);
        };

        return \Illuminate\Support\Facades\Response::stream($callback, 200, $headers);
    }

    /**
     * Delete one incident report and everything attached to it.
     */
    public function destroy(Request $request): RedirectResponse
    {
        $incident = Incident::query()->findOrFail($request->route('incident'));

        $this->deleteIncident($incident, $request);

        return back()->with('success', 'Report '.$incident->reference_no.' deleted.');
    }

    /**
     * Delete several incident reports selected from the admin table.
     */
    public function destroySelected(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'ids' => ['required', 'array', 'min:1'],
            'ids.*' => ['integer', 'exists:incidents,id'],
        ]);

        $incidents = Incident::query()
            ->whereIn('id', $validated['ids'])
            ->get();

        foreach ($incidents as $incident) {
            $this->deleteIncident($incident, $request);
        }

        return back()->with('success', $incidents->count().' report(s) deleted.');
    }

    /**
     * Remove one incident, its related rows, files and audit entries.
     */
    private function deleteIncident(Incident $incident, Request $request): void
    {
        $referenceNo = $incident->reference_no;
        $assignedUserId = $incident->assigned_user_id;
        $paths = array_filter([$incident->photo_path, $incident->voice_audio_path]);

        foreach (['local', 'public'] as $disk) {
            foreach ($paths as $path) {
                Storage::disk($disk)->delete($path);
            }
        }

        if ($assignedUserId !== null) {
            User::query()
                ->whereKey($assignedUserId)
                ->update([
                    'on_duty' => false,
                    'duty_started_at' => null,
                ]);
        }

        IncidentDeletionAudit::create([
            'actor_id' => $request->user()?->id,
            'incident_id' => $incident->id,
            'reference_no' => $referenceNo,
            'ip_address' => $request->ip(),
        ]);

        PrintExportAudit::create([
            'user_id' => $request->user()?->id,
            'action' => 'delete',
            'resource_type' => 'incident',
            'resource_id' => $incident->id,
            'format' => null,
            'ip_address' => $request->ip(),
        ]);

        $incident->delete();
    }

    /**
     * Serialize the patient care report for the admin incident detail page.
     *
     * @return array<string, mixed>|null
     */
    private function pcrPayload(Incident $incident): ?array
    {
        $pcr = $incident->pcrReport;

        if ($pcr === null) {
            return null;
        }

        $patients = $pcr->patients->map(function (PcrPatient $patient): array {
            return [
                'name' => $patient->name,
                'civilStatus' => $patient->civil_status,
                'age' => $patient->age,
                'gender' => $patient->gender,
                'address' => $patient->address,
                'religion' => $patient->religion,
                'conditionStatus' => $patient->condition_status,
                'signsSymptoms' => $patient->signs_symptoms,
                'allergies' => $patient->allergies,
                'medication' => $patient->medication,
                'pastHistory' => $patient->past_history,
                'lastIntake' => $patient->last_intake,
                'events' => $patient->events,
                'remarks' => $patient->remarks,
                'injuryDescription' => $patient->injury_description,
                'refusedEvaluation' => (bool) $patient->refused_evaluation,
                'refusedTreatment' => (bool) $patient->refused_treatment,
                'refusedTransport' => (bool) $patient->refused_transport,
                'refusalName' => $patient->refusal_name,
                'refusalReason' => $patient->refusal_reason,
                'refusalDatetime' => $patient->refusal_datetime?->toIso8601String(),
                'patientCellphone' => $patient->patient_cellphone,
                'witnessName' => $patient->witness_name,
                'witnessCellphone' => $patient->witness_cellphone,
                'injuries' => $patient->injuries->pluck('name')->values()->all(),
                'interventions' => $patient->interventions->map(fn ($i) => $i->name.($i->pivot->specify ? ' ('.$i->pivot->specify.')' : ''))->values()->all(),
                'vitalSigns' => $patient->vitalSigns->map(fn (PcrVitalSign $vs): array => [
                    'recordedTime' => $vs->recorded_time,
                    'bp' => $vs->bp,
                    'pulse' => $vs->pulse,
                    'respiration' => $vs->respiration,
                    'temp' => $vs->temp,
                    'spo2' => $vs->spo2,
                    'gcs' => $vs->gcs,
                    'o2Given' => $vs->o2_given,
                    'medication' => $vs->medication,
                ])->values()->all(),
            ];
        })->values()->all();

        $crew = $pcr->crew->map(fn (PcrCrew $c): array => [
            'name' => $c->name ?? $c->user?->name,
            'role' => $c->crew_role,
        ])->values()->all();

        return [
            'status' => $pcr->status,
            'statusNote' => $pcr->status_note,
            'dateOfIncident' => $pcr->date_of_incident?->format('M j, Y'),
            'timeOfCall' => $pcr->time_of_call,
            'callerName' => $pcr->caller_name,
            'concern' => $pcr->concern,
            'sceneLocation' => $pcr->scene_location,
            'vehicle' => $pcr->vehicle,
            'ambulance' => $pcr->ambulance?->unit_name,
            'team' => $pcr->team?->name,
            'timeEnRouteScene' => $pcr->time_en_route_scene,
            'timeArrivedScene' => $pcr->time_arrived_scene,
            'timeEnRouteHospital' => $pcr->time_en_route_hospital,
            'timeArrivedHospital' => $pcr->time_arrived_hospital,
            'timeEnRouteBase' => $pcr->time_en_route_base,
            'timeArrivedBase' => $pcr->time_arrived_base,
            'tag' => $pcr->tag,
            'emergencyType' => $pcr->emergency_type,
            'endorsedHospital' => $pcr->endorsedHospital?->name,
            'endorsedBy' => $pcr->endorsed_by,
            'endorsedDate' => $pcr->endorsed_date?->format('M j, Y'),
            'endorsedTime' => $pcr->endorsed_time,
            'receivedBy' => $pcr->received_by,
            'preparedBy' => $pcr->prepared_by,
            'notedByTeamLeader' => $pcr->noted_by_team_leader,
            'submittedBy' => $pcr->submittedBy?->name,
            'submittedAt' => $pcr->submitted_at?->toIso8601String(),
            'patients' => $patients,
            'crew' => $crew,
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
