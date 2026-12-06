<?php

namespace Database\Factories;

use App\Models\Hospital;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Hospital>
 */
class HospitalFactory extends Factory
{
    protected $model = Hospital::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company().' Hospital',
            'address' => fake()->streetAddress().', Tabuk City',
            'phone' => '09'.fake()->numerify('#########'),
            'latitude' => fake()->randomFloat(7, 17.35, 17.50),
            'longitude' => fake()->randomFloat(7, 121.38, 121.55),
            'is_active' => true,
            'is_verified' => true,
            'source' => Hospital::SOURCE_MANUAL,
            'osm_id' => null,
        ];
    }

    /**
     * A hospital imported from OpenStreetMap that nobody has checked yet.
     */
    public function fromOsm(string $osmId = 'node/1'): static
    {
        return $this->state(fn (): array => [
            'source' => Hospital::SOURCE_OSM,
            'osm_id' => $osmId,
            'is_verified' => false,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (): array => ['is_active' => false]);
    }
}
