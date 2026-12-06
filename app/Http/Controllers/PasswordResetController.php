<?php

namespace App\Http\Controllers;

use App\Models\PasswordResetAudit;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;

class PasswordResetController extends Controller
{
    /**
     * Reset a responder's or citizen's password to a one-time temporary password.
     */
    public function store(Request $request): RedirectResponse
    {
        $user = User::query()->findOrFail($request->route('user'));

        abort_unless(
            in_array($user->role, ['citizen', ...User::RESPONDER_ROLES], true),
            422,
            __('Only responder and citizen accounts can be reset from here.'),
        );

        $temporaryPassword = $this->generateTemporaryPassword();

        // The model casts `password` with `hashed`, which leaves an already
        // hashed value untouched, so this is not hashed twice.
        $user->forceFill([
            'password' => Hash::make($temporaryPassword),
            'must_change_password' => true,
        ])->save();

        $user->tokens()->delete();

        PasswordResetAudit::query()->create([
            'admin_id' => $request->user()->id,
            'user_id' => $user->id,
            'ip_address' => $request->ip(),
        ]);

        return Inertia::flash([
            'toast' => [
                'type' => 'success',
                'message' => __('A temporary password was generated for :name.', ['name' => $user->name]),
            ],
            'temporaryPassword' => [
                'name' => $user->name,
                'password' => $temporaryPassword,
            ],
        ])->back();
    }

    /**
     * Ten digits, so the password can be read out and typed on a phone without
     * ambiguous characters (0/O, 1/l/I) or decisions about letter case.
     */
    private function generateTemporaryPassword(): string
    {
        $password = '';

        for ($i = 0; $i < 10; $i++) {
            $password .= (string) random_int(0, 9);
        }

        return $password;
    }
}
