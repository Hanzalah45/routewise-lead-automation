<?php

use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SeoController;
use App\Site\PageCatalog;
use Illuminate\Support\Facades\Route;

// The public marketing website. No sign-in needed; nothing here reads customer data.
Route::get('/', HomeController::class)->name('site.home');

Route::get('/resources', [PageController::class, 'resources'])->name('site.resources');
Route::get('/resources/{slug}', [PageController::class, 'article'])->where('slug', '[a-z0-9-]+')->name('site.article');

Route::get('/contact', [ContactController::class, 'show'])->name('site.contact');
Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,10')->name('site.contact.send');

Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('site.sitemap');
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('site.robots');

// /features, /pricing, /security ... one route per catalogued page, named site.<slug>.
foreach (array_keys(PageCatalog::all()) as $slug) {
    Route::get("/{$slug}", [PageController::class, 'show'])->defaults('page', $slug)->name("site.{$slug}");
}
