<?php

namespace App\Actions\Fortify;

use App\Actions\Teams\CreateTeam;
use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Notifications\AdminRegistrationRequested;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Contracts\CreatesNewUsers;

class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Registrations allowed per IP address each hour.
     */
    private const REGISTRATIONS_PER_HOUR = 5;

    public function __construct(private CreateTeam $createTeam)
    {
        //
    }

    /**
     * Validate and create a newly registered administrator.
     *
     * The role is always forced to admin; a client can never choose it. The
     * account stays pending until an existing administrator approves it, unless
     * no approved administrator exists yet (a fresh install), in which case the
     * first registrant becomes the approved administrator.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        $this->ensureNotRateLimited();

        $input['phone'] = preg_replace('/[\s-]+/', '', (string) ($input['phone'] ?? ''));

        Validator::make($input, [
            ...$this->profileRules(),
            'phone' => [
                'required',
                'string',
                'max:20',
                'regex:/^\+?[0-9]{7,20}$/',
                Rule::unique(User::class, 'phone'),
            ],
            'data_privacy_consent' => ['accepted'],
            'password' => $this->passwordRules(),
        ], [
            'phone.regex' => 'Enter a valid mobile number, for example 09171234567.',
            'data_privacy_consent.accepted' => 'You must agree to the Data Privacy Act handling of your data.',
        ])->validate();

        $isFirstAdmin = ! User::query()
            ->where('role', 'admin')
            ->whereNotNull('approved_at')
            ->where('is_active', true)
            ->exists();

        $user = DB::transaction(function () use ($input, $isFirstAdmin): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'phone' => $input['phone'],
                'role' => 'admin',
                'responder_status' => User::RESPONDER_STATUS_NONE,
                'is_active' => true,
                'data_privacy_consented_at' => now(),
                'password' => $input['password'],
            ]);

            $user->forceFill([
                'admin_status' => $isFirstAdmin
                    ? User::ADMIN_STATUS_APPROVED
                    : User::ADMIN_STATUS_PENDING,
                'requested_at' => now(),
                'requested_ip' => request()->ip(),
                'approved_at' => $isFirstAdmin ? now() : null,
                'approved_by' => null,
                'rejected_reason' => null,
                'email_verified_at' => now(),
            ])->save();

            // Pending administrators get no team or data until they are approved.
            if ($isFirstAdmin) {
                $this->createTeam->handle($user, $user->name."'s Team", isPersonal: true);
            }

            return $user;
        });

        if (! $isFirstAdmin) {
            $this->notifyApprovedAdmins($user);
        }

        return $user;
    }

    /**
     * Throttle registrations to a handful per hour for each IP address.
     */
    private function ensureNotRateLimited(): void
    {
        $key = 'register:'.request()->ip();

        if (RateLimiter::tooManyAttempts($key, self::REGISTRATIONS_PER_HOUR)) {
            abort(429, __('Too many registration attempts. Please try again later.'));
        }

        RateLimiter::hit($key, 3600);
    }

    /**
     * Tell every approved administrator that someone wants access.
     */
    private function notifyApprovedAdmins(User $registrant): void
    {
        $admins = User::query()
            ->where('role', 'admin')
            ->where('admin_status', User::ADMIN_STATUS_APPROVED)
            ->where('is_active', true)
            ->whereKeyNot($registrant->id)
            ->get();

        Notification::send($admins, new AdminRegistrationRequested($registrant));
    }
}
