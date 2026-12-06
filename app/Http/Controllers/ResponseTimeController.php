<?php

namespace App\Http\Controllers;

use App\Models\PcrReport;
use App\Models\ResponderTeam;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class ResponseTimeController extends Controller
{
    /**
     * Minutes a team is expected to take to reach the scene.
     */
    private const TARGET_MINUTES = 8;

    /**
     * Show call-to-scene response times recorded on patient care reports.
     */
    public function index(Request $request): Response
    {
        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'team' => (string) $request->query('team', ''),
        ];

        $reports = PcrReport::query()
            ->with([
                'incident:id,reference_no,scene_location,barangay_id',
                'incident.barangay:id,name',
                'team:id,name',
                'ambulance:id,unit_name',
            ])
            ->whereNotNull('time_of_call')
            ->whereNotNull('time_arrived_scene')
            ->when($filters['search'] !== '', function ($query) use ($filters): void {
                $term = '%'.Str::lower($filters['search']).'%';

                $query->whereHas('incident', function ($query) use ($term): void {
                    $query->whereRaw('LOWER(reference_no) LIKE ?', [$term])
                        ->orWhereRaw('LOWER(scene_location) LIKE ?', [$term]);
                });
            })
            ->when(
                ctype_digit($filters['team']),
                fn ($query) => $query->where('team_id', (int) $filters['team']),
            )
            ->orderByDesc('date_of_incident')
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString()
            ->through(function (PcrReport $report): array {
                $minutes = $this->responseMinutes($report);

                return [
                    'id' => $report->id,
                    'referenceNo' => $report->incident?->reference_no,
                    'location' => $report->incident?->scene_location ?: $report->incident?->barangay?->name,
                    'date' => $report->date_of_incident?->format('M j, Y'),
                    'team' => $report->team?->name,
                    'ambulance' => $report->ambulance?->unit_name,
                    'callTime' => $this->formatTime($report->time_of_call),
                    'arrivedTime' => $this->formatTime($report->time_arrived_scene),
                    'responseMinutes' => $minutes,
                    'withinTarget' => $minutes !== null && $minutes <= self::TARGET_MINUTES,
                    'tag' => $report->tag,
                ];
            });

        $minutes = PcrReport::query()
            ->whereNotNull('time_of_call')
            ->whereNotNull('time_arrived_scene')
            ->get(['time_of_call', 'time_arrived_scene'])
            ->map(fn (PcrReport $report) => $this->responseMinutes($report))
            ->filter(fn (?float $value) => $value !== null);

        return Inertia::render('response-times/index', [
            'reports' => $reports,
            'filters' => $filters,
            'teams' => ResponderTeam::query()->orderBy('name')->get(['id', 'name']),
            'stats' => [
                'recorded' => $minutes->count(),
                'averageMinutes' => $minutes->isEmpty() ? null : round($minutes->average(), 1),
                'fastestMinutes' => $minutes->isEmpty() ? null : $minutes->min(),
                'slowestMinutes' => $minutes->isEmpty() ? null : $minutes->max(),
                'withinTarget' => $minutes->filter(fn (float $value) => $value <= self::TARGET_MINUTES)->count(),
                'targetMinutes' => self::TARGET_MINUTES,
            ],
        ]);
    }

    /**
     * Minutes between the emergency call and the team arriving on scene.
     */
    private function responseMinutes(PcrReport $report): ?float
    {
        if ($report->time_of_call === null || $report->time_arrived_scene === null) {
            return null;
        }

        $minutes = Carbon::parse($report->time_of_call)
            ->diffInMinutes(Carbon::parse($report->time_arrived_scene), false);

        return $minutes < 0 ? null : round($minutes, 1);
    }

    private function formatTime(?string $time): ?string
    {
        return $time === null ? null : Carbon::parse($time)->format('g:i A');
    }
}
