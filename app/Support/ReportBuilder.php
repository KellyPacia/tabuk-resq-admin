<?php

namespace App\Support;

use App\Models\Incident;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReportBuilder
{
    public const ACCIDENT_TYPES = [
        'motorcycle_collision' => 'Motorcycle collision',
        'vehicle_collision' => 'Vehicle collision',
        'pedestrian_hit' => 'Pedestrian hit',
        'hit_and_run' => 'Hit and run',
        'other' => 'Other',
    ];

    /**
     * Build the full report payload for a period.
     *
     * @return array<string, mixed>
     */
    public function build(string $type, Carbon $start, Carbon $end, ?int $previousYearTotal = null): array
    {
        $incidents = Incident::query()
            ->with(['barangay:id,name', 'assignee:id,name', 'pcrReport'])
            ->whereBetween('reported_at', [$start->copy()->startOfDay(), $end->copy()->endOfDay()])
            ->orderBy('reported_at')
            ->get();

        $totalIncidents = $incidents->count();
        $totalPatients = (int) $incidents->sum(fn (Incident $incident) => $incident->effectiveCasualtyCount());
        $resolved = $incidents->where('status', 'resolved')->count();
        $cancelled = $incidents->where('status', 'cancelled')->count();
        $sosCount = $incidents->where('is_sos', true)->count();

        $responseTimes = [];
        $hospitalTimes = [];
        foreach ($incidents as $incident) {
            $onScene = $incident->statusHistory()
                ->where('to_status', 'on_scene')
                ->orderBy('changed_at')
                ->value('changed_at');
            if ($onScene) {
                $responseTimes[] = $incident->reported_at->diffInMinutes(Carbon::parse($onScene));
            }
            $transported = $incident->statusHistory()
                ->where('to_status', 'transported')
                ->orderBy('changed_at')
                ->value('changed_at');
            if (! $transported) {
                // Incidents that skip transported still arrive at a hospital
                // (or are resolved) at their resolved time; fall back to it.
                $transported = $incident->statusHistory()
                    ->where('to_status', 'resolved')
                    ->orderBy('changed_at')
                    ->value('changed_at');
            }
            if ($transported) {
                $hospitalTimes[] = $incident->reported_at->diffInMinutes(Carbon::parse($transported));
            }
        }

        $avgResponse = count($responseTimes) ? round(array_sum($responseTimes) / count($responseTimes), 1) : null;
        $avgHospital = count($hospitalTimes) ? round(array_sum($hospitalTimes) / count($hospitalTimes), 1) : null;

        $byType = [];
        foreach (self::ACCIDENT_TYPES as $key => $label) {
            $subset = $incidents->where('accident_type', $key);
            $minor = $subset->where('severity', 'minor')->count();
            $serious = $subset->where('severity', 'serious')->count();
            $life = $subset->where('severity', 'life_threatening')->count();
            $byType[] = [
                'type' => $key,
                'label' => $label,
                'count' => $subset->count(),
                'percentage' => $totalIncidents > 0 ? round($subset->count() / $totalIncidents * 100, 1) : 0,
                'patients' => (int) $subset->sum(fn (Incident $incident) => $incident->effectiveCasualtyCount()),
                'minor' => $minor,
                'serious' => $serious,
                'life_threatening' => $life,
                'incidents' => $subset->map(fn (Incident $i) => [
                    'reference_no' => $i->reference_no,
                    'date' => $i->reported_at?->format('M j, Y g:i A'),
                    'barangay' => $i->barangay?->name,
                    'severity' => $i->severity,
                    'status' => $i->status,
                    'responder' => $i->assignee?->name,
                ])->values()->all(),
            ];
        }

        $bySeverity = $incidents->groupBy('severity')
            ->map(fn (Collection $g, $k) => ['severity' => $k ?: 'unspecified', 'count' => $g->count()])
            ->values()->all();

        $byBarangay = $incidents->groupBy(fn (Incident $i) => $i->barangay?->name ?? 'Unknown')
            ->map(fn (Collection $g, $k) => ['barangay' => $k, 'count' => $g->count()])
            ->sortByDesc('count')->values()->all();

        $byStatus = $incidents->groupBy('status')
            ->map(fn (Collection $g, $k) => ['status' => $k, 'count' => $g->count()])
            ->values()->all();

        $injuryCounts = [];
        foreach ($incidents as $incident) {
            $pcr = $incident->pcrReport;
            if ($pcr) {
                foreach ($pcr->patients as $patient) {
                    foreach ($patient->injuries as $injury) {
                        $injuryCounts[$injury->name] = ($injuryCounts[$injury->name] ?? 0) + 1;
                    }
                }
            }
        }
        $byInjuryType = collect($injuryCounts)
            ->map(fn ($c, $n) => ['injury' => $n, 'count' => $c])
            ->sortByDesc('count')->values()->all();

        $payload = [
            'type' => $type,
            'period' => ['start' => $start->toDateString(), 'end' => $end->toDateString()],
            'summary' => [
                'total_incidents' => $totalIncidents,
                'total_patients' => $totalPatients,
                'resolved' => $resolved,
                'cancelled' => $cancelled,
                'sos_count' => $sosCount,
                'avg_response_time' => $avgResponse,
                'avg_time_to_hospital' => $avgHospital,
            ],
            'by_accident_type' => $byType,
            'by_severity' => $bySeverity,
            'by_barangay' => $byBarangay,
            'by_status' => $byStatus,
            'by_injury_type' => $byInjuryType,
        ];

        if ($type === 'annual') {
            $monthly = [];
            for ($m = 1; $m <= 12; $m++) {
                $monthIncidents = $incidents->filter(fn (Incident $i) => (int) $i->reported_at?->format('n') === $m);
                $row = ['month' => Carbon::create($start->year, $m, 1)->format('M')];
                foreach (array_keys(self::ACCIDENT_TYPES) as $key) {
                    $row[$key] = $monthIncidents->where('accident_type', $key)->count();
                }
                $row['total'] = $monthIncidents->count();
                $monthly[] = $row;
            }
            $busiestMonth = collect($monthly)->sortByDesc('total')->first();
            $busiestBarangay = collect($byBarangay)->first();
            $yoy = null;
            if ($previousYearTotal !== null && $previousYearTotal > 0) {
                $yoy = round(($totalIncidents - $previousYearTotal) / $previousYearTotal * 100, 1);
            }
            $payload['annual'] = [
                'monthly' => $monthly,
                'busiest_month' => $busiestMonth['month'] ?? null,
                'busiest_month_count' => $busiestMonth['total'] ?? 0,
                'busiest_barangay' => $busiestBarangay['barangay'] ?? null,
                'busiest_barangay_count' => $busiestBarangay['count'] ?? 0,
                'previous_year_total' => $previousYearTotal,
                'yoy_change' => $yoy,
            ];
        }

        return $payload;
    }
}
