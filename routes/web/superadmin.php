<?php

use App\Http\Controllers\SuperAdmin\SuperAdminController;
use Illuminate\Support\Facades\Route;

/*
 * The platform operator's area. Only accounts made super admin on the server (php artisan routewise:superadmin) get in; everyone else gets 404.
 * It needs no workspace of its own.
 */
Route::middleware(['auth', 'verified', 'superadmin'])->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/', [SuperAdminController::class, 'overview'])->name('overview');
    Route::get('/workspaces', [SuperAdminController::class, 'workspaces'])->name('workspaces');
    Route::get('/workspaces/{workspace:uuid}', [SuperAdminController::class, 'show'])->name('workspace');
    Route::post('/workspaces/{workspace:uuid}/plan', [SuperAdminController::class, 'grant'])->middleware('throttle:30,1')->name('grant');
    Route::post('/workspaces/{workspace:uuid}/suspend', [SuperAdminController::class, 'suspend'])->middleware('throttle:30,1')->name('suspend');
    Route::post('/workspaces/{workspace:uuid}/activate', [SuperAdminController::class, 'activate'])->middleware('throttle:30,1')->name('activate');
    Route::get('/admins', [SuperAdminController::class, 'admins'])->name('admins');
    Route::get('/api-tokens', [SuperAdminController::class, 'tokens'])->name('tokens');
    Route::post('/api-tokens', [SuperAdminController::class, 'makeToken'])->middleware('throttle:10,1')->name('tokens.store');
    Route::delete('/api-tokens/{token}', [SuperAdminController::class, 'revokeToken'])->whereNumber('token')->name('tokens.revoke');
});
