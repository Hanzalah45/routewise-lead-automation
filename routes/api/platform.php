<?php

use App\Http\Controllers\Api\V1\Admin\PlatformController;
use Illuminate\Support\Facades\Route;

// Super admin endpoints (/api/v1/admin, platform token only).
Route::get('overview', [PlatformController::class, 'overview'])->name('overview');
Route::get('workspaces', [PlatformController::class, 'workspaces'])->name('workspaces');
Route::get('workspaces/{workspace:uuid}', [PlatformController::class, 'show'])->name('workspaces.show');
Route::post('workspaces/{workspace:uuid}/plan', [PlatformController::class, 'grant'])->name('workspaces.plan');
Route::post('workspaces/{workspace:uuid}/suspend', [PlatformController::class, 'suspend'])->name('workspaces.suspend');
Route::post('workspaces/{workspace:uuid}/activate', [PlatformController::class, 'activate'])->name('workspaces.activate');
Route::get('admins', [PlatformController::class, 'admins'])->name('admins');
