<?php

namespace Database\Seeders;

use App\Models\Hospital;
use App\Models\Incident;
use App\Models\PcrReport;
use Illuminate\Database\Seeder;

class PcrReportSeeder extends Seeder
{
    /**
     * Seed patient care reports with realistic dispatch times so the
     * response time and monthly analytics have data to show.
     */
    public function run(): void
    {
        if (PcrReport::query()->exists()) {
            return;
        }

        $hospital = Hospital::query()
            ->where('name', 'Kalinga Provincial Hospital')
            ->value('id');

        $incidents = Incident::query()
            ->whereIn('status', ['dispatched', 'en_route', 'on_scene', 'transported', 'resolved'])
            ->orderBy('reported_at')
            ->get();

        foreach ($incidents as $index => $incident) {
            if ($incident->pcrReport()->exists()) {
                continue;
            }

            $call = $incident->reported_at ?? now();
            $enRoute = $call->copy()->addMinutes(2 + $index % 3);
            $arrived = $call->copy()->addMinutes(6 + ($index * 2) % 9);
            $transported = in_array($incident->status, ['transported', 'resolved'], true);

            PcrReport::create([
                'incident_id' => $incident->id,
                'status' => 'submitted',
                'date_of_incident' => $call->toDateString(),
                'time_of_call' => $call->format('H:i:s'),
                'time_en_route_scene' => $enRoute->format('H:i:s'),
                'time_arrived_scene' => $arrived->format('H:i:s'),
                'time_en_route_hospital' => $transported
                    ? $arrived->copy()->addMinutes(12)->format('H:i:s')
                    : null,
                'time_arrived_hospital' => $transported
                    ? $arrived->copy()->addMinutes(28)->format('H:i:s')
                    : null,
                'caller_name' => $incident->caller_name,
                'concern' => $incident->concern,
                'scene_location' => $incident->scene_location,
                'team_id' => $incident->team_id,
                'ambulance_id' => $incident->ambulance_id,
                'tag' => match ($incident->severity) {
                    'life_threatening' => 'red',
                    'serious' => 'yellow',
                    'minor' => 'green',
                    default => null,
                },
                'emergency_type' => 'trauma',
                'endorsed_hospital_id' => $transported ? $hospital : null,
                'endorsed_date' => $transported ? $arrived->toDateString() : null,
                'endorsed_time' => $transported
                    ? $arrived->copy()->addMinutes(28)->format('H:i:s')
                    : null,
                'submitted_at' => $call->copy()->addHours(1),
            ]);
        }
    }
}
