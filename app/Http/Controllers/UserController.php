<?php

namespace App\Http\Controllers;

use App\Actions\Teams\CreateTeam;
use App\Models\User;
use App\Models\UserChangeAudit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class UserController extends Controller
{
    public function __construct(private CreateTeam $createTeam)
    {
        //
    }

    public function index(Request $request): Response
    {
        $search = trim((string) $request->input('search', ''));
        $roleFilter = (string) $request->input('role', 'all');

        $users = User::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $inner) use ($search): void {
                    $inner->where('name', 'like', '%'.$search.'%')
                        ->orWhere('email', 'like', '%'.$search.'%')
                        ->orWhere('phone', 'like', '%'.$search.'%');
                });
            })
            ->when($roleFilter !== '' && $roleFilter !== 'all', function (Builder $query) use ($roleFilter): void {
                $query->where('role', $roleFilter);
            })
            ->orderByDesc('created_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'responderStatus' => $user->responder_status,
                'isActive' => (bool) $user->is_active,
                'createdAt' => $user->created_at?->toIso8601String(),
                'isSelf' => $user->id === $request->user()->id,
            ]);

        return Inertia::render('users/index', [
            'users' => $users,
            'filters' => [
                'search' => $search,
                'role' => $roleFilter,
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'phone' => ['nullable', 'string', 'max:20'],
            'role' => ['required', Rule::in(['admin'])],
        ]);

        $temporaryPassword = $this->generateTemporaryPassword();

        DB::transaction(function () use ($validated, $temporaryPassword, $request): void {
            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'] ?? null,
                'password' => Hash::make($temporaryPassword),
                'role' => $validated['role'],
                'responder_status' => User::RESPONDER_STATUS_NONE,
                'is_active' => true,
                'approved_at' => now(),
                'email_verified_at' => now(),
                'must_change_password' => true,
            ]);

            // Administrators created here are trusted immediately.
            $user->forceFill(['admin_status' => User::ADMIN_STATUS_APPROVED])->save();

            $this->createTeam->handle($user, $user->name."'s Team", isPersonal: true);

            UserChangeAudit::create([
                'actor_id' => $request->user()->id,
                'target_id' => $user->id,
                'action' => 'created',
                'from_value' => null,
                'to_value' => $validated['role'],
            ]);
        });

        return Inertia::flash([
            'toast' => [
                'type' => 'success',
                'message' => __('A staff account was created.'),
            ],
            'temporaryPassword' => [
                'name' => $validated['name'],
                'password' => $temporaryPassword,
            ],
        ])->back();
    }

    public function updateRole(Request $request): RedirectResponse
    {
        $user = User::query()->findOrFail($request->route('user'));
        $validated = $request->validate([
            'role' => ['required', Rule::in(['citizen', 'responder', 'admin'])],
        ]);

        $newRole = $validated['role'];
        $oldRole = $user->role;

        if ($user->id === $request->user()->id) {
            return back()->withErrors(['role' => __('You cannot change your own role.')]);
        }

        if ($oldRole === 'admin' && $newRole !== 'admin' && $this->activeAdminCount() <= 1 && $user->is_active) {
            return back()->withErrors(['role' => __('At least one active administrator must remain.')]);
        }

        if ($oldRole !== $newRole) {
            $attributes = match ($newRole) {
                'citizen' => [
                    'role' => 'citizen',
                    'responder_status' => User::RESPONDER_STATUS_NONE,
                ],
                'responder' => [
                    'role' => 'responder',
                    'responder_status' => User::RESPONDER_STATUS_APPROVED,
                ],
                'admin' => [
                    'role' => 'admin',
                    'responder_status' => User::RESPONDER_STATUS_NONE,
                ],
            };

            $user->update($attributes);

            if ($newRole === 'admin') {
                $user->forceFill([
                    'admin_status' => User::ADMIN_STATUS_APPROVED,
                    'approved_by' => $request->user()->id,
                    'approved_at' => now(),
                    'rejected_reason' => null,
                ])->save();
            }

            $user->tokens()->delete();
            $this->deleteWebSessions($user);

            UserChangeAudit::create([
                'actor_id' => $request->user()->id,
                'target_id' => $user->id,
                'action' => 'role_changed',
                'from_value' => $oldRole,
                'to_value' => $newRole,
            ]);
        }

        return back()->with('success', __('User role updated.'));
    }

    public function updateActive(Request $request): RedirectResponse
    {
        $user = User::query()->findOrFail($request->route('user'));

        $validated = $request->validate([
            'is_active' => ['required', 'boolean'],
        ]);

        $active = (bool) $validated['is_active'];

        if ($user->id === $request->user()->id) {
            return back()->withErrors(['is_active' => __('You cannot deactivate your own account.')]);
        }

        if (! $active && $user->role === 'admin' && $user->is_active && $this->activeAdminCount() <= 1) {
            return back()->withErrors(['is_active' => __('At least one active administrator must remain.')]);
        }

        if ($user->is_active !== $active) {
            $user->update(['is_active' => $active]);

            if (! $active) {
                $user->tokens()->delete();
                $this->deleteWebSessions($user);
            }

            UserChangeAudit::create([
                'actor_id' => $request->user()->id,
                'target_id' => $user->id,
                'action' => $active ? 'activated' : 'deactivated',
                'from_value' => $user->getOriginal('is_active') ? 'active' : 'inactive',
                'to_value' => $active ? 'active' : 'inactive',
            ]);
        }

        return back()->with('success', __('User status updated.'));
    }

    private function activeAdminCount(): int
    {
        return User::query()
            ->where('role', 'admin')
            ->where('is_active', true)
            ->count();
    }

    private function generateTemporaryPassword(): string
    {
        $password = '';

        for ($i = 0; $i < 10; $i++) {
            $password .= (string) random_int(0, 9);
        }

        return $password;
    }

    private function deleteWebSessions(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }
}
