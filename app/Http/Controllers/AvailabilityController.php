<?php

namespace App\Http\Controllers;

use App\Models\Ambulance;
use App\Models\Incident;
use App\Models\ResponderTeam;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class AvailabilityController extends Controller
{
    /**
     * Statuses where a responder team is out in the field.
     *
     * @var list<string>
     */
    private const ACTIVE_STATUSES = ['dispatched', 'en_route', 'on_scene', 'transported'];

    /**
     * Show which teams and ambulances are free, on a mission, or off duty.
     */
    public function index(): Response
    {
        $currentIncidents = Incident::query()
            ->whereIn('status', self::ACTIVE_STATUSES)
            ->whereNotNull('team_id')
            ->orderByDesc('reported_at')
            ->get()
            ->keyBy('team_id');

        $lastDispatch = Incident::query()
            ->whereNotNull('team_id')
            ->groupBy('team_id')
            ->selectRaw('team_id, max(reported_at) as last_reported')
            ->pluck('last_reported', 'team_id');

        $teams = ResponderTeam::query()
            ->with('ambulance:id,unit_name,plate_no,status')
            ->orderBy('name')
            ->get()
            ->map(function (ResponderTeam $team) use ($currentIncidents, $lastDispatch): array {
                $incident = $currentIncidents->get($team->id);

                return [
                    'id' => $team->id,
                    'name' => $team->name,
                    'status' => $team->status,
                    'ambulance' => $team->ambulance?->unit_name,
                    'plateNo' => $team->ambulance?->plate_no,
                    'ambulanceStatus' => $team->ambulance?->status,
                    'currentIncident' => $incident ? [
                        'referenceNo' => $incident->reference_no,
                        'status' => $incident->status,
                        'reportedAt' => $incident->reported_at?->toIso8601String(),
                    ] : null,
                    'lastDispatch' => isset($lastDispatch[$team->id])
                        ? Carbon::parse($lastDispatch[$team->id])->toIso8601String()
                        : null,
                ];
            });

        return Inertia::render('availability/index', [
            'teams' => $teams,
            'stats' => [
                'available' => ResponderTeam::query()->where('status', 'available')->count(),
                'onMission' => ResponderTeam::query()->where('status', 'on_mission')->count(),
                'offDuty' => ResponderTeam::query()->where('status', 'off_duty')->count(),
                'ambulancesAvailable' => Ambulance::query()->where('status', 'available')->count(),
            ],
        ]);
    }
}
