<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        User::factory()->create([
            'name' => 'Test User',
            'email' => 'test@example.com',
        ]);

        $this->call(DemoResponderSeeder::class);

        $this->call(ResqReferenceSeeder::class);
        $this->call(BarangaySeeder::class);
        $this->call(HospitalSeeder::class);
        $this->call(ResponderTeamSeeder::class);
        $this->call(PcrReportSeeder::class);
        $this->call(PcrPatientSeeder::class);
        $this->call(MonthlyReportSeeder::class);
    }
}
