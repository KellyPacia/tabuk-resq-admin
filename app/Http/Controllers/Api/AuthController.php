<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Jobs\SendRegistrationOtp;
use App\Models\PasswordResetAudit;
use App\Models\PasswordResetOtp;
use App\Models\RegistrationOtp;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    /**
     * Issue a Sanctum token for a citizen, applicant or approved responder.
     */
    public function login(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
        ]);

        $login = trim($validated['login']);

        $user = User::query()
            ->where(function ($query) use ($login): void {
                $query->whereRaw('LOWER(email) = ?', [mb_strtolower($login)])
                    ->orWhere('phone', $login);
            })
            ->first();

        if (! $user || ! Hash::check($validated['password'], $user->password)) {
            return response()->json([
                'message' => __('These credentials do not match our records.'),
            ], 401);
        }

        if (! $user->is_active) {
            return response()->json([
                'message' => __('These credentials do not match our records.'),
            ], 401);
        }

        if (! in_array($user->role, ['citizen', ...User::RESPONDER_ROLES], true)) {
            return response()->json([
                'message' => $user->adminApprovalMessage()
                    ?? __('Only citizen and responder accounts may use the mobile app.'),
            ], 403);
        }

        return response()->json([
            'token' => $user->createToken('mobile-app')->plainTextToken,
            'user' => $this->userPayload($user),
        ]);
    }

    /**
     * Register from the app, optionally applying to join the responder team.
     *
     * Available only when OTP registration is disabled.
     */
    public function register(Request $request): JsonResponse
    {
        if (config('registration.otp_required', true)) {
            return response()->json([
                'message' => __('Registration requires email verification. Use /api/register/request-otp.'),
            ], 404);
        }

        $validated = $this->validateRegistration($request);

        return response()->json($this->createUserFromValidated($validated), 201);
    }

    /**
     * Start the two-step registration by validating input and emailing an OTP.
     */
    public function requestOtp(Request $request): JsonResponse
    {
        $validated = $this->validateRegistration($request);

        $email = mb_strtolower($validated['email']);
        $otp = $this->generateOtp();

        $pending = RegistrationOtp::query()->where('email', $email)->first();

        $now = now();

        if ($pending !== null && $pending->isLocked()) {
            throw ValidationException::withMessages([
                'email' => __('This registration is temporarily locked. Please try again later.'),
            ]);
        }

        $resendCount = 1;
        $windowStart = $now;

        if ($pending !== null && $pending->resend_window_started_at !== null
            && $pending->resend_window_started_at->greaterThan($now->copy()->subHour())) {
            $resendCount = $pending->resend_count + 1;
            $windowStart = $pending->resend_window_started_at;
        }

        if ($resendCount > (int) config('registration.otp.max_resends_per_hour', 5)) {
            throw ValidationException::withMessages([
                'email' => __('Too many verification codes requested. Please try again later.'),
            ]);
        }

        RegistrationOtp::query()->updateOrCreate(
            ['email' => $email],
            [
                'name' => $validated['name'],
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'] ?? 'citizen',
                'responder_id_number' => $validated['responder_id_number'] ?? null,
                'responder_agency' => $validated['responder_agency'] ?? null,
                'otp_hash' => Hash::make($otp),
                'attempts' => 0,
                'locked_until' => null,
                'expires_at' => $now->copy()->addMinutes((int) config('registration.otp.expiry_minutes', 10)),
                'last_sent_at' => $now,
                'resend_count' => $resendCount,
                'resend_window_started_at' => $windowStart,
            ]
        );

        try {
            SendRegistrationOtp::dispatchSync($email, $otp);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => __('Unable to send the verification email right now. Please try again later.'),
            ], 503);
        }

        return response()->json([
            'message' => __('A verification code has been sent to your email.'),
        ]);
    }

    /**
     * Verify the OTP and create the account.
     */
    public function verifyOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'otp' => ['required', 'string', 'digits:6'],
        ], [
            'email.required' => __('Please enter your email address.'),
            'otp.required' => __('Please enter the verification code.'),
            'otp.digits' => __('The verification code must be 6 digits.'),
        ]);

        $email = mb_strtolower($validated['email']);

        $pending = RegistrationOtp::query()->where('email', $email)->first();

        if ($pending === null) {
            throw ValidationException::withMessages([
                'email' => __('No pending registration was found for this email.'),
            ]);
        }

        if ($pending->isExpired()) {
            $pending->delete();

            throw ValidationException::withMessages([
                'otp' => __('The verification code has expired. Please request a new one.'),
            ]);
        }

        if ($pending->isLocked()) {
            throw ValidationException::withMessages([
                'otp' => __('Too many incorrect attempts. Please try again later.'),
            ]);
        }

        if (! Hash::check($validated['otp'], $pending->otp_hash)) {
            $pending->increment('attempts');

            $attempts = $pending->attempts + 0;

            if ($attempts >= (int) config('registration.otp.max_attempts', 5)) {
                $pending->update([
                    'locked_until' => now()->addMinutes((int) config('registration.otp.lock_minutes', 15)),
                ]);
            }

            throw ValidationException::withMessages([
                'otp' => __('The verification code is incorrect.'),
            ]);
        }

        $user = $this->createUserFromPending($pending);

        $pending->delete();

        return response()->json([
            'token' => $user->createToken('mobile-app')->plainTextToken,
            'user' => $this->userPayload($user),
        ], 201);
    }

    /**
     * Resend a verification code for a pending registration.
     */
    public function resendOtp(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => __('Please enter your email address.'),
        ]);

        $email = mb_strtolower($validated['email']);

        $pending = RegistrationOtp::query()->where('email', $email)->first();

        if ($pending === null) {
            throw ValidationException::withMessages([
                'email' => __('No pending registration was found for this email.'),
            ]);
        }

        if ($pending->isExpired()) {
            $pending->delete();

            throw ValidationException::withMessages([
                'email' => __('The verification code has expired. Please start over.'),
            ]);
        }

        if ($pending->isLocked()) {
            throw ValidationException::withMessages([
                'email' => __('This registration is temporarily locked. Please try again later.'),
            ]);
        }

        $now = now();

        $cooldown = (int) config('registration.otp.resend_cooldown_seconds', 60);

        if ($pending->last_sent_at !== null && $pending->last_sent_at->greaterThan($now->copy()->subSeconds($cooldown))) {
            return response()->json([
                'message' => __('Please wait before requesting another code.'),
            ], 429);
        }

        $resendCount = $pending->resend_count;
        $windowStart = $pending->resend_window_started_at ?? $now;

        if ($windowStart->lessThanOrEqualTo($now->copy()->subHour())) {
            $resendCount = 0;
            $windowStart = $now;
        }

        if ($resendCount >= (int) config('registration.otp.max_resends_per_hour', 5)) {
            return response()->json([
                'message' => __('Too many verification codes requested. Please try again later.'),
            ], 429);
        }

        $otp = $this->generateOtp();

        $pending->update([
            'otp_hash' => Hash::make($otp),
            'attempts' => 0,
            'locked_until' => null,
            'expires_at' => $now->copy()->addMinutes((int) config('registration.otp.expiry_minutes', 10)),
            'last_sent_at' => $now,
            'resend_count' => $resendCount + 1,
            'resend_window_started_at' => $windowStart,
        ]);

        try {
            SendRegistrationOtp::dispatchSync($email, $otp);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => __('Unable to send the verification email right now. Please try again later.'),
            ], 503);
        }

        return response()->json([
            'message' => __('A new verification code has been sent to your email.'),
        ]);
    }

    /**
     * Start a self-service password reset by emailing a one-time code.
     */
    public function forgotPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
        ], [
            'email.required' => __('Please enter your email address.'),
            'email.email' => __('Please enter a valid email address.'),
        ]);

        $email = mb_strtolower(trim((string) $validated['email']));

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('is_active', true)
            ->first();

        $generic = response()->json([
            'message' => __('If the email is registered, a code was sent.'),
        ]);

        if ($user === null) {
            return $generic;
        }

        // Only citizens and responders may reset through the mobile flow.
        if (! in_array($user->role, ['citizen', ...User::RESPONDER_ROLES], true)) {
            return $generic;
        }

        $pending = PasswordResetOtp::query()->where('email', $email)->first();

        $now = now();

        if ($pending !== null && $pending->isLocked()) {
            return $generic;
        }

        $resendCount = 1;
        $windowStart = $now;

        if ($pending !== null && $pending->resend_window_started_at !== null
            && $pending->resend_window_started_at->greaterThan($now->copy()->subHour())) {
            $resendCount = $pending->resend_count + 1;
            $windowStart = $pending->resend_window_started_at;
        }

        if ($resendCount > (int) config('registration.otp.max_resends_per_hour', 5)) {
            return response()->json([
                'message' => __('Too many verification codes requested. Please try again later.'),
            ], 429);
        }

        if ($pending !== null && $pending->last_sent_at !== null
            && $pending->last_sent_at->greaterThan($now->copy()->subSeconds((int) config('registration.otp.resend_cooldown_seconds', 60)))) {
            return response()->json([
                'message' => __('Please wait before requesting another code.'),
            ], 429);
        }

        $otp = $this->generateOtp();

        PasswordResetOtp::query()->updateOrCreate(
            ['email' => $email],
            [
                'otp_hash' => Hash::make($otp),
                'attempts' => 0,
                'locked_until' => null,
                'expires_at' => $now->copy()->addMinutes((int) config('registration.otp.expiry_minutes', 10)),
                'last_sent_at' => $now,
                'resend_count' => $resendCount,
                'resend_window_started_at' => $windowStart,
            ]
        );

        try {
            SendRegistrationOtp::dispatchSync($email, $otp);
        } catch (\Throwable $exception) {
            report($exception);

            return response()->json([
                'message' => __('Unable to send the verification email right now. Please try again later.'),
            ], 503);
        }

        return $generic;
    }

    /**
     * Complete a self-service password reset using the emailed one-time code.
     */
    public function resetPassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'string', 'email', 'max:255'],
            'otp' => ['required', 'string', 'digits:6'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ], [
            'email.required' => __('Please enter your email address.'),
            'otp.required' => __('Please enter the verification code.'),
            'otp.digits' => __('The verification code must be 6 digits.'),
            'password.required' => __('Please enter a password.'),
            'password.min' => __('The password must be at least 8 characters.'),
            'password.confirmed' => __('The password confirmation does not match.'),
        ]);

        $email = mb_strtolower(trim((string) $validated['email']));

        $pending = PasswordResetOtp::query()->where('email', $email)->first();

        if ($pending === null) {
            throw ValidationException::withMessages([
                'otp' => __('The verification code is invalid or has expired.'),
            ]);
        }

        if ($pending->isExpired()) {
            $pending->delete();

            throw ValidationException::withMessages([
                'otp' => __('The verification code has expired. Please request a new one.'),
            ]);
        }

        if ($pending->isLocked()) {
            throw ValidationException::withMessages([
                'otp' => __('Too many incorrect attempts. Please try again later.'),
            ]);
        }

        if (! Hash::check($validated['otp'], $pending->otp_hash)) {
            $pending->increment('attempts');

            $attempts = $pending->attempts + 0;

            if ($attempts >= (int) config('registration.otp.max_attempts', 5)) {
                $pending->update([
                    'locked_until' => now()->addMinutes((int) config('registration.otp.lock_minutes', 15)),
                ]);
            }

            throw ValidationException::withMessages([
                'otp' => __('The verification code is incorrect.'),
            ]);
        }

        $user = User::query()
            ->whereRaw('LOWER(email) = ?', [$email])
            ->where('is_active', true)
            ->first();

        if ($user === null) {
            $pending->delete();

            throw ValidationException::withMessages([
                'email' => __('No account was found for this email address.'),
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ])->save();

        $pending->delete();

        $user->tokens()->delete();

        PasswordResetAudit::query()->create([
            'admin_id' => null,
            'user_id' => $user->id,
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'message' => __('Your password has been reset. You can now sign in.'),
        ]);
    }

    /**
     * Revoke the current access token (mobile logout).
     */
    public function logout(Request $request): JsonResponse
    {
        $token = $request->user()?->currentAccessToken();

        if ($token !== null) {
            $token->delete();
        }

        return response()->json([
            'message' => __('You have been logged out.'),
        ]);
    }

    /**
     * The signed-in account, including whether a responder application is approved.
     */
    public function me(Request $request): JsonResponse
    {
        return response()->json([
            'user' => $this->userPayload($request->user()),
        ]);
    }

    /**
     * Change the signed-in account's password and clear the change-password flag.
     */
    public function changePassword(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $user = $request->user();

        if (! Hash::check($validated['current_password'], $user->password)) {
            throw ValidationException::withMessages([
                'current_password' => __('The current password is incorrect.'),
            ]);
        }

        $user->forceFill([
            'password' => Hash::make($validated['password']),
            'must_change_password' => false,
        ])->save();

        return response()->json([
            'message' => __('Your password has been changed.'),
            'user' => $this->userPayload($user->refresh()),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validateRegistration(Request $request): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'max:255', 'email:rfc,dns'],
            'phone' => ['required', 'string', 'max:20'],
            'password' => ['required', 'confirmed', Password::defaults()],
            'role' => ['nullable', Rule::in(['citizen', 'responder'])],
            'responder_id_number' => ['required_if:role,responder', 'nullable', 'string', 'max:100'],
            'responder_agency' => ['required_if:role,responder', 'nullable', 'string', 'max:255'],
        ], [
            'name.required' => __('Please enter your full name.'),
            'email.required' => __('Please enter your email address.'),
            'email.email' => __('Please enter a valid email address.'),
            'phone.required' => __('Please enter your mobile number.'),
            'password.required' => __('Please enter a password.'),
            'password.confirmed' => __('The password confirmation does not match.'),
            'role.in' => __('You can only register as a citizen or responder.'),
            'responder_id_number.required_if' => __('Please enter your responder ID number.'),
            'responder_agency.required_if' => __('Please enter your responder agency.'),
        ]);

        $errors = [];

        $name = trim((string) $validated['name']);

        if (! preg_match('/^[\p{L}]+(?:\s+[\p{L}]+)+$/u', $name)) {
            $errors['name'] = __('Your name must be at least two words and contain letters only.');
        }

        $validated['name'] = $name;

        $email = mb_strtolower(trim((string) $validated['email']));

        if (! str_ends_with($email, '@gmail.com')) {
            $errors['email'] = __('You must register with a Gmail address.');
        } elseif (User::query()->whereRaw('LOWER(email) = ?', [$email])->exists()) {
            $errors['email'] = __('This email address is already registered.');
        }

        $validated['email'] = $email;

        $phone = $this->normalizePhone((string) $validated['phone']);

        if ($phone === null) {
            $errors['phone'] = __('Please enter a valid Philippine mobile number.');
        } elseif (User::query()->where('phone', $phone)->exists()
            || RegistrationOtp::query()->where('phone', $phone)->where('email', '!=', $email)->exists()) {
            $errors['phone'] = __('This mobile number is already registered.');
        }

        // Responder-specific format rules.
        if (($validated['role'] ?? 'citizen') === 'responder') {
            $idNumber = (string) ($validated['responder_id_number'] ?? '');

            if (mb_strlen(trim($idNumber)) < 4) {
                $errors['responder_id_number'] = __('Your responder ID number must be at least 4 characters.');
            }

            $agency = trim((string) ($validated['responder_agency'] ?? ''));

            if ($agency === '') {
                $errors['responder_agency'] = __('Please enter your responder agency.');
            }

            $validated['responder_id_number'] = trim($idNumber);
            $validated['responder_agency'] = $agency;
        }

        if ($phone !== null) {
            $validated['phone'] = $phone;
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        return $validated;
    }

    private function normalizePhone(string $phone): ?string
    {
        $phone = preg_replace('/\s+/', '', trim($phone)) ?? '';

        if (str_starts_with($phone, '+63')) {
            $phone = '0'.substr($phone, 3);
        } elseif (str_starts_with($phone, '63')) {
            $phone = '0'.substr($phone, 2);
        }

        return preg_match('/^09\d{9}$/', $phone) === 1 ? $phone : null;
    }

    private function generateOtp(): string
    {
        return str_pad((string) random_int(0, 999999), (int) config('registration.otp.length', 6), '0', STR_PAD_LEFT);
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array{token: string, user: array}
     */
    private function createUserFromValidated(array $validated): array
    {
        $isApplicant = ($validated['role'] ?? 'citizen') === 'responder';

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'],
            'password' => $validated['password'],
            'role' => 'citizen',
            'responder_status' => $isApplicant
                ? User::RESPONDER_STATUS_PENDING
                : User::RESPONDER_STATUS_NONE,
            'responder_id_number' => $isApplicant ? $validated['responder_id_number'] : null,
            'responder_agency' => $isApplicant ? $validated['responder_agency'] : null,
            'is_active' => true,
            'approved_at' => now(),
            'data_privacy_consented_at' => now(),
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();

        return [
            'token' => $user->createToken('mobile-app')->plainTextToken,
            'user' => $this->userPayload($user),
        ];
    }

    private function createUserFromPending(RegistrationOtp $pending): User
    {
        $isApplicant = $pending->role === 'responder';

        $user = User::create([
            'name' => $pending->name,
            'email' => $pending->email,
            'phone' => $pending->phone,
            'password' => $pending->password,
            'role' => 'citizen',
            'responder_status' => $isApplicant
                ? User::RESPONDER_STATUS_PENDING
                : User::RESPONDER_STATUS_NONE,
            'responder_id_number' => $isApplicant ? $pending->responder_id_number : null,
            'responder_agency' => $isApplicant ? $pending->responder_agency : null,
            'is_active' => true,
            'approved_at' => now(),
            'data_privacy_consented_at' => now(),
        ]);

        $user->forceFill(['email_verified_at' => now()])->save();

        return $user;
    }

    /**
     * @return array{id: int, name: string, email: string, phone: string|null, role: string, responder_status: string, duty_status: string, on_duty: bool, must_change_password: bool}
     */
    private function userPayload(User $user): array
    {
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'phone' => $user->phone,
            'role' => $user->apiRole(),
            'responder_status' => $user->responder_status ?? User::RESPONDER_STATUS_NONE,
            'duty_status' => $user->duty_status,
            'on_duty' => (bool) $user->on_duty,
            'must_change_password' => (bool) $user->must_change_password,
        ];
    }
}
