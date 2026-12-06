<?php

namespace Database\Seeders;

use App\Models\Barangay;
use App\Models\Incident;
use Illuminate\Database\Seeder;

class IncidentSeeder extends Seeder
{
    /**
     * Seed a starter set of road accident reports for the incident table.
     */
    public function run(): void
    {
        if (Incident::query()->exists()) {
            return;
        }

        $reports = [
            ['motorcycle_collision', 'life_threatening', 'dispatched', 'National Road, Bulanao', 'Bulanao', 2, true, 2],
            ['vehicle_collision', 'serious', 'on_scene', 'Dagupan Centro junction', 'Dagupan Centro', 3, false, 4],
            ['pedestrian_hit', 'serious', 'transported', 'Provincial Road, Appas', 'Appas', 1, false, 9],
            ['motorcycle_collision', 'minor', 'resolved', 'Tuga barangay road', 'Tuga', 1, false, 26],
            ['hit_and_run', 'serious', 'new', 'Balong stretch', 'Balong', 1, true, 1],
            ['vehicle_collision', 'minor', 'resolved', 'Bulo highway', 'Bulo', 2, false, 52],
            ['motorcycle_collision', 'serious', 'verified', 'Agbannawag crossroads', 'Agbannawag', 2, false, 6],
            ['other', 'minor', 'cancelled', 'Bantay feeder road', 'Bantay', 0, false, 78],
            ['pedestrian_hit', 'life_threatening', 'transported', 'Bulanao public market', 'Bulanao', 1, true, 14],
            ['motorcycle_collision', 'minor', 'resolved', 'Dagupan Centro alley', 'Dagupan Centro', 2, false, 120],
        ];

        foreach ($reports as $index => [$accidentType, $severity, $status, $location, $barangayName, $patients, $isSos, $hoursAgo]) {
            Incident::factory()->create([
                'reference_no' => sprintf('RQ-2026-%04d', $index + 1),
                'accident_type' => $accidentType,
                'severity' => $severity,
                'status' => $status,
                'scene_location' => $location,
                'barangay_id' => Barangay::query()->where('name', $barangayName)->value('id'),
                'patients_count' => $patients,
                'is_sos' => $isSos,
                'reported_at' => now()->subHours($hoursAgo),
            ]);
        }
    }
}
