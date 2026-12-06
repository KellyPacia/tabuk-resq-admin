<?php

use App\Http\Controllers\AdminApprovalController;
use App\Http\Controllers\AdvisoryController;
use App\Http\Controllers\AvailabilityController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DutyController;
use App\Http\Controllers\HospitalController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\IncidentTrendController;
use App\Http\Controllers\LiveDispatchController;
use App\Http\Controllers\PasswordResetController;
use App\Http\Controllers\RemarksController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ResponderApplicationController;
use App\Http\Controllers\ResponderController;
use App\Http\Controllers\ResponseTimeController;
use App\Http\Controllers\Teams\TeamInvitationController;
use App\Http\Controllers\UserController;
use App\Http\Middleware\EnsureTeamMembership;
use App\Http\Middleware\EnsureUserIsAdmin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request) {
    if (! $request->user()) {
        return redirect()->route('login');
    }

    $team = $request->user()->currentTeam ?? $request->user()->personalTeam();

    abort_if(! $team, 403);

    return redirect()->route('dashboard', ['current_team' => $team->slug]);
})->name('home');

Route::get('/dashboard', function (Request $request) {
    $user = $request->user();

    abort_if(! $user, 403);

    $team = $user->currentTeam ?? $user->personalTeam();

    abort_if(! $team, 403);

    return redirect()->route('dashboard', ['current_team' => $team->slug]);
})->middleware('auth')->name('dashboard.without-team');

Route::prefix('{current_team}')
    ->middleware(['auth', 'active', EnsureUserIsAdmin::class, EnsureTeamMembership::class])
    ->group(function () {
        Route::get('dashboard', DashboardController::class)->name('dashboard');
        Route::get('dashboard/live-incidents', [LiveDispatchController::class, 'newIncidents'])->name('dashboard.live-incidents');
        Route::get('dashboard/tracking', [LiveDispatchController::class, 'tracking'])->name('dashboard.tracking');
        Route::get('incidents', [IncidentController::class, 'index'])->name('incidents.index');
        Route::get('incidents/create', [IncidentController::class, 'create'])->name('incidents.create');
        Route::post('incidents', [IncidentController::class, 'store'])->name('incidents.store');
        Route::get('incidents/export', [IncidentController::class, 'export'])->name('incidents.export');
        Route::get('incidents/{incident}', [IncidentController::class, 'show'])->name('incidents.show');
        Route::get('incidents/{incident}/photo', [IncidentController::class, 'photo'])->name('incidents.photo');
        Route::get('incidents/{incident}/pcr/print', [IncidentController::class, 'pcrPrint'])->name('incidents.pcr.print');
        Route::get('incidents/{incident}/pcr/pdf', [IncidentController::class, 'pcrPdf'])->name('incidents.pcr.pdf');
        Route::get('incidents/{incident}/report/print', [IncidentController::class, 'reportPrint'])->name('incidents.report.print');
        Route::get('incidents/{incident}/report/pdf', [IncidentController::class, 'reportPdf'])->name('incidents.report.pdf');
        Route::get('incidents/{incident}/voice', [IncidentController::class, 'voice'])->name('incidents.voice');
        Route::patch('incidents/{incident}/dispatch', [IncidentController::class, 'dispatch'])->name('incidents.dispatch');
        Route::patch('incidents/{incident}/casualties', [IncidentController::class, 'updateCasualties'])->name('incidents.casualties');
        Route::delete('incidents', [IncidentController::class, 'destroySelected'])->name('incidents.destroy-selected');
        Route::delete('incidents/{incident}', [IncidentController::class, 'destroy'])->name('incidents.destroy');
        Route::get('remarks', [RemarksController::class, 'index'])->name('remarks.index');
        Route::get('reports', [ReportController::class, 'index'])->name('reports.index');
        Route::post('reports/generate', [ReportController::class, 'generate'])->name('reports.generate');
        Route::get('reports/{report}', [ReportController::class, 'show'])->name('reports.show');
        Route::get('reports/{report}/print', [ReportController::class, 'print'])->name('reports.print');
        Route::get('reports/{report}/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
        Route::get('reports/{report}/excel', [ReportController::class, 'excel'])->name('reports.excel');
        Route::get('responders', [ResponderController::class, 'index'])->name('responders.index');
        Route::post('users/{user}/reset-password', [PasswordResetController::class, 'store'])->name('users.reset-password');
        Route::get('advisories', [AdvisoryController::class, 'index'])->name('advisories.index');
        Route::get('advisories/archived', [AdvisoryController::class, 'archived'])->name('advisories.archived');
        Route::post('advisories', [AdvisoryController::class, 'store'])->name('advisories.store');
        Route::patch('advisories/{advisory}/archive', [AdvisoryController::class, 'archive'])->name('advisories.archive');
        Route::get('responder-applications', [ResponderApplicationController::class, 'index'])->name('responder-applications.index');
        Route::get('admin-approvals', [AdminApprovalController::class, 'index'])->name('admin-approvals.index');
        Route::patch('admin-approvals/{user}/approve', [AdminApprovalController::class, 'approve'])->name('admin-approvals.approve');
        Route::patch('admin-approvals/{user}/reject', [AdminApprovalController::class, 'reject'])->name('admin-approvals.reject');
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::post('users', [UserController::class, 'store'])->name('users.store');
        Route::patch('users/{user}/role', [UserController::class, 'updateRole'])->name('users.update-role');
        Route::patch('users/{user}/active', [UserController::class, 'updateActive'])->name('users.update-active');
        Route::patch('responder-applications/{applicant}/approve', [ResponderApplicationController::class, 'approve'])->name('responder-applications.approve');
        Route::patch('responder-applications/{applicant}/reject', [ResponderApplicationController::class, 'reject'])->name('responder-applications.reject');
        Route::patch('responder-applications/{applicant}/revoke', [ResponderApplicationController::class, 'revoke'])->name('responder-applications.revoke');
        Route::get('duty', [DutyController::class, 'index'])->name('duty.index');
        Route::patch('duty/{staff}', [DutyController::class, 'toggle'])->name('duty.toggle');
        Route::get('availability', [AvailabilityController::class, 'index'])->name('availability.index');
        Route::get('hospitals', [HospitalController::class, 'index'])->name('hospitals.index');
        Route::post('hospitals', [HospitalController::class, 'store'])->name('hospitals.store');
        Route::patch('hospitals/{hospital}', [HospitalController::class, 'update'])->name('hospitals.update');
        Route::patch('hospitals/{hospital}/active', [HospitalController::class, 'toggleActive'])->name('hospitals.toggle-active');
        Route::patch('hospitals/{hospital}/verify', [HospitalController::class, 'verify'])->name('hospitals.verify');
        Route::delete('hospitals/{hospital}', [HospitalController::class, 'destroy'])->name('hospitals.destroy');
        Route::get('analytics/response-times', [ResponseTimeController::class, 'index'])->name('analytics.response-times');
        Route::get('analytics/incident-trends', [IncidentTrendController::class, 'index'])->name('analytics.incident-trends');
    });

Route::middleware(['auth'])->group(function () {
    Route::post('invitations/{invitation}/accept', [TeamInvitationController::class, 'accept'])->name('invitations.accept');
    Route::delete('invitations/{invitation}', [TeamInvitationController::class, 'decline'])->name('invitations.decline');
});

require __DIR__.'/settings.php';
