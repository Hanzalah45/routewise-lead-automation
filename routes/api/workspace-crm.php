<?php

use App\Http\Controllers\Api\V1\Crm\CompaniesController;
use App\Http\Controllers\Api\V1\Crm\ContactsController;
use App\Http\Controllers\Api\V1\Crm\DealsController;
use App\Http\Controllers\Api\V1\Crm\RecordsController;
use App\Http\Controllers\Api\V1\Crm\TrashController;
use Illuminate\Support\Facades\Route;

// Contacts, companies, deals, pipelines and the trash. Included inside the authenticated /api/v1 group (routes/api.php).
Route::get('contacts', [ContactsController::class, 'index'])->name('contacts.index');
Route::post('contacts', [ContactsController::class, 'store'])->name('contacts.store');
Route::get('contacts/{contact:uuid}', [ContactsController::class, 'show'])->name('contacts.show');
Route::patch('contacts/{contact:uuid}', [ContactsController::class, 'update'])->name('contacts.update');
Route::delete('contacts/{contact:uuid}', [ContactsController::class, 'destroy'])->name('contacts.destroy');
Route::get('contacts/{contact:uuid}/activities', [ContactsController::class, 'activities'])->name('contacts.activities.index');
Route::post('contacts/{contact:uuid}/activities', [ContactsController::class, 'addActivity'])->middleware('throttle:60,1')->name('contacts.activities.store');

Route::get('companies', [CompaniesController::class, 'index'])->name('companies.index');
Route::post('companies', [CompaniesController::class, 'store'])->name('companies.store');
Route::get('companies/{company:uuid}', [CompaniesController::class, 'show'])->name('companies.show');
Route::patch('companies/{company:uuid}', [CompaniesController::class, 'update'])->name('companies.update');
Route::delete('companies/{company:uuid}', [CompaniesController::class, 'destroy'])->name('companies.destroy');

Route::get('pipelines', [DealsController::class, 'pipelines'])->name('pipelines.index');
Route::get('pipelines/{pipeline}/board', [DealsController::class, 'board'])->whereNumber('pipeline')->name('pipelines.board');

Route::get('deals', [DealsController::class, 'index'])->name('deals.index');
Route::post('deals', [DealsController::class, 'store'])->name('deals.store');
Route::get('deals/{deal:uuid}', [DealsController::class, 'show'])->name('deals.show');
Route::patch('deals/{deal:uuid}', [DealsController::class, 'update'])->name('deals.update');
Route::delete('deals/{deal:uuid}', [DealsController::class, 'destroy'])->name('deals.destroy');
Route::post('deals/{deal:uuid}/move', [DealsController::class, 'move'])->name('deals.move');
Route::get('deals/{deal:uuid}/activities', [DealsController::class, 'activities'])->name('deals.activities.index');
Route::post('deals/{deal:uuid}/activities', [DealsController::class, 'addActivity'])->middleware('throttle:60,1')->name('deals.activities.store');

// Tags, the workspace's own fields and tasks.
Route::middleware('throttle:60,1')->group(function () {
    Route::post('contacts/{contact:uuid}/tags', [RecordsController::class, 'tagContact'])->name('contacts.tags.store');
    Route::delete('contacts/{contact:uuid}/tags/{tag}', [RecordsController::class, 'untagContact'])->whereNumber('tag')->name('contacts.tags.destroy');
    Route::post('companies/{company:uuid}/tags', [RecordsController::class, 'tagCompany'])->name('companies.tags.store');
    Route::delete('companies/{company:uuid}/tags/{tag}', [RecordsController::class, 'untagCompany'])->whereNumber('tag')->name('companies.tags.destroy');
    Route::post('deals/{deal:uuid}/tags', [RecordsController::class, 'tagDeal'])->name('deals.tags.store');
    Route::delete('deals/{deal:uuid}/tags/{tag}', [RecordsController::class, 'untagDeal'])->whereNumber('tag')->name('deals.tags.destroy');
    Route::post('contacts/{contact:uuid}/details', [RecordsController::class, 'contactDetails'])->name('contacts.details');
    Route::post('deals/{deal:uuid}/details', [RecordsController::class, 'dealDetails'])->name('deals.details');
});
Route::post('activities/{activity}/toggle', [RecordsController::class, 'toggleTask'])->whereNumber('activity')->name('activities.toggle');

// The 30-day trash. As on screen, a viewer has no access.
Route::middleware('can:act')->group(function () {
    Route::get('trash', [TrashController::class, 'index'])->name('trash.index');
    Route::post('trash/{trashItem}/restore', [TrashController::class, 'restore'])->whereNumber('trashItem')->middleware('throttle:60,1')->name('trash.restore');
    Route::delete('trash/{trashItem}', [TrashController::class, 'destroy'])->whereNumber('trashItem')->name('trash.destroy');
});
