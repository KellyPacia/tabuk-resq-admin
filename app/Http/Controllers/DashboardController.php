<?php

namespace App\Http\Controllers;

use App\Models\Hospital;
use App\Models\Incident;
use App\Models\InjuryType;
use App\Models\PcrReport;
use App\Models\TeamInvitation;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Statuses that still need attention from the operations centre.
     *
     * @var list<string>
     */
    private const ACTIVE_STATUSES = ['new', 'verified', 'dispatched', 'en_route', 'on_scene'];

    public function __invoke(Request $request): Response
    {
        $email = strtolower($request->user()->email);

        $pendingInvitations = TeamInvitation::query()
            ->with(['inviter', 'team'])
            ->whereRaw('LOWER(email) = ?', [$email])
            ->whereNull('accepted_at')
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>=', now()))
            ->latest()
            ->get()
            ->map(fn (TeamInvitation $invitation) => [
                'code' => $invitation->code,
                'inviterName' => $invitation->inviter->name,
                'team' => [
                    'name' => $invitation->team->name,
                    'slug' => $invitation->team->slug,
                ],
            ]);

        $monthStart = now()->startOfMonth();
        $monthEnd = now()->endOfMonth();

        return Inertia::render('dashboard', [
            'pendingInvitations' => $pendingInvitations,
            'stats' => [
                'activeSos' => Incident::query()
                    ->whereIn('status', self::ACTIVE_STATUSES)
                    ->count(),
                'awaitingResponder' => Incident::query()
                    ->whereNull('assigned_user_id')
                    ->whereIn('status', self::ACTIVE_STATUSES)
                    ->count(),
                'respondersDeployed' => User::query()
                    ->whereIn('role', User::RESPONDER_ROLES)
                    ->where('responder_status', User::RESPONDER_STATUS_APPROVED)
                    ->where('on_duty', true)
                    ->where('duty_status', '!=', 'off_duty')
                    ->where('is_active', true)
                    ->count(),
                'avgResponseMinutes' => $this->averageResponseMinutes($monthStart, $monthEnd),
                'incidentsThisMonth' => Incident::query()
                    ->whereBetween('reported_at', [$monthStart, $monthEnd])
                    ->count(),
            ],
            'incidents' => self::recentIncidents(),
            'injuries' => $this->injuryBreakdown($monthStart, $monthEnd),
            'hospitals' => $this->hospitals(),
            'onDutyStaff' => User::query()
                ->whereIn('role', User::RESPONDER_ROLES)
                ->where('responder_status', User::RESPONDER_STATUS_APPROVED)
                ->where('on_duty', true)
                ->where('duty_status', '!=', 'off_duty')
                ->where('is_active', true)
                ->orderBy('name')
                ->get(['id', 'name', 'phone', 'duty_status'])
                ->map(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'phone' => $user->phone,
                    'dutyStatus' => $user->duty_status,
                ])
                ->values()
                ->all(),
        ]);
    }

    /**
     * Average minutes from the emergency call to arriving on scene, this month.
     */
    private function averageResponseMinutes(CarbonInterface $monthStart, CarbonInterface $monthEnd): ?int
    {
        $durations = PcrReport::query()
            ->whereBetween('date_of_incident', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->whereNotNull('time_of_call')
            ->whereNotNull('time_arrived_scene')
            ->get(['time_of_call', 'time_arrived_scene'])
            ->map(fn (PcrReport $report) => Carbon::parse($report->time_of_call)
                ->diffInMinutes(Carbon::parse($report->time_arrived_scene), false))
            ->filter(fn (float $minutes) => $minutes >= 0);

        return $durations->isEmpty() ? null : (int) round($durations->average());
    }

    /**
     * Latest incidents for the live feed and the map pins.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public static function recentIncidents()
    {
        $onDuty = User::onDutyNames();

        return Incident::query()
            ->with(['barangay:id,name', 'assignee:id,name,phone,last_location_at', 'reporter:id,name,phone'])
            ->latest('reported_at')
            ->limit(8)
            ->get()
            ->map(fn (Incident $incident) => [
                'id' => $incident->id,
                'referenceNo' => $incident->reference_no,
                'accidentType' => $incident->accident_type,
                'location' => $incident->scene_location ?: $incident->barangay?->name,
                'status' => $incident->status,
                'onDuty' => $onDuty,
                'responderName' => $incident->assignee?->name,
                'responderPhone' => $incident->assignee?->phone,
                'responderLocationAt' => $incident->assignee?->last_location_at?->toIso8601String(),
                'reporterName' => $incident->reporter?->name ?? $incident->caller_name,
                'reporterPhone' => $incident->reporter?->phone ?? $incident->caller_phone,
                'reportedAt' => $incident->reported_at?->toIso8601String(),
                'isSos' => (bool) $incident->is_sos,
                'casualtiesCount' => $incident->casualties_count === null ? null : (int) $incident->casualties_count,
                'latitude' => (float) $incident->latitude,
                'longitude' => (float) $incident->longitude,
            ]);
    }

    /**
     * Injury types recorded on patient care reports this month, with percentages.
     *
     * @return Collection<int, array{name: string, count: int, percent: float}>
     */
    private function injuryBreakdown(CarbonInterface $monthStart, CarbonInterface $monthEnd)
    {
        $totals = DB::table('pcr_patient_injuries as injuries')
            ->join('pcr_patients as patients', 'patients.id', '=', 'injuries.pcr_patient_id')
            ->join('pcr_reports as reports', 'reports.id', '=', 'patients.pcr_report_id')
            ->whereBetween('reports.date_of_incident', [$monthStart->startOfDay(), $monthEnd->endOfDay()])
            ->groupBy('injuries.injury_type_id')
            ->select('injuries.injury_type_id', DB::raw('count(*) as total'))
            ->pluck('total', 'injuries.injury_type_id');

        $recorded = (int) $totals->sum();

        return InjuryType::query()
            ->orderBy('id')
            ->get(['id', 'name'])
            ->map(fn (InjuryType $type) => [
                'name' => $type->name,
                'count' => (int) ($totals[$type->id] ?? 0),
                'percent' => $recorded > 0 ? round((int) ($totals[$type->id] ?? 0) / $recorded * 100, 1) : 0.0,
            ]);
    }

    /**
     * Hospitals responders may endorse patients to.
     *
     * @return Collection<int, array{name: string, address: ?string, phone: ?string}>
     */
    private function hospitals()
    {
        return Hospital::query()
            ->active()
            ->orderBy('name')
            ->get()
            ->map(fn (Hospital $hospital) => [
                'id' => $hospital->id,
                'name' => $hospital->name,
                'address' => $hospital->address,
                'phone' => $hospital->phone,
                'latitude' => $hospital->latitude,
                'longitude' => $hospital->longitude,
            ]);
    }
}
