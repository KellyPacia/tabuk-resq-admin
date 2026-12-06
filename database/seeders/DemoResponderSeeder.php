<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DemoResponderSeeder extends Seeder
{
    /**
     * Seed the responder account used to test the mobile app.
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'responder@tabuk.ph'],
            [
                'name' => 'Demo Responder',
                'phone' => '09170000001',
                'password' => 'password',
                'role' => 'responder',
                'responder_status' => 'approved',
                'is_active' => true,
                'approved_at' => now(),
                'on_duty' => true,
                'duty_started_at' => now(),
            ],
        );
    }
}
