<?php

namespace Database\Factories;

use App\Models\Incident;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Incident>
 */
class IncidentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference_no' => sprintf('RQ-%s-%04d', now()->format('Y'), fake()->unique()->numberBetween(1, 9999)),
            'caller_name' => fake()->name(),
            'caller_phone' => '09'.fake()->numerify('#########'),
            'concern' => 'Road accident',
            'accident_type' => fake()->randomElement(['motorcycle_collision', 'vehicle_collision', 'pedestrian_hit', 'hit_and_run', 'other']),
            'severity' => fake()->randomElement(['minor', 'serious', 'life_threatening']),
            'is_sos' => fake()->boolean(20),
            'status' => fake()->randomElement(['new', 'verified', 'dispatched', 'en_route', 'on_scene', 'transported', 'resolved', 'cancelled']),
            'scene_location' => fake()->streetName().', Tabuk City',
            'latitude' => fake()->randomFloat(7, 17.38, 17.53),
            'longitude' => fake()->randomFloat(7, 121.36, 121.52),
            'patients_count' => fake()->numberBetween(0, 4),
            'reported_at' => fake()->dateTimeBetween('-3 months'),
        ];
    }
}
