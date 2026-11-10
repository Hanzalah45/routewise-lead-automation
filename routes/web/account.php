<?php

use App\Http\Controllers\Auth\SecurityController;
use App\Http\Controllers\Auth\VerificationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\InvitationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

// The invitation link is readable signed out (it asks you to sign in), but only a signed-in, verified, matching user can accept.
Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:30,1')->name('invitations.show');

// Someone who types or bookmarks the sign-out address lands on the sign-in page instead of a "method not allowed" error.
Route::redirect('/logout', '/login');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    Route::get('/verify-email', [VerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/verify-email/{id}/{hash}', [VerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/verify-email/resend', [VerificationController::class, 'resend'])->middleware('throttle:3,1')->name('verification.send');

    Route::middleware('verified')->group(function () {
        Route::get('/account/security', [SecurityController::class, 'show'])->name('security.show');
        Route::post('/account/security/two-factor', [SecurityController::class, 'begin'])->middleware('throttle:10,1')->name('security.begin');
        Route::post('/account/security/two-factor/confirm', [SecurityController::class, 'confirm'])->middleware('throttle:10,1')->name('security.confirm');
        Route::post('/account/security/two-factor/codes', [SecurityController::class, 'regenerate'])->middleware('throttle:5,1')->name('security.regenerate');
        Route::put('/account/profile', [SecurityController::class, 'updateProfile'])->middleware('throttle:10,1')->name('account.profile');
        Route::put('/account/email', [SecurityController::class, 'changeEmail'])->middleware('throttle:5,1')->name('account.email');
        Route::put('/account/security/password', [SecurityController::class, 'changePassword'])->middleware('throttle:5,1')->name('security.password');
        Route::post('/account/data/export', [SecurityController::class, 'export'])->middleware('throttle:3,1')->name('account.export');
        Route::delete('/account/security/two-factor', [SecurityController::class, 'disable'])->middleware('throttle:5,1')->name('security.disable');

        Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept'])->middleware('throttle:10,1')->name('invitations.accept');

        Route::get('/onboarding', [OnboardingController::class, 'create'])->name('onboarding.create');
        Route::post('/onboarding', [OnboardingController::class, 'store'])->middleware('throttle:10,1')->name('onboarding.store');

        Route::post('/workspaces/{workspace:uuid}/switch', [WorkspaceController::class, 'switch'])->name('workspaces.switch');
    });
});
