<?php

namespace Database\Seeders;

use App\Models\Hospital;
use Illuminate\Database\Seeder;

class HospitalSeeder extends Seeder
{
    /**
     * Seed the hospitals and infirmaries licensed in Tabuk City.
     *
     * Coordinates are the verified map pins; bed counts, contacts and levels
     * follow the DOH/PhilHealth facility lists. The hospitals:import command
     * adds the OpenStreetMap directory on top of these.
     */
    public function run(): void
    {
        $hospitals = [
            [
                'name' => 'Kalinga Provincial Hospital',
                'address' => 'Purok 6, Bulanao, Kalinga-Cagayan Road',
                'phone' => '09996138625',
                'latitude' => 17.4101291,
                'longitude' => 121.4398932,
            ],
            [
                'name' => 'Almora General Hospital',
                'address' => 'Silao Street, Purok 4, Bulanao',
                'phone' => '09996963027',
                'latitude' => 17.4163311,
                'longitude' => 121.4422227,
            ],
            [
                'name' => 'Holy Trinity Hospital of Tabuk City',
                'address' => 'Purok 6, Bulanao, National Road',
                'phone' => '09276632582',
                'latitude' => 17.4119410,
                'longitude' => 121.4471264,
            ],
            [
                'name' => 'Saint Peter Claver Hospital Inc.',
                'address' => '#12 General Luna Street, Dagupan Centro',
                'phone' => '09998803279',
                'latitude' => 17.4681668,
                'longitude' => 121.4664715,
            ],
            [
                'name' => 'San Juan General Hospital',
                'address' => 'Purok 5, San Juan',
                'phone' => '09972995793',
                'latitude' => 17.4298612,
                'longitude' => 121.4465041,
            ],
            [
                'name' => 'Kalinga-Gabriela Mija Kim Medical Center',
                'address' => 'Purok 2, Agbannawag',
                'phone' => '09177708131',
                'latitude' => 17.4094986,
                'longitude' => 121.4392923,
            ],
            [
                'name' => 'Annah Kaliyah Baac Hospital',
                'address' => '63 Provincial Road, Dagupan Centro',
                'phone' => '09097086512',
                'latitude' => 17.4767977,
                'longitude' => 121.4667538,
            ],
            [
                'name' => "St. Jude's Multispecialty Hospital Inc.",
                'address' => '#9 Mabini Street, Tabuk City',
                'phone' => '09178057180',
                'latitude' => 17.4757666,
                'longitude' => 121.4653348,
            ],
            [
                'name' => 'Tabuk City Diagnostic Center and Emergency Hospital',
                'address' => 'Appas, Tabuk City',
                'phone' => null,
                'latitude' => null,
                'longitude' => null,
            ],
        ];

        foreach ($hospitals as $hospital) {
            Hospital::updateOrCreate(
                ['name' => $hospital['name']],
                $hospital + [
                    'is_active' => true,
                    'is_verified' => true,
                    'source' => Hospital::SOURCE_MANUAL,
                ],
            );
        }
    }
}
