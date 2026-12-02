<?php

use App\Http\Controllers\Api\V1\ActivitiesController;
use App\Http\Controllers\Api\V1\LeadsController;
use App\Http\Controllers\Api\V1\MeController;
use Illuminate\Support\Facades\Route;

// Leads, follow-ups and meetings. Included inside the authenticated /api/v1 group (routes/api.php).
Route::get('me', MeController::class)->name('me');

Route::get('leads', [LeadsController::class, 'index'])->name('leads.index');
Route::post('leads', [LeadsController::class, 'store'])->name('leads.store');
Route::get('leads/{lead:uuid}', [LeadsController::class, 'show'])->name('leads.show');
Route::get('leads/{lead:uuid}/events', [LeadsController::class, 'events'])->name('leads.events');
Route::get('leads/{lead:uuid}/messages', [LeadsController::class, 'messages'])->name('leads.messages');
Route::post('leads/{lead:uuid}/assign', [LeadsController::class, 'assign'])->name('leads.assign');
Route::post('leads/{lead:uuid}/temperature', [LeadsController::class, 'temperature'])->name('leads.temperature');
Route::post('leads/{lead:uuid}/contacted', [LeadsController::class, 'contacted'])->name('leads.contacted');
Route::post('leads/{lead:uuid}/notes', [LeadsController::class, 'note'])->name('leads.notes');
Route::post('leads/{lead:uuid}/close', [LeadsController::class, 'close'])->name('leads.close');
Route::post('leads/{lead:uuid}/reopen', [LeadsController::class, 'reopen'])->name('leads.reopen');
Route::post('leads/{lead:uuid}/spam', [LeadsController::class, 'spam'])->name('leads.spam');
Route::post('leads/{lead:uuid}/rescore', [LeadsController::class, 'rescore'])->name('leads.rescore');
Route::post('leads/{lead:uuid}/email', [LeadsController::class, 'email'])->middleware('throttle:20,1')->name('leads.email');
Route::post('leads/{lead:uuid}/whatsapp', [LeadsController::class, 'whatsapp'])->middleware('throttle:20,1')->name('leads.whatsapp');

Route::get('follow-ups', [ActivitiesController::class, 'followUps'])->name('followups.index');
Route::post('leads/{lead:uuid}/follow-ups', [ActivitiesController::class, 'scheduleFollowUp'])->name('followups.store');
Route::post('follow-ups/{followUp}/complete', [ActivitiesController::class, 'completeFollowUp'])->name('followups.complete');
Route::post('follow-ups/{followUp}/cancel', [ActivitiesController::class, 'cancelFollowUp'])->name('followups.cancel');

Route::get('meetings', [ActivitiesController::class, 'meetings'])->name('meetings.index');
Route::post('leads/{lead:uuid}/meetings', [ActivitiesController::class, 'planMeeting'])->name('meetings.store');
Route::post('meetings/{meeting}/cancel', [ActivitiesController::class, 'cancelMeeting'])->name('meetings.cancel');
