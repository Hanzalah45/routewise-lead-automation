<?php

use App\Http\Controllers\Site\ContactController;
use App\Http\Controllers\Site\HomeController;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SeoController;
use App\Http\Middleware\CanonicalUrl;
use App\Site\PageCatalog;
use Illuminate\Support\Facades\Route;

// The public marketing website. No sign-in needed; nothing here reads customer data.
// CanonicalUrl gives every page a single URL: "/pricing/" is redirected once to "/pricing".
Route::middleware(CanonicalUrl::class)->group(function () {
    Route::get('/', HomeController::class)->name('site.home');

    Route::get('/resources', [PageController::class, 'resources'])->name('site.resources');
    Route::get('/resources/{slug}', [PageController::class, 'article'])->where('slug', '[a-z0-9-]+')->name('site.article');

    Route::get('/contact', [ContactController::class, 'show'])->name('site.contact');
    Route::post('/contact', [ContactController::class, 'store'])->middleware('throttle:5,10')->name('site.contact.send');

    Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('site.sitemap');
    Route::get('/robots.txt', [SeoController::class, 'robots'])->name('site.robots');

    // The old address of the Platform page keeps working.
    Route::permanentRedirect('/features', '/platform');

    // The data processing terms as a file a customer can keep or sign.
    Route::get('/dpa/download', [PageController::class, 'downloadDpa'])->name('site.dpa.download');

    // /platform, /pricing, /security ... one route per catalogued page, named site.<slug>.
    foreach (array_keys(PageCatalog::all()) as $slug) {
        Route::get("/{$slug}", [PageController::class, 'show'])->defaults('page', $slug)->name("site.{$slug}");
    }
});

// A person's private calendar feed. The secret in the address is the key; anything wrong answers a plain 404.
Route::get('/calendar/{token}.ics', [\App\Http\Controllers\CalendarFeedController::class, 'feed'])->where('token', '[A-Za-z0-9]{48}')->middleware('throttle:120,1')->name('calendar.feed');

// The public booking page and a customer's own booking. Anyone with the link may pick a free time; a booking is managed only through the signed link in its email.
Route::get('/book/manage/{meeting}', [\App\Http\Controllers\PublicBookingController::class, 'manage'])->where('meeting', '[0-9a-f\-]{36}')->middleware('signed')->name('book.manage');
Route::post('/book/manage/{meeting}/cancel', [\App\Http\Controllers\PublicBookingController::class, 'cancel'])->where('meeting', '[0-9a-f\-]{36}')->middleware(['signed', 'throttle:10,1'])->name('book.cancel');
Route::get('/book/{slug}', [\App\Http\Controllers\PublicBookingController::class, 'show'])->where('slug', '[a-z0-9\-]+')->middleware('throttle:60,1')->name('book.page');
Route::post('/book/{slug}', [\App\Http\Controllers\PublicBookingController::class, 'store'])->where('slug', '[a-z0-9\-]+')->middleware('throttle:10,1')->name('book.store');

// The language buttons (website and app): remembers the choice in a cookie and, when signed in, on the account.
Route::post('/locale', [\App\Http\Controllers\LocaleController::class, 'update'])->middleware('throttle:60,1')->name('locale.update');

// The hosted "thank you" page a website form sends a visitor to when the site has no thank-you page of its own.
Route::get('/f/{slug}/thanks', [\App\Http\Controllers\Api\FormController::class, 'thanks'])->where('slug', '[a-z0-9\-]+')->name('forms.thanks');

// The API reference: Swagger UI and the OpenAPI description behind it.
// The written API documentation (guides and reference); /api/docs below is the live "try it" console.
Route::controller(\App\Http\Controllers\DocsController::class)->middleware('throttle:240,1')->group(function () {
    Route::get('/docs', 'page')->name('docs');
    Route::get('/docs/search.json', 'search')->name('docs.search');
    Route::get('/docs/reference', 'reference')->name('docs.reference');
    Route::get('/docs/reference/{group}', 'group')->name('docs.group');
    Route::get('/docs/{page}.md', 'markdown')->where('page', '[a-z0-9\-]+')->name('docs.markdown');
    Route::get('/docs/{page}', 'page')->where('page', '[a-z0-9\-]+')->name('docs.page');
});
Route::get('/api/docs', [\App\Http\Controllers\ApiDocsController::class, 'page'])->name('api-docs');
Route::get('/api/openapi.json', [\App\Http\Controllers\ApiDocsController::class, 'spec'])->middleware('throttle:60,1')->name('api-docs.spec');
