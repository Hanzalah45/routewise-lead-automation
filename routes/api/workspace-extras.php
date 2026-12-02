<?php

use App\Http\Controllers\Api\V1\Extras\AttachmentsController;
use App\Http\Controllers\Api\V1\Extras\AutomationsController;
use App\Http\Controllers\Api\V1\Extras\CallsController;
use App\Http\Controllers\Api\V1\Extras\CustomFieldsController;
use App\Http\Controllers\Api\V1\Extras\InboxController;
use App\Http\Controllers\Api\V1\Extras\MentionsController;
use App\Http\Controllers\Api\V1\Extras\PipelinesController;
use App\Http\Controllers\Api\V1\Extras\ReviewsController;
use App\Http\Controllers\Api\V1\Extras\RolesController;
use App\Http\Controllers\Api\V1\Extras\SearchController;
use App\Http\Controllers\Api\V1\Extras\TagsController;
use App\Http\Controllers\Api\V1\Extras\TeamsController;
use Illuminate\Support\Facades\Route;

// Automations, tags, fields, teams, pipelines, calls, inbox, search and roles. Included inside the authenticated /api/v1 group. The guards match the web routes.
Route::get('search', SearchController::class)->middleware('throttle:120,1')->name('search');
Route::get('inbox/conversations', InboxController::class)->name('inbox.conversations');
Route::get('mentions', [MentionsController::class, 'index'])->name('mentions.index');
Route::post('mentions/read-all', [MentionsController::class, 'readAll'])->middleware('throttle:30,1')->name('mentions.read-all');
Route::get('leads/{lead:uuid}/files', AttachmentsController::class)->name('leads.files');

Route::get('automations', [AutomationsController::class, 'index'])->name('automations.index');
Route::get('automations/{automation}', [AutomationsController::class, 'show'])->whereNumber('automation')->name('automations.show');
Route::get('automations/{automation}/runs', [AutomationsController::class, 'runs'])->whereNumber('automation')->name('automations.runs');
Route::get('automation-runs', [AutomationsController::class, 'allRuns'])->name('automation-runs.index');

Route::get('calls', [CallsController::class, 'index'])->name('calls.index');
Route::get('calls/{call:uuid}', [CallsController::class, 'show'])->name('calls.show');

// Members and above.
Route::middleware('can:act')->group(function () {
    Route::get('tags', [TagsController::class, 'index'])->name('tags.index');
    Route::put('tags/{tag}', [TagsController::class, 'update'])->whereNumber('tag')->middleware('throttle:60,1')->name('tags.update');
    Route::delete('tags/{tag}', [TagsController::class, 'destroy'])->whereNumber('tag')->name('tags.destroy');
    Route::post('leads/{lead:uuid}/tags', [TagsController::class, 'attach'])->middleware('throttle:60,1')->name('leads.tags.store');
    Route::delete('leads/{lead:uuid}/tags/{tag}', [TagsController::class, 'detach'])->whereNumber('tag')->middleware('throttle:60,1')->name('leads.tags.destroy');
    Route::post('calls/{call:uuid}/outcome', [CallsController::class, 'outcome'])->middleware('throttle:60,1')->name('calls.outcome');
});

// People who may review calls.
Route::post('calls/{call:uuid}/attach', [CallsController::class, 'attach'])->middleware('can:review')->name('calls.attach');

// Admins and owners only.
Route::middleware('can:manage')->group(function () {
    Route::post('automations', [AutomationsController::class, 'store'])->name('automations.store');
    Route::put('automations/{automation}', [AutomationsController::class, 'update'])->whereNumber('automation')->name('automations.update');
    Route::post('automations/{automation}/on', [AutomationsController::class, 'on'])->whereNumber('automation')->name('automations.on');
    Route::post('automations/{automation}/off', [AutomationsController::class, 'off'])->whereNumber('automation')->name('automations.off');
    Route::delete('automations/{automation}', [AutomationsController::class, 'destroy'])->whereNumber('automation')->name('automations.destroy');

    Route::get('custom-fields', [CustomFieldsController::class, 'index'])->name('custom-fields.index');
    Route::post('custom-fields', [CustomFieldsController::class, 'store'])->middleware('throttle:30,1')->name('custom-fields.store');
    Route::put('custom-fields/{customField}', [CustomFieldsController::class, 'update'])->whereNumber('customField')->middleware('throttle:60,1')->name('custom-fields.update');
    Route::delete('custom-fields/{customField}', [CustomFieldsController::class, 'destroy'])->whereNumber('customField')->name('custom-fields.destroy');

    Route::get('teams', [TeamsController::class, 'index'])->name('teams.index');
    Route::post('teams', [TeamsController::class, 'store'])->middleware('throttle:30,1')->name('teams.store');
    Route::put('teams/{team:uuid}', [TeamsController::class, 'update'])->name('teams.update');
    Route::delete('teams/{team:uuid}', [TeamsController::class, 'destroy'])->name('teams.destroy');
    Route::put('owners/{owner}/team', [TeamsController::class, 'assign'])->whereNumber('owner')->name('owners.team');

    Route::post('pipelines', [PipelinesController::class, 'store'])->middleware('throttle:20,1')->name('pipelines.store');
    Route::put('pipelines/{pipeline}', [PipelinesController::class, 'update'])->whereNumber('pipeline')->middleware('throttle:30,1')->name('pipelines.update');
    Route::delete('pipelines/{pipeline}', [PipelinesController::class, 'destroy'])->whereNumber('pipeline')->name('pipelines.destroy');
    Route::post('pipelines/{pipeline}/stages', [PipelinesController::class, 'addStage'])->whereNumber('pipeline')->name('pipelines.stages.store');
    Route::put('pipelines/{pipeline}/stages/{stage}', [PipelinesController::class, 'updateStage'])->whereNumber(['pipeline', 'stage'])->name('pipelines.stages.update');
    Route::post('pipelines/{pipeline}/stages/{stage}/move', [PipelinesController::class, 'moveStage'])->whereNumber(['pipeline', 'stage'])->name('pipelines.stages.move');
    Route::delete('pipelines/{pipeline}/stages/{stage}', [PipelinesController::class, 'destroyStage'])->whereNumber(['pipeline', 'stage'])->name('pipelines.stages.destroy');

    Route::get('roles', [RolesController::class, 'index'])->name('roles.index');
    Route::post('roles', [RolesController::class, 'store'])->middleware('throttle:30,1')->name('roles.store');
    Route::put('roles/{role}', [RolesController::class, 'update'])->whereNumber('role')->name('roles.update');
    Route::delete('roles/{role}', [RolesController::class, 'destroy'])->whereNumber('role')->name('roles.destroy');

    Route::get('settings/reviews', ReviewsController::class)->name('reviews.show');
});
