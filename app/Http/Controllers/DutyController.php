<?php

namespace App\Http\Controllers;

use App\Models\Incident;
use App\Models\User;
use App\Models\UserChangeAudit;
use App\Support\Push\DutyNotifier;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DutyController extends Controller
{
    /**
     * Show who is on duty right now, along with each account's report activity.
     */
    public function index(): Response
    {
        $reportsFiled = Incident::query()
            ->whereNotNull('reporter_id')
            ->groupBy('reporter_id')
            ->selectRaw('reporter_id, count(*) as total')
            ->pluck('total', 'reporter_id');

        $staff = User::query()
            ->with('barangay:id,name')
            ->whereIn('role', User::RESPONDER_ROLES)
            ->where('responder_status', User::RESPONDER_STATUS_APPROVED)
            ->orderByDesc('on_duty')
            ->orderBy('name')
            ->paginate(15)
            ->through(fn (User $user): array => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'phone' => $user->phone,
                'role' => $user->role,
                'barangay' => $user->barangay?->name,
                'onDuty' => (bool) $user->on_duty,
                'dutyStatus' => $user->duty_status,
                'dutyStartedAt' => $user->duty_started_at?->toIso8601String(),
                'reportsFiled' => (int) ($reportsFiled[$user->id] ?? 0),
            ]);

        $staffQuery = fn () => DB::table('users')
            ->whereIn('role', User::RESPONDER_ROLES)
            ->where('responder_status', User::RESPONDER_STATUS_APPROVED);

        return Inertia::render('duty/index', [
            'staff' => $staff,
            'stats' => [
                'total' => $staffQuery()->count(),
                'onDuty' => $staffQuery()->where('on_duty', true)->count(),
                'offDuty' => $staffQuery()->where('on_duty', false)->count(),
            ],
        ]);
    }

    /**
     * Put a staff member on duty, or take them off duty.
     */
    public function toggle(Request $request): RedirectResponse
    {
        $member = User::query()->findOrFail($request->route('staff'));

        abort_unless(
            $member->isApprovedResponder(),
            403,
            'Administrators are not part of the responder team.',
        );

        // An active mission must never be broken by an admin toggle.
        if (! $member->on_duty && $member->duty_status === 'on_mission') {
            abort(422, __('A responder on an active mission cannot be taken off duty.'));
        }

        $onDuty = ! $member->on_duty;

        // Do not override an active mission when toggling off.
        if (! $onDuty && $member->duty_status === 'on_mission') {
            abort(422, __('A responder on an active mission cannot be taken off duty.'));
        }

        $oldStatus = $member->duty_status;
        $oldOnDuty = (bool) $member->on_duty;
        $newStatus = $onDuty
            ? ($member->duty_status === 'on_mission' ? 'on_mission' : 'available')
            : 'off_duty';

        DB::transaction(function () use ($member, $onDuty, $oldStatus, $newStatus, $request): void {
            $member->update([
                'on_duty' => $onDuty,
                'duty_started_at' => $onDuty ? now() : null,
                'duty_status' => $newStatus,
            ]);

            if ($newStatus !== $oldStatus) {
                UserChangeAudit::create([
                    'actor_id' => $request->user()?->id,
                    'target_id' => $member->id,
                    'action' => 'duty_changed',
                    'from_value' => $oldStatus,
                    'to_value' => $newStatus,
                    'source' => 'admin',
                ]);
            }
        });

        if ($newStatus !== $oldStatus || $onDuty !== $oldOnDuty) {
            DutyNotifier::changed($member, $newStatus);
        }

        return back()->with(
            'success',
            $onDuty
                ? $member->name.' is now on duty.'
                : $member->name.' is now off duty.',
        );
    }
}
