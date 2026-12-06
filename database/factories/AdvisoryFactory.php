<?php

namespace Database\Factories;

use App\Models\Advisory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Advisory>
 */
class AdvisoryFactory extends Factory
{
    protected $model = Advisory::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'title' => fake()->sentence(6),
            'message' => fake()->paragraph(),
            'severity' => fake()->randomElement(Advisory::SEVERITIES),
            'barangay_id' => null,
            'published_at' => now(),
            'expires_at' => null,
            'is_active' => true,
            'created_by' => User::factory(),
        ];
    }

    /**
     * An advisory whose expiry has already passed.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes): array => [
            'published_at' => now()->subDay(),
            'expires_at' => now()->subHour(),
            'is_active' => true,
        ]);
    }

    /**
     * An advisory that operations archived by hand.
     */
    public function archived(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_active' => false,
        ]);
    }

    /**
     * A critical advisory.
     */
    public function critical(): static
    {
        return $this->state(fn (array $attributes): array => [
            'severity' => Advisory::SEVERITY_CRITICAL,
        ]);
    }
}
