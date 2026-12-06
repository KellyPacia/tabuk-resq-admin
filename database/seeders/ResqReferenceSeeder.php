<?php

namespace Database\Seeders;

use App\Models\InjuryType;
use App\Models\InterventionType;
use Illuminate\Database\Seeder;

class ResqReferenceSeeder extends Seeder
{
    /**
     * Seed the lookup tables used by the PCR form and the monthly report.
     */
    public function run(): void
    {
        // Injuries checklist on the PCR form (B.1) and the dashboard pie chart legend
        foreach (['Puncture', 'Avulsion', 'Contusion', 'Bleeding', 'Abrasion', 'Tenderness',
            'Burns', 'Fracture', 'Lacerations', 'Deformity', 'Swelling'] as $name) {
            InjuryType::firstOrCreate(['name' => $name]);
        }

        // D. Interventions on the PCR form
        foreach (['Immobilization', 'C-collar', 'Spine board', 'Splinting',
            'Wound dressing', 'Wound cleaning', 'CPR', 'Others'] as $name) {
            InterventionType::firstOrCreate(['name' => $name]);
        }

        // Barangays are seeded separately, in full, by BarangaySeeder.
        // Hospitals live in their own seeder (HospitalSeeder).
    }
}
