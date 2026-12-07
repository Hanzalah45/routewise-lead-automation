<?php

use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\AutomationController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\Crm\ActivityController;
use App\Http\Controllers\Crm\CompanyController;
use App\Http\Controllers\Crm\ContactController;
use App\Http\Controllers\Crm\ContactTransferController;
use App\Http\Controllers\Crm\PipelineController;
use App\Http\Controllers\Crm\PipelineReportController;
use App\Http\Controllers\Crm\DealController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\EngageSettingsController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\FollowUpController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LeadExportController;
use App\Http\Controllers\LeadImportController;
use App\Http\Controllers\LogController;
use App\Http\Controllers\MemberController;
use App\Http\Controllers\MockCrmAdminController;
use App\Http\Controllers\OwnerController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ScoringController;
use App\Http\Controllers\SourceController;
use App\Http\Controllers\WorkspaceController;
use Illuminate\Support\Facades\Route;

/*
 * Everything here needs a signed-in, email-verified person who belongs to a workspace ("workspace.required").
 * Reading is open to every role. "can:act" (member and above) guards changes to leads; "can:manage" (admin and owner) guards
 * configuration and people. The same checks run again in the Gate, so a missing route guard would still not grant access to data
 * outside the workspace: that is enforced by the model scope, not by the route.
 */
Route::middleware(['auth', 'verified', 'workspace.required'])->group(function () {
    Route::get('/dashboard', DashboardController::class)->middleware('throttle:60,1')->name('dashboard');
    Route::get('/today', \App\Http\Controllers\TodayController::class)->name('today');

    // One search box for leads, contacts, companies, deals and tags. Everyone may search; results follow the same "who may see this" rules as the lists.
    Route::get('/search', \App\Http\Controllers\SearchController::class)->middleware('throttle:120,1')->name('search');

    // Leads: everyone reads, members and above work them.
    Route::get('/leads',\App\Http\Controllers\ListRedirectController::class)->defaults('to', 'leads.list')->name('leads.index');   // the classic list was replaced by Leads
    Route::get('/leads/list', \App\Http\Controllers\LeadsListController::class)->name('leads.list');
    // Give several ticked leads to one person: a page to check the list and choose, then the change. Registered before "/leads/{lead}" so the word is never read as a lead.
    Route::get('/leads/bulk-assign', [\App\Http\Controllers\BulkAssignController::class, 'show'])->middleware(['can:act', 'throttle:60,1'])->name('leads.bulk-assign');
    Route::get('/leads/bulk-close', [\App\Http\Controllers\BulkCloseController::class, 'show'])->middleware(['can:act', 'throttle:60,1'])->name('leads.bulk-close');
    Route::post('/leads/bulk-close', [\App\Http\Controllers\BulkCloseController::class, 'store'])->middleware(['can:act', 'throttle:20,1'])->name('leads.bulk-close.store');
    Route::post('/leads/bulk-assign', [\App\Http\Controllers\BulkAssignController::class, 'store'])->middleware(['can:act', 'throttle:20,1'])->name('leads.bulk-assign.store');
    Route::get('/follow-ups', [FollowUpController::class, 'index'])->name('followups.index');
    Route::get('/calls', [CallController::class, 'index'])->name('calls.index');
    Route::get('/mentions', [\App\Http\Controllers\MentionController::class, 'index'])->name('mentions.index');
    Route::get('/mentions/{mention}/open', [\App\Http\Controllers\MentionController::class, 'open'])->whereNumber('mention')->name('mentions.open');
    Route::post('/mentions/read-all', [\App\Http\Controllers\MentionController::class, 'readAll'])->middleware('throttle:30,1')->name('mentions.read-all');
    Route::get('/calendar', \App\Http\Controllers\MonthCalendarController::class)->name('calendar.month');
    Route::get('/meetings', [\App\Http\Controllers\MeetingController::class, 'index'])->name('meetings.index');
    Route::get('/meetings/{meeting}/ics', [\App\Http\Controllers\MeetingController::class, 'ics'])->name('meetings.ics');
    Route::get('/inbox', \App\Http\Controllers\ListRedirectController::class)->defaults('to', 'inbox.focus')->name('inbox.index');   // the classic inbox was replaced by Inbox
    Route::get('/inbox/conversations', \App\Http\Controllers\InboxFocusController::class)->name('inbox.focus');
    Route::get('/deals/board', \App\Http\Controllers\PipelineFocusController::class)->name('deals.focus');
    Route::get('/calls/recent', \App\Http\Controllers\CallsFocusController::class)->name('calls.focus');
    Route::get('/settings', \App\Http\Controllers\SettingsHubController::class)->name('settings.hub');
    // Each person's own alert settings in this workspace (quiet hours and switches). Every role may edit their own.
    Route::get('/settings/my-alerts', [\App\Http\Controllers\MyAlertsController::class, 'edit'])->name('my-alerts.edit');
    // Each person's own private calendar address (Google, Outlook, Apple) and the install page for the phone app. Every role, own data only.
    Route::get('/settings/calendar', [\App\Http\Controllers\CalendarFeedController::class, 'show'])->name('calendar.settings');
    Route::post('/settings/calendar', [\App\Http\Controllers\CalendarFeedController::class, 'create'])->middleware('throttle:10,1')->name('calendar.create');
    Route::delete('/settings/calendar', [\App\Http\Controllers\CalendarFeedController::class, 'destroy'])->middleware('throttle:10,1')->name('calendar.destroy');
    Route::view('/settings/phone-app', 'settings.phone-app')->name('phone-app');
    Route::put('/settings/my-alerts',[\App\Http\Controllers\MyAlertsController::class, 'update'])->middleware('throttle:30,1')->name('my-alerts.update');
    Route::get('/leads/export', [LeadExportController::class, 'export'])->middleware(['can:export', 'throttle:10,1'])->name('leads.export');
    Route::middleware('can:act')->group(function () {
        Route::get('/leads/new', [LeadController::class, 'create'])->name('leads.create');
        Route::post('/leads', [LeadController::class, 'store'])->middleware('throttle:60,1')->name('leads.store');
        Route::get('/leads/reply-check', [\App\Http\Controllers\LeadAuditController::class, 'index'])->name('leads.audit');
        Route::post('/leads/reply-check', [\App\Http\Controllers\LeadAuditController::class, 'store'])->middleware('throttle:10,1')->name('leads.audit.store');
        Route::get('/leads/reply-check/{audit}', [\App\Http\Controllers\LeadAuditController::class, 'show'])->name('leads.audit.show');
        Route::get('/leads/import', [LeadImportController::class, 'index'])->name('leads.import');
        Route::post('/leads/import', [LeadImportController::class, 'store'])->middleware('throttle:10,1')->name('leads.import.store');
        Route::get('/leads/import/{import}', [LeadImportController::class, 'show'])->name('leads.import.show');
        Route::get('/leads/import/{import}/map', [LeadImportController::class, 'map'])->name('leads.import.map');
        Route::post('/leads/import/{import}/map', [LeadImportController::class, 'saveMapping'])->middleware('throttle:30,1')->name('leads.import.mapping');
        Route::get('/leads/import/{import}/review', [LeadImportController::class, 'review'])->name('leads.import.review');
        Route::post('/leads/import/{import}/confirm', [LeadImportController::class, 'confirm'])->middleware('throttle:10,1')->name('leads.import.confirm');
        Route::get('/leads/import/{import}/problems', [LeadImportController::class, 'problems'])->name('leads.import.problems');
    });
    Route::get('/leads/{lead:uuid}', [LeadController::class, 'show'])->name('leads.show');
    Route::get('/leads/{lead:uuid}/files/{attachment}', [\App\Http\Controllers\LeadAttachmentController::class, 'download'])->middleware('throttle:120,1')->name('leads.files.download');
    Route::get('/leads/{lead:uuid}/focus', \App\Http\Controllers\LeadFocusController::class)->name('leads.focus');
    Route::middleware('can:act')->prefix('/leads/{lead:uuid}')->name('leads.')->group(function () {
        Route::post('/retry', [LeadController::class, 'retry'])->middleware('throttle:30,1')->name('retry');
        Route::post('/assign', [LeadController::class, 'assign'])->name('assign');
        Route::post('/spam', [LeadController::class, 'spam'])->name('spam');
        Route::post('/rescore', [LeadController::class, 'rescore'])->name('rescore');
        Route::post('/email', [LeadController::class, 'email'])->middleware('throttle:20,1')->name('email');
        Route::post('/meetings', [\App\Http\Controllers\MeetingController::class, 'store'])->middleware('throttle:30,1')->name('meetings.store');
        Route::post('/draft', [LeadController::class, 'draft'])->middleware('throttle:20,1')->name('draft');
        Route::post('/handled', [LeadController::class, 'handled'])->name('handled');
        Route::post('/note', [LeadController::class, 'note'])->middleware('throttle:60,1')->name('note');
        Route::post('/details', [\App\Http\Controllers\LeadDetailsController::class, 'update'])->middleware('throttle:60,1')->name('details');
        Route::post('/merge', [\App\Http\Controllers\LeadMergeController::class, 'store'])->middleware('throttle:30,1')->name('merge');
        Route::post('/merge-duplicates', [\App\Http\Controllers\LeadMergeController::class, 'all'])->middleware('throttle:30,1')->name('merge-duplicates');
        Route::post('/files', [\App\Http\Controllers\LeadAttachmentController::class, 'store'])->middleware('throttle:30,1')->name('files.store');
        Route::delete('/files/{attachment}', [\App\Http\Controllers\LeadAttachmentController::class, 'destroy'])->middleware('throttle:60,1')->name('files.destroy');
        Route::post('/do-not-contact', [\App\Http\Controllers\ContactBlockController::class, 'block'])->middleware('throttle:30,1')->name('do-not-contact');
        Route::post('/allow-contact', [\App\Http\Controllers\ContactBlockController::class, 'allow'])->middleware('throttle:30,1')->name('allow-contact');
        Route::post('/merge-another', [\App\Http\Controllers\LeadMergeController::class, 'another'])->middleware('throttle:30,1')->name('merge-another');
        Route::post('/merges/{merge}/undo', [\App\Http\Controllers\LeadMergeController::class, 'undo'])->whereNumber('merge')->middleware('throttle:30,1')->name('merge-undo');
        Route::post('/follow-ups', [FollowUpController::class, 'store'])->middleware('throttle:60,1')->name('followups.store');
        Route::post('/temperature', [LeadController::class, 'temperature'])->name('temperature');
        Route::post('/contacted', [LeadController::class, 'contacted'])->name('contacted');
        Route::post('/chase', [\App\Http\Controllers\LeadLifecycleController::class, 'chase'])->middleware('throttle:30,1')->name('chase');
        Route::post('/close', [\App\Http\Controllers\LeadLifecycleController::class, 'close'])->middleware('throttle:30,1')->name('close');
        Route::post('/reopen', [\App\Http\Controllers\LeadLifecycleController::class, 'reopen'])->middleware('throttle:30,1')->name('reopen');
        Route::post('/requalify', [LeadController::class, 'requalify'])->middleware('throttle:30,1')->name('requalify');
        Route::post('/message', [LeadController::class, 'message'])->middleware('throttle:30,1')->name('message');
        Route::post('/simulate-reply', [LeadController::class, 'simulateReply'])->middleware('throttle:30,1')->name('simulate-reply');
        Route::post('/saved-reply', [\App\Http\Controllers\SavedReplyController::class, 'use'])->middleware('throttle:60,1')->name('saved-reply');
        Route::post('/rebook-draft', [\App\Http\Controllers\RebookDraftController::class, 'draft'])->middleware('throttle:30,1')->name('rebook-draft');
        Route::post('/review-draft', [\App\Http\Controllers\ReviewRequestController::class, 'draft'])->middleware('throttle:30,1')->name('review-draft');
        Route::post('/tags', [\App\Http\Controllers\LeadTagController::class, 'store'])->middleware('throttle:60,1')->name('tags.store');
        Route::delete('/tags/{tag}', [\App\Http\Controllers\LeadTagController::class, 'destroy'])->whereNumber('tag')->middleware('throttle:60,1')->name('tags.destroy');
    });

    // Saved replies: shared wording. Everyone who can work leads may manage them; viewers cannot.
    Route::middleware('can:act')->group(function () {
        Route::get('/settings/saved-replies', [\App\Http\Controllers\SavedReplyController::class, 'index'])->name('saved-replies.index');
        Route::get('/settings/saved-replies/{savedReply}/edit', [\App\Http\Controllers\SavedReplyController::class, 'edit'])->whereNumber('savedReply')->name('saved-replies.edit');
        Route::post('/settings/saved-replies', [\App\Http\Controllers\SavedReplyController::class, 'store'])->middleware('throttle:30,1')->name('saved-replies.store');
        Route::put('/settings/saved-replies/{savedReply}', [\App\Http\Controllers\SavedReplyController::class, 'update'])->whereNumber('savedReply')->middleware('throttle:60,1')->name('saved-replies.update');
        Route::delete('/settings/saved-replies/{savedReply}', [\App\Http\Controllers\SavedReplyController::class, 'destroy'])->whereNumber('savedReply')->name('saved-replies.destroy');
        Route::get('/settings/trash', [\App\Http\Controllers\TrashController::class, 'index'])->name('trash.index');
        Route::post('/trash/{trashItem}/restore', [\App\Http\Controllers\TrashController::class, 'restore'])->whereNumber('trashItem')->middleware('throttle:60,1')->name('trash.restore');
        Route::delete('/trash/{trashItem}', [\App\Http\Controllers\TrashController::class, 'destroy'])->whereNumber('trashItem')->name('trash.destroy');
        // Tags (rename, delete) and saved views of the Leads list.
        Route::get('/settings/do-not-contact', [\App\Http\Controllers\ContactBlockController::class, 'index'])->name('contact-blocks.index');
        Route::post('/settings/do-not-contact', [\App\Http\Controllers\ContactBlockController::class, 'store'])->middleware('throttle:30,1')->name('contact-blocks.store');
        Route::delete('/settings/do-not-contact/{block}', [\App\Http\Controllers\ContactBlockController::class, 'destroy'])->whereNumber('block')->name('contact-blocks.destroy');
        Route::get('/settings/tags', [\App\Http\Controllers\TagController::class, 'index'])->name('tags.index');
        Route::put('/settings/tags/{tag}', [\App\Http\Controllers\TagController::class, 'update'])->whereNumber('tag')->middleware('throttle:60,1')->name('tags.update');
        Route::delete('/settings/tags/{tag}', [\App\Http\Controllers\TagController::class, 'destroy'])->whereNumber('tag')->name('tags.destroy');
        Route::post('/saved-views', [\App\Http\Controllers\SavedViewController::class, 'store'])->middleware('throttle:30,1')->name('views.store');
        Route::delete('/saved-views/{savedView}', [\App\Http\Controllers\SavedViewController::class, 'destroy'])->whereNumber('savedView')->name('views.destroy');
    });

    // CRM: everyone reads; members and above create, edit, move and delete.
    Route::get('/contacts', [ContactController::class, 'index'])->name('contacts.index');
    Route::get('/companies', [CompanyController::class, 'index'])->name('companies.index');
    Route::get('/deals', \App\Http\Controllers\ListRedirectController::class)->defaults('to', 'deals.focus')->name('deals.index');   // the classic board was replaced by Pipeline
    Route::get('/lookup/{kind}', \App\Http\Controllers\LookupController::class)->middleware(['can:act', 'throttle:240,1'])->where('kind', 'contacts|companies|leads')->name('lookup');
    Route::middleware('can:act')->group(function () {
        Route::get('/contacts/import', [ContactTransferController::class, 'form'])->name('contacts.import');
        Route::post('/contacts/import', [ContactTransferController::class, 'import'])->middleware('throttle:10,1')->name('contacts.import.store');
        Route::get('/contacts/export', [ContactTransferController::class, 'export'])->middleware(['can:export', 'throttle:10,1'])->name('contacts.export');
        Route::get('/contacts/new', [ContactController::class, 'create'])->name('contacts.create');
        Route::post('/contacts', [ContactController::class, 'store'])->name('contacts.store');
        Route::get('/contacts/{contact}/edit', [ContactController::class, 'edit'])->name('contacts.edit');
        Route::put('/contacts/{contact}', [ContactController::class, 'update'])->name('contacts.update');
        Route::delete('/contacts/{contact}', [ContactController::class, 'destroy'])->name('contacts.destroy');
        Route::post('/contacts/{contact}/activities', [ActivityController::class, 'forContact'])->middleware('throttle:60,1')->name('contacts.activities.store');

        Route::get('/companies/new', [CompanyController::class, 'create'])->name('companies.create');
        Route::post('/companies', [CompanyController::class, 'store'])->name('companies.store');
        Route::get('/companies/{company}/edit', [CompanyController::class, 'edit'])->name('companies.edit');
        Route::put('/companies/{company}', [CompanyController::class, 'update'])->name('companies.update');
        Route::delete('/companies/{company}', [CompanyController::class, 'destroy'])->name('companies.destroy');

        Route::get('/deals/new', [DealController::class, 'create'])->name('deals.create');
        Route::post('/deals', [DealController::class, 'store'])->name('deals.store');
        Route::get('/deals/{deal}/edit', [DealController::class, 'edit'])->name('deals.edit');
        Route::put('/deals/{deal}', [DealController::class, 'update'])->name('deals.update');
        Route::post('/deals/{deal}/move', [DealController::class, 'move'])->name('deals.move');
        Route::delete('/deals/{deal}', [DealController::class, 'destroy'])->name('deals.destroy');
        Route::post('/deals/{deal}/activities', [ActivityController::class, 'forDeal'])->middleware('throttle:60,1')->name('deals.activities.store');
        Route::post('/contacts/{contact}/details', [\App\Http\Controllers\Crm\RecordDetailsController::class, 'contact'])->middleware('throttle:60,1')->name('contacts.details');
        Route::post('/deals/{deal}/details', [\App\Http\Controllers\Crm\RecordDetailsController::class, 'deal'])->middleware('throttle:60,1')->name('deals.details');
        foreach (['contact' => 'contacts', 'company' => 'companies', 'deal' => 'deals'] as $one => $many) {
            Route::post("/{$many}/{{$one}}/tags", [\App\Http\Controllers\Crm\RecordTagController::class, $one])->middleware('throttle:60,1')->name("{$many}.tags.store");
            Route::delete("/{$many}/{{$one}}/tags/{tag}", [\App\Http\Controllers\Crm\RecordTagController::class, 'remove'.ucfirst($one)])->whereNumber('tag')->middleware('throttle:60,1')->name("{$many}.tags.destroy");
        }

        Route::post('/activities/{activity}/toggle', [ActivityController::class, 'toggle'])->name('activities.toggle');
        Route::post('/calls/{call}/contact', [CallController::class, 'contact'])->name('calls.contact');
        Route::post('/calls/{call}/outcome', [CallController::class, 'outcome'])->middleware('throttle:60,1')->name('calls.outcome');
        Route::post('/leads/{lead:uuid}/dial', [\App\Http\Controllers\DialIntentController::class, 'store'])->middleware('throttle:60,1')->name('leads.dial');
        Route::post('/coaching/{score}/seen', [\App\Http\Controllers\CoachingController::class, 'seen'])->name('coaching.seen');
        Route::post('/follow-ups/{followUp}/complete', [FollowUpController::class, 'complete'])->name('followups.complete');
        Route::post('/follow-ups/{followUp}/reschedule', [FollowUpController::class, 'reschedule'])->name('followups.reschedule');
        Route::post('/follow-ups/{followUp}/cancel', [FollowUpController::class, 'cancel'])->name('followups.cancel');
        Route::post('/meetings/{meeting}/reschedule', [\App\Http\Controllers\MeetingController::class, 'reschedule'])->name('meetings.reschedule');
        Route::post('/meetings/{meeting}/cancel', [\App\Http\Controllers\MeetingController::class, 'cancel'])->name('meetings.cancel');
        Route::post('/meetings/{meeting}/close', [\App\Http\Controllers\MeetingController::class, 'close'])->name('meetings.close');
    });
    Route::get('/contacts/{contact}', [ContactController::class, 'show'])->name('contacts.show');
    Route::get('/companies/{company}', [CompanyController::class, 'show'])->name('companies.show');
    Route::get('/deals/{deal}', [DealController::class, 'show'])->name('deals.show');

    Route::get('/automations', [AutomationController::class, 'index'])->name('automations.index');
    Route::get('/reports/pipeline', PipelineReportController::class)->middleware('throttle:30,1')->name('reports.pipeline');
    Route::get('/reports/sources', [ReportController::class, 'sources'])->name('reports.sources');
    Route::get('/reports/missed-leads', [ReportController::class, 'leakage'])->middleware('throttle:30,1')->name('reports.leakage');
    Route::get('/coaching', [\App\Http\Controllers\CoachingController::class, 'index'])->name('coaching.index');
    Route::get('/deliveries', [LogController::class, 'deliveries'])->name('deliveries.index');
    Route::get('/outbox', [LogController::class, 'outbox'])->name('outbox.index');

    // Configuration pages are readable by every role (viewers see how things are set up) ...
    Route::get('/response-sla', [EngageSettingsController::class, 'edit'])->name('engage.settings');
    Route::get('/alerts', [\App\Http\Controllers\AlertSettingsController::class, 'edit'])->name('alerts.edit');
    Route::get('/assignment', [\App\Http\Controllers\AssignmentController::class, 'show'])->name('assignment.show');
    Route::get('/owners', [OwnerController::class, 'index'])->name('owners.index');
    Route::get('/scoring', [ScoringController::class, 'index'])->name('scoring.index');
    Route::post('/scoring/simulate', [ScoringController::class, 'simulate'])->middleware('throttle:60,1')->name('scoring.simulate');   // calculates only, changes nothing
    Route::get('/sources', [SourceController::class, 'index'])->name('sources.index');
    Route::get('/sources/{source}/connect', [\App\Http\Controllers\SourceConnectController::class, 'show'])->whereNumber('source')->name('sources.connect');
    Route::get('/settings/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
    Route::get('/mock-crm', [MockCrmAdminController::class, 'index'])->name('mock-crm.index');

    // The failure switch is a demo helper that members may use to show retries.
    Route::put('/mock-crm', [MockCrmAdminController::class, 'update'])->middleware('can:act')->name('mock-crm.update');

    // ... and the rest changed only by admins and owners.
    Route::middleware('can:review')->group(function () {
        Route::post('/calls/{call}/attach', [CallController::class, 'attach'])->name('calls.attach');
        Route::post('/calls/{call}/review', [CallController::class, 'review'])->name('calls.review');
        Route::post('/calls/{call}/transcript', [CallController::class, 'transcript'])->middleware('throttle:20,1')->name('calls.transcript');
        Route::post('/calls/{call}/summary', [CallController::class, 'summary'])->middleware('throttle:20,1')->name('calls.summary');
        Route::post('/calls/{call}/score', [CallController::class, 'score'])->middleware('throttle:60,1')->name('calls.score');
        Route::put('/call-settings', [CallController::class, 'settings'])->name('calls.settings');
        Route::get('/reports/calls', \App\Http\Controllers\CallReportController::class)->name('reports.calls');
        Route::post('/owners/{owner}/handover', [OwnerController::class, 'handover'])->middleware('throttle:20,1')->name('owners.handover');
        Route::post('/inbox/{message}/attach', [\App\Http\Controllers\InboxController::class, 'attach'])->name('inbox.attach');
        Route::post('/inbox/{message}/dismiss', [\App\Http\Controllers\InboxController::class, 'dismiss'])->name('inbox.dismiss');
        Route::get('/calls/{call}/recording', [CallController::class, 'recording'])->middleware('throttle:30,1')->name('calls.recording');
    });
    Route::middleware('can:manage')->group(function () {
        // API tokens for the workspace's own tools.
        Route::get('/settings/api-tokens', [\App\Http\Controllers\ApiTokenController::class, 'index'])->name('api-tokens.index');
        Route::post('/settings/api-tokens', [\App\Http\Controllers\ApiTokenController::class, 'store'])->middleware('throttle:10,1')->name('api-tokens.store');
        Route::delete('/settings/api-tokens/{token}', [\App\Http\Controllers\ApiTokenController::class, 'destroy'])->whereNumber('token')->middleware('throttle:20,1')->name('api-tokens.destroy');
        // Privacy requests: find, download or erase everything held about one person.
        Route::get('/settings/privacy', [\App\Http\Controllers\PrivacyController::class, 'index'])->middleware('throttle:60,1')->name('privacy.index');
        Route::get('/settings/privacy/download', [\App\Http\Controllers\PrivacyController::class, 'export'])->middleware('throttle:20,1')->name('privacy.export');
        Route::post('/settings/privacy/erase', [\App\Http\Controllers\PrivacyController::class, 'erase'])->middleware('throttle:20,1')->name('privacy.erase');
        // Your own fields on leads: defined by admins and owners, filled in by anyone who works a lead.
        Route::get('/settings/booking', [\App\Http\Controllers\BookingSettingsController::class, 'edit'])->name('booking.settings');
        Route::put('/settings/booking', [\App\Http\Controllers\BookingSettingsController::class, 'save'])->middleware('throttle:30,1')->name('booking.save');
        Route::get('/settings/reviews',[\App\Http\Controllers\ReviewRequestController::class, 'settings'])->name('reviews.settings');
        Route::put('/settings/reviews', [\App\Http\Controllers\ReviewRequestController::class, 'save'])->middleware('throttle:30,1')->name('reviews.save');
        Route::get('/settings/fields', [\App\Http\Controllers\CustomFieldController::class, 'index'])->name('custom-fields.index');
        Route::post('/settings/fields', [\App\Http\Controllers\CustomFieldController::class, 'store'])->middleware('throttle:30,1')->name('custom-fields.store');
        Route::put('/settings/fields/{customField}', [\App\Http\Controllers\CustomFieldController::class, 'update'])->whereNumber('customField')->middleware('throttle:60,1')->name('custom-fields.update');
        Route::delete('/settings/fields/{customField}', [\App\Http\Controllers\CustomFieldController::class, 'destroy'])->whereNumber('customField')->name('custom-fields.destroy');
        // Copy every saved lead to the client's own tools (HubSpot, Pipedrive, a web address). Admins and owners only: it moves customer data out.
        Route::get('/settings/connectors', [\App\Http\Controllers\ConnectorController::class, 'index'])->name('connectors.index');
        Route::get('/settings/connectors/new', [\App\Http\Controllers\ConnectorController::class, 'create'])->name('connectors.create');
        Route::post('/settings/connectors', [\App\Http\Controllers\ConnectorController::class, 'store'])->middleware('throttle:20,1')->name('connectors.store');
        Route::get('/settings/connectors/{connector}', [\App\Http\Controllers\ConnectorController::class, 'edit'])->name('connectors.edit');
        Route::put('/settings/connectors/{connector}', [\App\Http\Controllers\ConnectorController::class, 'update'])->middleware('throttle:30,1')->name('connectors.update');
        Route::delete('/settings/connectors/{connector}', [\App\Http\Controllers\ConnectorController::class, 'destroy'])->name('connectors.destroy');
        Route::post('/settings/connectors/{connector}/test', [\App\Http\Controllers\ConnectorController::class, 'test'])->middleware('throttle:10,1')->name('connectors.test');
        Route::post('/settings/connectors/{connector}/rotate', [\App\Http\Controllers\ConnectorController::class, 'rotate'])->middleware('throttle:10,1')->name('connectors.rotate');
        Route::post('/settings/connectors/{connector}/backfill', [\App\Http\Controllers\ConnectorController::class, 'backfill'])->middleware('throttle:5,1')->name('connectors.backfill');
        Route::get('/settings/connectors/{connector}/deliveries', [\App\Http\Controllers\ConnectorController::class, 'deliveries'])->name('connectors.deliveries');
        Route::post('/settings/connectors/{connector}/deliveries/{delivery}/retry', [\App\Http\Controllers\ConnectorController::class, 'retry'])->whereNumber('delivery')->middleware('throttle:30,1')->name('connectors.retry');
        Route::put('/response-sla', [EngageSettingsController::class, 'update'])->name('engage.update');
        Route::put('/alerts', [\App\Http\Controllers\AlertSettingsController::class, 'update'])->name('alerts.update');

        // A company's own accounts with outside services.
        Route::controller(\App\Http\Controllers\OwnAccountsController::class)->prefix('settings/integrations')->name('integrations.')->group(function () {
            Route::post('meta-app', 'saveMetaApp')->middleware('throttle:10,1')->name('metaapp.save');
            Route::delete('meta-app', 'removeMetaApp')->name('metaapp.remove');
            Route::post('mail', 'saveMail')->middleware('throttle:10,1')->name('mail.save');
            Route::delete('mail', 'removeMail')->name('mail.remove');
            Route::post('ai', 'saveAi')->middleware('throttle:10,1')->name('ai.save');
            Route::post('ai/check', 'checkAi')->middleware('throttle:6,1')->name('ai.check');
            Route::delete('ai', 'removeAi')->name('ai.remove');
            Route::post('whatsapp/check', 'checkWhatsApp')->middleware('throttle:6,1')->name('whatsapp.check');
        });
        Route::post('/settings/integrations/inbound-email', [IntegrationController::class, 'connectInboundEmail'])->middleware('throttle:10,1')->name('integrations.inbound.connect');
        Route::delete('/settings/integrations/inbound-email', [IntegrationController::class, 'disconnectInboundEmail'])->name('integrations.inbound.disconnect');
        Route::post('/settings/integrations/slack', [IntegrationController::class, 'connectSlack'])->middleware('throttle:20,1')->name('integrations.slack.connect');
        Route::post('/settings/integrations/slack/test', [IntegrationController::class, 'testSlack'])->middleware('throttle:20,1')->name('integrations.slack.test');
        Route::delete('/settings/integrations/slack', [IntegrationController::class, 'disconnectSlack'])->name('integrations.slack.disconnect');
        Route::post('/settings/integrations/zoom', [IntegrationController::class, 'connectZoom'])->middleware('throttle:10,1')->name('integrations.zoom.connect');
        Route::delete('/settings/integrations/zoom', [IntegrationController::class, 'disconnectZoom'])->name('integrations.zoom.disconnect');
        Route::post('/settings/integrations/zoom/api', [IntegrationController::class, 'connectZoomApi'])->middleware('throttle:10,1')->name('integrations.zoom.api');
        Route::post('/settings/integrations/zoom/check', [IntegrationController::class, 'checkZoom'])->middleware('throttle:6,1')->name('integrations.zoom.check');
        Route::post('/settings/integrations/zoom/sync', [IntegrationController::class, 'syncZoom'])->middleware('throttle:6,1')->name('integrations.zoom.sync');
        Route::delete('/settings/integrations/zoom/api', [IntegrationController::class, 'disconnectZoomApi'])->name('integrations.zoom.api.remove');
        Route::post('/settings/integrations/whatsapp', [IntegrationController::class, 'connectWhatsApp'])->middleware('throttle:10,1')->name('integrations.whatsapp.connect');
        Route::delete('/settings/integrations/whatsapp', [IntegrationController::class, 'disconnectWhatsApp'])->name('integrations.whatsapp.disconnect');
        Route::post('/settings/integrations/email/test', [IntegrationController::class, 'testEmail'])->middleware('throttle:5,1')->name('integrations.email.test');
    Route::post('/settings/integrations/whatsapp/alert-template', [IntegrationController::class, 'saveWhatsAppAlertTemplate'])->middleware('throttle:10,1')->name('integrations.whatsapp.alert');
        Route::get('/owners/new', [OwnerController::class, 'create'])->name('owners.create');
        Route::get('/owners/{owner}/edit', [OwnerController::class, 'edit'])->name('owners.edit');
        Route::post('/owners', [OwnerController::class, 'store'])->name('owners.store');
        Route::put('/owners/{owner}/whatsapp-test', [OwnerController::class, 'whatsappTest'])->middleware('throttle:10,1')->whereNumber('owner')->name('owners.whatsapp.test');
        Route::put('/owners/catch-all', [OwnerController::class, 'catchAll'])->name('owners.catchall');   // before {owner}, or "catch-all" would be read as an owner
        Route::put('/owners/{owner}', [OwnerController::class, 'update'])->name('owners.update');

        Route::put('/scoring', [ScoringController::class, 'update'])->name('scoring.update');

        Route::post('/sources', [SourceController::class, 'store'])->name('sources.store');
        Route::post('/sources/{source}/rotate', [SourceController::class, 'rotate'])->name('sources.rotate');
        Route::post('/sources/{source}/toggle', [SourceController::class, 'toggle'])->name('sources.toggle');
        Route::delete('/sources/{source}', [SourceController::class, 'destroy'])->whereNumber('source')->name('sources.destroy');
        Route::post('/sources/{source}/test', [SourceController::class, 'test'])->middleware('throttle:20,1')->name('sources.test');
        Route::put('/sources/{source}/form', [\App\Http\Controllers\SourceConnectController::class, 'saveForm'])->whereNumber('source')->name('sources.form.save');
        Route::put('/sources/{source}/meta', [\App\Http\Controllers\SourceConnectController::class, 'saveMeta'])->middleware('throttle:10,1')->whereNumber('source')->name('sources.meta.save');
        Route::delete('/sources/{source}/meta', [\App\Http\Controllers\SourceConnectController::class, 'disconnectMeta'])->whereNumber('source')->name('sources.meta.disconnect');
        Route::post('/sources/{source}/form-test', [\App\Http\Controllers\SourceConnectController::class, 'testForm'])->middleware('throttle:20,1')->whereNumber('source')->name('sources.form.test');

        Route::get('/pipeline', [PipelineController::class, 'edit'])->name('pipeline.edit');
        Route::put('/pipeline', [PipelineController::class, 'update'])->name('pipeline.update');
        Route::post('/pipeline/stages', [PipelineController::class, 'addStage'])->name('pipeline.stages.store');
        Route::post('/pipelines', [PipelineController::class, 'store'])->middleware('throttle:20,1')->name('pipelines.store');
        Route::put('/pipelines/{pipeline}', [PipelineController::class, 'rename'])->whereNumber('pipeline')->middleware('throttle:30,1')->name('pipelines.rename');
        Route::delete('/pipelines/{pipeline}', [PipelineController::class, 'destroy'])->whereNumber('pipeline')->name('pipelines.destroy');
        Route::post('/pipeline/stages/{stage}/move', [PipelineController::class, 'moveStage'])->name('pipeline.stages.move');
        Route::delete('/pipeline/stages/{stage}', [PipelineController::class, 'destroyStage'])->name('pipeline.stages.destroy');

        Route::get('/automations/new', [AutomationController::class, 'create'])->name('automations.create');
        Route::post('/automations', [AutomationController::class, 'store'])->name('automations.store');
        Route::get('/automations/{automation}/edit', [AutomationController::class, 'edit'])->name('automations.edit');
        Route::put('/automations/{automation}', [AutomationController::class, 'update'])->name('automations.update');
        Route::post('/automations/{automation}/toggle', [AutomationController::class, 'toggle'])->name('automations.toggle');
        Route::delete('/automations/{automation}', [AutomationController::class, 'destroy'])->name('automations.destroy');

        Route::get('/billing', [BillingController::class, 'show'])->name('billing.show');
        Route::post('/billing/portal', [BillingController::class, 'portal'])->middleware('throttle:10,1')->name('billing.portal');
        Route::post('/billing/checkout/{plan}', [BillingController::class, 'checkout'])->middleware('throttle:10,1')->name('billing.checkout');

        Route::get('/workspace', [WorkspaceController::class, 'edit'])->name('workspace.edit');
        Route::put('/workspace', [WorkspaceController::class, 'update'])->name('workspace.update');
        Route::put('/workspace/access', [WorkspaceController::class, 'access'])->name('workspace.access');
        Route::get('/settings/teams', [\App\Http\Controllers\TeamController::class, 'index'])->name('teams.index');
        Route::post('/settings/teams', [\App\Http\Controllers\TeamController::class, 'store'])->middleware('throttle:30,1')->name('teams.store');
        Route::put('/settings/teams/{team}', [\App\Http\Controllers\TeamController::class, 'update'])->name('teams.update');
        Route::delete('/settings/teams/{team}', [\App\Http\Controllers\TeamController::class, 'destroy'])->name('teams.destroy');
        Route::put('/settings/teams/assign/{owner}', [\App\Http\Controllers\TeamController::class, 'assign'])->name('teams.assign');
        Route::delete('/workspace/sample-data', [WorkspaceController::class, 'removeSampleData'])->name('workspace.sample.remove');

        Route::get('/team', [MemberController::class, 'index'])->name('members.index');
        Route::post('/team/invitations', [MemberController::class, 'invite'])->middleware('throttle:20,1')->name('members.invite');
        Route::delete('/team/invitations/{invitation}', [MemberController::class, 'revokeInvitation'])->whereNumber('invitation')->name('invitations.revoke');
        Route::put('/team/members/{member}', [MemberController::class, 'updateRole'])->whereNumber('member')->name('members.role');
        Route::delete('/team/members/{member}', [MemberController::class, 'remove'])->whereNumber('member')->name('members.remove');

        Route::get('/settings/roles', [\App\Http\Controllers\RoleController::class, 'index'])->name('roles.index');
        Route::get('/settings/roles/{role}/edit', [\App\Http\Controllers\RoleController::class, 'edit'])->whereNumber('role')->name('roles.edit');
        Route::post('/settings/roles', [\App\Http\Controllers\RoleController::class, 'store'])->middleware('throttle:30,1')->name('roles.store');
        Route::put('/settings/roles/{role}', [\App\Http\Controllers\RoleController::class, 'update'])->whereNumber('role')->name('roles.update');
        Route::delete('/settings/roles/{role}', [\App\Http\Controllers\RoleController::class, 'destroy'])->whereNumber('role')->name('roles.destroy');

        Route::get('/audit-log', [AuditLogController::class, 'index'])->name('audit.index');
    });

    // Anyone can leave a workspace they belong to (unless they are its last owner).
    Route::post('/team/leave', [MemberController::class, 'leave'])->name('members.leave');
});
