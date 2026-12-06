<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;

class IncidentTrendController extends Controller
{
    /**
     * Statuses that still need attention from the operations centre.
     *
     * @var list<string>
     */
    private const ACTIVE_STATUSES = ['new', 'verified', 'dispatched', 'en_route', 'on_scene', 'transported'];

    /**
     * Labels for the accident types recorded on incident reports.
     *
     * @var array<string, string>
     */
    private const ACCIDENT_LABELS = [
        'motorcycle_collision' => 'Motorcycle collision',
        'vehicle_collision' => 'Vehicle collision',
        'pedestrian_hit' => 'Pedestrian hit',
        'hit_and_run' => 'Hit and run',
        'other' => 'Other',
    ];

    /**
     * Show incident counts and breakdowns per month.
     */
    public function index(Request $request): Response
    {
        $filters = ['year' => (string) $request->query('year', '')];

        $query = Incident::query()->with('barangay:id,name');

        if (preg_match('/^\d{4}$/', $filters['year']) === 1) {
            $query->whereYear('reported_at', (int) $filters['year']);
        }

        $incidents = $query->get([
            'id',
            'reported_at',
            'status',
            'is_sos',
            'accident_type',
            'barangay_id',
            'patients_count',
            'casualties_count',
        ]);

        $months = $incidents
            ->filter(fn (Incident $incident) => $incident->reported_at !== null)
            ->groupBy(fn (Incident $incident) => $incident->reported_at->format('Y-m'))
            ->sortKeysDesc()
            ->map(fn (Collection $group, string $period): array => $this->monthRow($group, $period))
            ->values();

        $busiest = $months->sortByDesc('total')->first();

        return Inertia::render('incident-trends/index', [
            'months' => $months,
            'filters' => $filters,
            'years' => Incident::query()
                ->whereNotNull('reported_at')
                ->get(['reported_at'])
                ->map(fn (Incident $incident) => $incident->reported_at->format('Y'))
                ->unique()
                ->sortDesc()
                ->values(),
            'stats' => [
                'total' => $incidents->count(),
                'months' => $months->count(),
                'averagePerMonth' => $months->isEmpty() ? null : round($incidents->count() / $months->count(), 1),
                'busiestMonth' => $busiest['period'] ?? null,
                'busiestCount' => $busiest['total'] ?? null,
                'resolved' => $incidents->where('status', 'resolved')->count(),
            ],
        ]);
    }

    /**
     * Summarise one month of incident reports.
     *
     * @param  Collection<int, Incident>  $group
     * @return array<string, mixed>
     */
    private function monthRow(Collection $group, string $period): array
    {
        $barangays = $group
            ->groupBy(fn (Incident $incident) => $incident->barangay?->name ?? 'Unrecorded')
            ->map(fn (Collection $incidents) => $incidents->count())
            ->sortDesc();

        $types = $group
            ->groupBy('accident_type')
            ->map(fn (Collection $incidents) => $incidents->count())
            ->sortDesc();

        return [
            'period' => Carbon::createFromFormat('Y-m', $period)->format('F Y'),
            'total' => $group->count(),
            'resolved' => $group->where('status', 'resolved')->count(),
            'active' => $group->whereIn('status', self::ACTIVE_STATUSES)->count(),
            'sos' => $group->where('is_sos', true)->count(),
            'patients' => (int) $group->sum(fn (Incident $incident) => $incident->effectiveCasualtyCount()),
            'topBarangay' => $barangays->keys()->first(),
            'topAccidentType' => self::ACCIDENT_LABELS[$types->keys()->first()] ?? $types->keys()->first(),
        ];
    }
}
