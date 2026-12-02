<?php

use App\Http\Controllers\Api\V1\Settings\AccountController;
use App\Http\Controllers\Api\V1\Settings\DoNotContactController;
use App\Http\Controllers\Api\V1\Settings\OwnersController;
use App\Http\Controllers\Api\V1\Settings\ReportsController;
use App\Http\Controllers\Api\V1\Settings\ResponseTimeController;
use App\Http\Controllers\Api\V1\Settings\SavedRepliesController;
use App\Http\Controllers\Api\V1\Settings\ScoringController;
use App\Http\Controllers\Api\V1\Settings\SourcesController;
use App\Http\Controllers\Api\V1\Settings\TeamController;
use Illuminate\Support\Facades\Route;

// Configuration, team and reports. Included inside the authenticated /api/v1 group (routes/api.php). The guards match the web routes.
Route::get('owners', [OwnersController::class, 'index'])->name('owners.index');
Route::get('owners/{owner}', [OwnersController::class, 'show'])->name('owners.show');
Route::get('sources', [SourcesController::class, 'index'])->name('sources.index');
Route::get('scoring/rules', [ScoringController::class, 'index'])->name('scoring.index');
Route::post('scoring/simulate', [ScoringController::class, 'simulate'])->middleware('throttle:60,1')->name('scoring.simulate');
Route::get('settings/response-time', [ResponseTimeController::class, 'show'])->name('response-time.show');

// Saved replies and the do-not-contact list: everyone who can work leads.
Route::middleware('can:act')->group(function () {
    Route::get('saved-replies', [SavedRepliesController::class, 'index'])->name('saved-replies.index');
    Route::post('saved-replies', [SavedRepliesController::class, 'store'])->middleware('throttle:30,1')->name('saved-replies.store');
    Route::put('saved-replies/{savedReply}', [SavedRepliesController::class, 'update'])->whereNumber('savedReply')->middleware('throttle:60,1')->name('saved-replies.update');
    Route::delete('saved-replies/{savedReply}', [SavedRepliesController::class, 'destroy'])->whereNumber('savedReply')->name('saved-replies.destroy');
    Route::get('do-not-contact', [DoNotContactController::class, 'index'])->name('do-not-contact.index');
    Route::post('do-not-contact', [DoNotContactController::class, 'store'])->middleware('throttle:30,1')->name('do-not-contact.store');
    Route::delete('do-not-contact/{block}', [DoNotContactController::class, 'destroy'])->whereNumber('block')->name('do-not-contact.destroy');
});

// Admins and owners only.
Route::middleware('can:manage')->group(function () {
    Route::post('owners', [OwnersController::class, 'store'])->name('owners.store');
    Route::put('owners/{owner}', [OwnersController::class, 'update'])->name('owners.update');
    Route::post('sources', [SourcesController::class, 'store'])->name('sources.store');
    Route::post('sources/{source}/pause', [SourcesController::class, 'pause'])->whereNumber('source')->name('sources.pause');
    Route::post('sources/{source}/resume', [SourcesController::class, 'resume'])->whereNumber('source')->name('sources.resume');
    Route::post('sources/{source}/rotate', [SourcesController::class, 'rotate'])->whereNumber('source')->name('sources.rotate');
    Route::put('scoring/rules', [ScoringController::class, 'update'])->name('scoring.update');
    Route::put('settings/response-time', [ResponseTimeController::class, 'update'])->name('response-time.update');
    Route::get('settings/booking', [AccountController::class, 'booking'])->name('booking.show');

    Route::get('team/members', [TeamController::class, 'members'])->name('team.members');
    Route::put('team/members/{member}', [TeamController::class, 'updateRole'])->whereNumber('member')->name('team.role');
    Route::delete('team/members/{member}', [TeamController::class, 'remove'])->whereNumber('member')->name('team.remove');
    Route::get('team/invitations', [TeamController::class, 'invitations'])->name('team.invitations');
    Route::post('team/invitations', [TeamController::class, 'invite'])->middleware('throttle:20,1')->name('team.invite');
    Route::delete('team/invitations/{invitation}', [TeamController::class, 'revoke'])->whereNumber('invitation')->name('team.revoke');

    Route::get('audit-log', [AccountController::class, 'auditLog'])->name('audit.index');
    Route::get('plan', [AccountController::class, 'plan'])->name('plan.show');
});

// Reports: every role reads them, except the call report.
Route::get('reports/dashboard', [ReportsController::class, 'dashboard'])->middleware('throttle:60,1')->name('reports.dashboard');
Route::get('reports/sources', [ReportsController::class, 'sources'])->name('reports.sources');
Route::get('reports/pipeline', [ReportsController::class, 'pipeline'])->middleware('throttle:30,1')->name('reports.pipeline');
Route::get('reports/calls', [ReportsController::class, 'calls'])->middleware('can:review')->name('reports.calls');
