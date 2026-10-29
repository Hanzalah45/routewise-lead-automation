<?php

use App\Http\Controllers\Api\MockCrmController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

// Inbound lead webhook: POST /api/v1/webhooks/{source}, signed with that source's secret.
Route::post('/v1/webhooks/{source}', WebhookController::class)->middleware('throttle:webhooks')->name('webhooks.receive');

// WhatsApp Business Cloud API webhook (verification handshake and incoming messages). Off until configured.
Route::get('/v1/whatsapp/webhook', [WhatsAppWebhookController::class, 'verify'])->name('whatsapp.verify');
Route::post('/v1/whatsapp/webhook', [WhatsAppWebhookController::class, 'receive'])->middleware('throttle:webhooks')->name('whatsapp.receive');

// Bundled Mock CRM (Bearer token): a sandbox for demos and tests. Leads go to Routewise's own CRM by default.
Route::any('/mock-crm/v1/{path}', MockCrmController::class)->where('path', '.*')->name('mock-crm');
