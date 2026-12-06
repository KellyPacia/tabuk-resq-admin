<?php

namespace App\Http\Controllers;

use App\Actions\Teams\CreateTeam;
use App\Mail\AdminAccountApprovedMail;
use App\Mail\AdminAccountRejectedMail;
use App\Models\User;
use App\Models\UserChangeAudit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Inertia\Inertia;
use Inertia\Response;

class AdminApprovalController extends Controller
{
    public function __construct(private CreateTeam $createTeam)
    {
        //
    }

    /**
     * Review administrator accounts that registered and are waiting for approval.
     */
    public function index(Request $request): Response
    {
        $requests = $this->requests()
            ->with('adminApprover:id,name')
            ->orderByRaw("case admin_status when 'pending' then 0 else 1 end")
            ->orderByDesc('requested_at')
            ->paginate(15)
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'requestedAt' => $user->requested_at?->toIso8601String(),
                'requestedIp' => $user->requested_ip,
                'status' => $user->admin_status,
                'approvedBy' => $user->adminApprover?->name,
                'reviewedAt' => $user->approved_at?->toIso8601String(),
                'rejectReason' => $user->rejected_reason,
                'isSelf' => $user->id === $request->user()->id,
            ]);

        $user = $request->user();

        $notifications = $user->notifications()
            ->latest()
            ->limit(5)
            ->get()
            ->map(fn ($notification): array => [
                'id' => $notification->id,
                'name' => $notification->data['name'] ?? null,
                'email' => $notification->data['email'] ?? null,
                'createdAt' => $notification->created_at?->toIso8601String(),
                'read' => $notification->read_at !== null,
            ]);

        $user->unreadNotifications()->update(['read_at' => now()]);

        $all = $this->requests();

        return Inertia::render('admin-approvals/index', [
            'requests' => $requests,
            'notifications' => $notifications,
            'stats' => [
                'pending' => (clone $all)->where('admin_status', User::ADMIN_STATUS_PENDING)->count(),
                'approved' => (clone $all)->where('admin_status', User::ADMIN_STATUS_APPROVED)->count(),
                'rejected' => (clone $all)->where('admin_status', User::ADMIN_STATUS_REJECTED)->count(),
            ],
        ]);
    }

    /**
     * Approve an administrator account request.
     */
    public function approve(Request $request): RedirectResponse
    {
        $target = $this->target($request);

        abort_if($target->id === $request->user()->id, 422, __('You cannot approve your own account.'));

        DB::transaction(function () use ($request, $target): void {
            $target->forceFill([
                'admin_status' => User::ADMIN_STATUS_APPROVED,
                'approved_by' => $request->user()->id,
                'approved_at' => now(),
                'rejected_reason' => null,
                'is_active' => true,
                'email_verified_at' => $target->email_verified_at ?? now(),
            ])->save();

            if ($target->personalTeam() === null) {
                $this->createTeam->handle($target, $target->name."'s Team", isPersonal: true);
            }

            UserChangeAudit::create([
                'actor_id' => $request->user()->id,
                'target_id' => $target->id,
                'action' => 'admin_approved',
                'from_value' => User::ADMIN_STATUS_PENDING,
                'to_value' => User::ADMIN_STATUS_APPROVED,
                'source' => 'admin_approvals',
            ]);
        });

        Mail::to($target->email)->send(new AdminAccountApprovedMail($target->name));

        return back()->with('success', $target->name.' can now sign in as an administrator.');
    }

    /**
     * Decline an administrator account request, recording the reason.
     */
    public function reject(Request $request): RedirectResponse
    {
        $target = $this->target($request);

        abort_if($target->id === $request->user()->id, 422, __('You cannot reject your own account.'));

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($request, $target, $validated): void {
            $target->forceFill([
                'admin_status' => User::ADMIN_STATUS_REJECTED,
                'approved_by' => $request->user()->id,
                'approved_at' => null,
                'rejected_reason' => $validated['reason'],
            ])->save();

            $target->tokens()->delete();

            if (config('session.driver') === 'database') {
                DB::table(config('session.table', 'sessions'))
                    ->where('user_id', $target->id)
                    ->delete();
            }

            UserChangeAudit::create([
                'actor_id' => $request->user()->id,
                'target_id' => $target->id,
                'action' => 'admin_rejected',
                'from_value' => User::ADMIN_STATUS_PENDING,
                'to_value' => User::ADMIN_STATUS_REJECTED,
                'source' => 'admin_approvals',
            ]);
        });

        Mail::to($target->email)->send(new AdminAccountRejectedMail($target->name, $validated['reason']));

        return back()->with('success', $target->name."'s admin account request was rejected.");
    }

    /**
     * Administrator accounts that registered themselves and need review.
     */
    private function requests()
    {
        return User::query()
            ->where('role', 'admin')
            ->whereNotNull('requested_at')
            ->whereIn('admin_status', User::ADMIN_STATUSES);
    }

    private function target(Request $request): User
    {
        $target = User::query()->findOrFail($request->route('user'));

        abort_unless($target->role === 'admin', 422, __('This account is not an administrator request.'));

        return $target;
    }
}
