<?php

use App\Http\Controllers\Api\AdvisoryController as ApiAdvisoryController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\DeviceTokenController;
use App\Http\Controllers\Api\HospitalController as ApiHospitalController;
use App\Http\Controllers\Api\IncidentController;
use App\Http\Controllers\Api\PcrController;
use App\Http\Controllers\Api\ResponderController;
use Illuminate\Support\Facades\Route;

Route::post('login', [AuthController::class, 'login'])->name('api.login')->middleware('throttle:api-login');
Route::post('register', [AuthController::class, 'register'])->name('api.register')->middleware('throttle:registration');
Route::post('register/request-otp', [AuthController::class, 'requestOtp'])->name('api.register.request-otp')->middleware('throttle:registration');
Route::post('register/verify-otp', [AuthController::class, 'verifyOtp'])->name('api.register.verify-otp')->middleware('throttle:registration');
Route::post('register/resend-otp', [AuthController::class, 'resendOtp'])->name('api.register.resend-otp')->middleware('throttle:registration');

Route::post('password/forgot', [AuthController::class, 'forgotPassword'])->name('api.password.forgot')->middleware('throttle:password-reset');
Route::post('password/reset', [AuthController::class, 'resetPassword'])->name('api.password.reset')->middleware('throttle:password-reset');

Route::middleware(['auth:sanctum', 'active', 'admin.approved'])->group(function (): void {
    Route::post('logout', [AuthController::class, 'logout'])->name('api.logout');
    Route::get('me', [AuthController::class, 'me'])->name('api.me');
    Route::post('change-password', [AuthController::class, 'changePassword'])->name('api.change-password');
    Route::post('device-token', [DeviceTokenController::class, 'store'])->name('api.device-token.store');
    Route::delete('device-token', [DeviceTokenController::class, 'destroy'])->name('api.device-token.destroy');
    Route::get('advisories', [ApiAdvisoryController::class, 'index'])->name('api.advisories.index');
    Route::get('advisories/{advisory}', [ApiAdvisoryController::class, 'show'])->name('api.advisories.show');
    Route::get('hospitals/nearest', [ApiHospitalController::class, 'nearest'])->name('api.hospitals.nearest');
    Route::post('incidents', [IncidentController::class, 'store'])->name('api.incidents.store');
    Route::get('incidents', [IncidentController::class, 'index'])->name('api.incidents.index');
    Route::get('incidents/{incident}', [IncidentController::class, 'show'])->name('api.incidents.show');
    Route::get('incidents/{incident}/photo', [IncidentController::class, 'photo'])->name('api.incidents.photo');
    Route::get('incidents/{incident}/photos', [IncidentController::class, 'photos'])->name('api.incidents.photos.index');
    Route::post('incidents/{incident}/photos', [IncidentController::class, 'storePhoto'])->name('api.incidents.photos.store');
    Route::delete('incidents/{incident}/photos/{photo}', [IncidentController::class, 'destroyPhoto'])->name('api.incidents.photos.destroy');
    Route::get('incidents/{incident}/voice', [IncidentController::class, 'voice'])->name('api.incidents.voice');
    Route::patch('incidents/{incident}/hospital', [IncidentController::class, 'updateHospital'])->name('api.incidents.hospital');
    Route::patch('incidents/{incident}/casualties', [IncidentController::class, 'updateCasualties'])->name('api.incidents.casualties');

    Route::middleware('responder')->group(function (): void {
        Route::get('responder/alerts', [ResponderController::class, 'alerts'])->name('api.responder.alerts');
        Route::patch('responder/duty', [ResponderController::class, 'updateDuty'])->name('api.responder.duty');
        Route::post('responder/location', [ResponderController::class, 'recordLocation'])->name('api.responder.location');
        Route::post('incidents/{incident}/accept', [IncidentController::class, 'accept'])->name('api.incidents.accept');
        Route::post('incidents/{incident}/status', [IncidentController::class, 'updateStatus'])->name('api.incidents.status');
        Route::post('incidents/{incident}/pcr', [PcrController::class, 'store'])->name('api.incidents.pcr');
    });
});
