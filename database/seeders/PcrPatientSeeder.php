<?php

namespace Database\Seeders;

use App\Models\PcrPatient;
use App\Models\PcrReport;
use Illuminate\Database\Seeder;

class PcrPatientSeeder extends Seeder
{
    /**
     * Seed the patients named on submitted care reports, with the remarks
     * duty crews write after handing a patient over.
     */
    public function run(): void
    {
        if (PcrPatient::query()->exists()) {
            return;
        }

        $names = [
            'Marites B. Dawang',
            'Jomar T. Bumidang',
            'Liezl A. Mangaoang',
            'Roldan P. Banguilan',
            'Cristina S. Lumbao',
            'Efren M. Balawag',
            'Nadine C. Taguibao',
            'Arnel D. Wacnag',
            'Joel B. Gammad',
            'Rowena K. Bayangan',
            'Ferdinand L. Sagayo',
        ];

        $remarks = [
            'Conscious and oriented on arrival. Cervical collar applied, carried onto the stretcher, vitals stable throughout transport.',
            'Patient was dazed but responsive. Bleeding controlled with pressure dressing before handover to the emergency room.',
            'Complained of pain on the right leg. Splinted on scene, assisted into the ambulance and endorsed to the attending physician.',
            'Family declined transport. Patient assessed on scene, first aid given, and advised to watch for dizziness or vomiting.',
            'Minor abrasions cleaned and dressed on scene. Patient refused further treatment and signed the refusal form.',
            'Unconscious on arrival, airway opened and oxygen given. Transported under continuous monitoring.',
            'Patient walked to the ambulance with assistance. No fracture signs, kept under observation during transport.',
            'Two patients at the scene. Both stabilized, one transported and the other released to a relative after assessment.',
        ];

        $reports = PcrReport::query()
            ->where('status', 'submitted')
            ->orderBy('id')
            ->get();

        foreach ($reports as $index => $report) {
            $patientCount = $index % 4 === 2 ? 2 : 1;

            for ($position = 0; $position < $patientCount; $position++) {
                $nameIndex = ($index * 2 + $position) % count($names);

                PcrPatient::create([
                    'pcr_report_id' => $report->id,
                    'name' => $names[$nameIndex],
                    'age' => 18 + (($index * 7 + $position * 5) % 55),
                    'gender' => ($nameIndex + $position) % 2 === 0 ? 'female' : 'male',
                    'civil_status' => $nameIndex % 3 === 0 ? 'married' : 'single',
                    'address' => 'Purok '.($nameIndex + 1).', Tabuk City, Kalinga',
                    'condition_status' => match ($report->tag) {
                        'red' => 'critical',
                        'yellow' => 'stable',
                        default => 'walk-in',
                    },
                    'remarks' => $remarks[($index + $position) % count($remarks)],
                    'refused_evaluation' => false,
                    'refused_treatment' => $index % 5 === 4 && $position === 0,
                    'refused_transport' => $index % 6 === 5 && $position === 0,
                ]);
            }
        }
    }
}
