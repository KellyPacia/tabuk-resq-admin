<?php

namespace Database\Factories;

use App\Enums\TeamRole;
use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => fake()->unique()->numerify('09#########'),
            'role' => 'admin',
            'is_active' => true,
            'responder_status' => 'none',
            'email_verified_at' => now(),
            'approved_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ];
    }

    /**
     * Configure the model factory.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user): void {
            // Eloquent does not read database defaults back, so mark factory
            // administrators as approved explicitly.
            $user->forceFill(['admin_status' => User::ADMIN_STATUS_APPROVED])->save();
        })->afterCreating(function ($user) {
            $team = Team::factory()->personal()->create([
                'name' => $user->name."'s Team",
            ]);

            $team->members()->attach($user, [
                'role' => TeamRole::Owner->value,
            ]);

            $user->switchTeam($team);
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }

    /**
     * Indicate that the account is still waiting for admin approval.
     */
    public function pendingApproval(): static
    {
        return $this->state(fn (array $attributes) => [
            'approved_at' => null,
        ]);
    }

    /**
     * Indicate that this administrator registered and is waiting for approval.
     */
    public function adminPending(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->forceFill([
                'admin_status' => User::ADMIN_STATUS_PENDING,
                'requested_at' => now(),
                'approved_at' => null,
            ])->save();
        });
    }

    /**
     * Indicate that this administrator's request was declined.
     */
    public function adminRejected(): static
    {
        return $this->afterCreating(function (User $user): void {
            $user->forceFill([
                'admin_status' => User::ADMIN_STATUS_REJECTED,
                'requested_at' => now(),
                'approved_at' => null,
                'rejected_reason' => 'Not a CDRRMO staff member.',
            ])->save();
        });
    }

    /**
     * Indicate that the model has two-factor authentication configured.
     */
    public function withTwoFactor(): static
    {
        return $this->state(fn (array $attributes) => [
            'two_factor_secret' => encrypt('secret'),
            'two_factor_recovery_codes' => encrypt(json_encode(['recovery-code-1'])),
            'two_factor_confirmed_at' => now(),
        ]);
    }
}
