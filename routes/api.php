<?php

use App\Http\Controllers\Api\MockCrmController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use App\Http\Controllers\Api\ZoomWebhookController;
use Illuminate\Support\Facades\Route;

/*
 * The REST API for customers' own tools, and for the super admin. Every route needs a bearer token (Settings > API tokens).
 * Each group lives in its own file under routes/api/ and is documented in app/Http/Api/OpenApi/ (a test keeps the two in step).
 */
Route::prefix('v1')->middleware(['api.token', 'throttle:api-v1'])->name('api.')->group(function () {
    foreach (glob(__DIR__.'/api/workspace-*.php') as $file) {
        require $file;
    }
});
Route::prefix('v1/admin')->middleware(['api.token:platform', 'throttle:api-v1'])->name('api.admin.')->group(__DIR__.'/api/platform.php');

// Inbound lead webhook: POST /api/v1/webhooks/{source}, signed with that source's secret.
Route::post('/v1/webhooks/{source}', WebhookController::class)->middleware('throttle:webhooks')->name('webhooks.receive');

// The public website form of a source (no signature: guarded by an allowed-websites list, a trap field and a rate limit).
Route::options('/v1/forms/{slug}', [\App\Http\Controllers\Api\FormController::class, 'preflight'])->where('slug', '[a-z0-9\-]+');
Route::post('/v1/forms/{slug}', [\App\Http\Controllers\Api\FormController::class, 'submit'])->where('slug', '[a-z0-9\-]+')->middleware('throttle:form')->name('forms.submit');

// Google Ads lead forms: Google posts each new lead here; the source's Google key proves it is Google.
Route::post('/v1/google-ads/{slug}', \App\Http\Controllers\Api\GoogleAdsLeadController::class)->where('slug', '[a-z0-9\-]+')->middleware('throttle:webhooks')->name('google.leads');

// Facebook and Instagram Lead Ads: Meta's one-time check and its "new lead" notices. Off until the Meta app secret and verify token are set.
Route::get('/v1/meta/leads', [\App\Http\Controllers\Api\MetaLeadController::class, 'verify'])->name('meta.verify');
Route::post('/v1/meta/leads', [\App\Http\Controllers\Api\MetaLeadController::class, 'receive'])->middleware('throttle:webhooks')->name('meta.leads');

// The same two for a company that uses its own Meta app: the key in the address picks the workspace, and its app secret signs the request.
Route::get('/v1/meta/app/{key}/leads', [\App\Http\Controllers\Api\MetaLeadController::class, 'verify'])->where('key', '[a-z0-9]{32}')->middleware('throttle:60,1')->name('meta.own.leads.verify');
Route::post('/v1/meta/app/{key}/leads', [\App\Http\Controllers\Api\MetaLeadController::class, 'receive'])->where('key', '[a-z0-9]{32}')->middleware('throttle:webhooks')->name('meta.own.leads');
Route::get('/v1/meta/app/{key}/whatsapp', [WhatsAppWebhookController::class, 'verify'])->where('key', '[a-z0-9]{32}')->middleware('throttle:60,1')->name('meta.own.whatsapp.verify');
Route::post('/v1/meta/app/{key}/whatsapp', [WhatsAppWebhookController::class, 'receive'])->where('key', '[a-z0-9]{32}')->middleware('throttle:webhooks')->name('meta.own.whatsapp');

// Zoom Phone call events for one workspace; the key in the address picks the workspace, that workspace's Secret Token signs the request.
Route::post('/v1/zoom/webhook/{key}', ZoomWebhookController::class)->middleware('throttle:webhooks')->name('zoom.webhook');
Route::post('/v1/billing/stripe/webhook', \App\Http\Controllers\Api\StripeWebhookController::class)->middleware('throttle:webhooks')->name('billing.stripe.webhook');
Route::post('/v1/email/inbound/{key}', [\App\Http\Controllers\Api\InboundEmailController::class, 'receive'])->middleware('throttle:webhooks')->name('email.inbound');

// WhatsApp Business Cloud API webhook (verification handshake and incoming messages). Off until configured.
Route::get('/v1/whatsapp/webhook', [WhatsAppWebhookController::class, 'verify'])->name('whatsapp.verify');
Route::post('/v1/whatsapp/webhook', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:webhooks')->name('whatsapp.receive');

// Operator health check for an uptime monitor (Bearer token, off until ROUTEWISE_HEALTH_TOKEN is set). No customer data in the answer.
Route::get('/v1/health', \App\Http\Controllers\Api\HealthController::class)->middleware('throttle:60,1')->name('health');

// Bundled Mock CRM (Bearer token): a sandbox for demos and tests. Leads go to HizFlow's own CRM by default.
Route::any('/mock-crm/v1/{path}', MockCrmController::class)->where('path', '.*')->middleware('throttle:120,1')->name('mock-crm');
