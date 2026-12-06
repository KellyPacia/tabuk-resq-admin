<?php

namespace Database\Seeders;

use App\Models\Ambulance;
use App\Models\Incident;
use App\Models\ResponderTeam;
use App\Models\User;
use Illuminate\Database\Seeder;

class ResponderTeamSeeder extends Seeder
{
    /**
     * Seed ambulances and responder teams, then link the seeded reports to them.
     */
    public function run(): void
    {
        if (ResponderTeam::query()->exists()) {
            return;
        }

        $ambulances = [
            ['unit_name' => 'Ambulance 01', 'plate_no' => 'KAL 1201', 'status' => 'available'],
            ['unit_name' => 'Ambulance 02', 'plate_no' => 'KAL 1202', 'status' => 'on_mission'],
            ['unit_name' => 'Ambulance 03', 'plate_no' => 'KAL 1203', 'status' => 'maintenance'],
        ];

        foreach ($ambulances as $ambulance) {
            Ambulance::firstOrCreate(['unit_name' => $ambulance['unit_name']], $ambulance);
        }

        $teams = [
            ['name' => 'Alpha Team', 'unit_name' => 'Ambulance 01', 'status' => 'available'],
            ['name' => 'Bravo Team', 'unit_name' => 'Ambulance 02', 'status' => 'on_mission'],
            ['name' => 'Charlie Team', 'unit_name' => 'Ambulance 03', 'status' => 'off_duty'],
        ];

        foreach ($teams as $team) {
            ResponderTeam::firstOrCreate(['name' => $team['name']], [
                'ambulance_id' => Ambulance::query()->where('unit_name', $team['unit_name'])->value('id'),
                'status' => $team['status'],
            ]);
        }

        $alpha = ResponderTeam::query()->where('name', 'Alpha Team')->first();
        $bravo = ResponderTeam::query()->where('name', 'Bravo Team')->first();
        $activeStatuses = ['dispatched', 'en_route', 'on_scene', 'transported'];

        Incident::query()->whereNull('team_id')->get()->each(
            function (Incident $incident) use ($alpha, $bravo, $activeStatuses): void {
                $team = in_array($incident->status, $activeStatuses, true) ? $bravo : $alpha;

                if ($team) {
                    $incident->update([
                        'team_id' => $team->id,
                        'ambulance_id' => $team->ambulance_id,
                    ]);
                }
            },
        );

        $staff = User::query()->orderBy('id')->pluck('id');

        if ($staff->isNotEmpty()) {
            Incident::query()->whereNull('reporter_id')->get()->each(
                function (Incident $incident, int $index) use ($staff): void {
                    $incident->update([
                        'reporter_id' => $staff[$index % $staff->count()],
                        'verified_by' => $incident->status === 'new' ? null : $staff->first(),
                    ]);
                },
            );
        }
    }
}
