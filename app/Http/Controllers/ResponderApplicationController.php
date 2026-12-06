<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ResponderApplicationController extends Controller
{
    /**
     * Show the responder applications an administrator can review.
     */
    public function index(): Response
    {
        $applications = $this->applications()
            ->with('responderReviewer:id,name')
            ->orderByRaw("case responder_status when 'pending' then 0 when 'approved' then 1 else 2 end")
            ->orderByDesc('created_at')
            ->paginate(15)
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'emailVerified' => $user->email_verified_at !== null,
                'phone' => $user->phone,
                'responderIdNumber' => $user->responder_id_number,
                'responderAgency' => $user->responder_agency,
                'status' => $this->status($user),
                'appliedAt' => $user->created_at?->toIso8601String(),
                'reviewedBy' => $user->responderReviewer?->name,
                'reviewedAt' => $user->responder_reviewed_at?->toIso8601String(),
                'rejectReason' => $user->responder_reject_reason,
            ]);

        return Inertia::render('responder-applications/index', [
            'applications' => $applications,
            'stats' => [
                'pending' => $this->applications()->where('responder_status', User::RESPONDER_STATUS_PENDING)->count(),
                'approved' => $this->applications()->where('responder_status', User::RESPONDER_STATUS_APPROVED)->count(),
                'rejected' => $this->applications()->where('responder_status', User::RESPONDER_STATUS_REJECTED)->count(),
            ],
        ]);
    }

    /**
     * Promote an applicant into the responder team.
     */
    public function approve(Request $request): RedirectResponse
    {
        $applicant = $this->applicant($request);

        $applicant->update([
            'role' => 'responder',
            'responder_status' => User::RESPONDER_STATUS_APPROVED,
            'on_duty' => false,
            'duty_started_at' => null,
            'approved_at' => now(),
            'responder_reviewed_by' => $request->user()->id,
            'responder_reviewed_at' => now(),
            'responder_reject_reason' => null,
        ]);

        return back()->with('success', $applicant->name.' is now an approved responder.');
    }

    /**
     * Decline an application, recording the reason.
     */
    public function reject(Request $request): RedirectResponse
    {
        $applicant = $this->applicant($request);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ]);

        $applicant->update([
            'responder_status' => User::RESPONDER_STATUS_REJECTED,
            'on_duty' => false,
            'duty_started_at' => null,
            'responder_reviewed_by' => $request->user()->id,
            'responder_reviewed_at' => now(),
            'responder_reject_reason' => $validated['reason'],
        ]);

        return back()->with('success', $applicant->name."'s application was rejected.");
    }

    /**
     * Remove an approved responder from the team and revoke their app access.
     */
    public function revoke(Request $request): RedirectResponse
    {
        $applicant = $this->applicant($request);

        abort_unless($applicant->isApprovedResponder(), 422, __('Only an approved responder can be revoked.'));

        $applicant->tokens()->delete();

        if (config('session.driver') === 'database') {
            DB::table(config('session.table', 'sessions'))
                ->where('user_id', $applicant->id)
                ->delete();
        }

        $applicant->update([
            'role' => 'citizen',
            'responder_status' => User::RESPONDER_STATUS_REJECTED,
            'on_duty' => false,
            'duty_started_at' => null,
            'responder_reviewed_by' => $request->user()->id,
            'responder_reviewed_at' => now(),
            'responder_reject_reason' => __('Responder access revoked by an administrator.'),
        ]);

        return back()->with('success', $applicant->name.' is no longer a responder.');
    }

    /**
     * Everyone who applied to the responder team, including the seeded staff.
     */
    private function applications(): Builder
    {
        return User::query()->where('responder_status', '!=', User::RESPONDER_STATUS_NONE);
    }

    private function applicant(Request $request): User
    {
        return User::query()->findOrFail($request->route('applicant'));
    }

    private function status(User $user): string
    {
        if ($user->isApprovedResponder()) {
            return User::RESPONDER_STATUS_APPROVED;
        }

        return in_array($user->responder_status, User::RESPONDER_STATUSES, true)
            ? $user->responder_status
            : User::RESPONDER_STATUS_NONE;
    }
}
