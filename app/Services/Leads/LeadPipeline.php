<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\LeadSource;
use App\Models\OutboxMessage;
use App\Services\Ai\LeadQualifier;
use App\Services\Engage\SlaService;
use App\Services\Messaging\ConversationService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Support\Say;

/**
 * Inbound lead pipeline: store -> spam check -> consent -> duplicate check -> score -> route -> notify.
 * CRM delivery is a separate step (CrmSyncService) so a CRM outage never loses a lead.
 */
class LeadPipeline
{
    public function __construct(
        private readonly LeadNormalizer $normalizer,
        private readonly LeadScorer $scorer,
        private readonly LeadRouter $router,
        private readonly LeadQualifier $qualifier,
        private readonly SlaService $sla,
        private readonly ConversationService $conversations,
    ) {}

    /**
     * Stores, scores and routes the lead in one transaction. Then, outside it (these steps may call outside services and
     * must never undo a stored lead): read the message, start the first-response clock, send the instant reply.
     */
    /** @param  bool  $live  false for leads that are not waiting for a first reply (an old customer list): no reply clock, no instant reply, no "new lead" alerts */
    public function ingest(LeadSource $source, array $payload, ?string $externalId = null, bool $live = true): Lead
    {
        // Two submissions from the same person arriving at the same moment are handled one after the other, so the second one finds the first
        // (and is marked a duplicate) instead of both being stored as new, routed and sent to the CRM twice.
        $n = $this->normalizer->normalise($payload);
        $person = $n['email_normalized'] ?: $n['phone_e164'];
        if ($person) {
            $lock = \Illuminate\Support\Facades\Cache::lock('intake:'.(app(\App\Support\CurrentWorkspace::class)->id() ?? 0).':'.sha1((string) $person), 20);
            try {
                $lead = $lock->block(10, fn () => $this->store($source, $payload, $externalId, $live));
            } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
                $lead = $this->store($source, $payload, $externalId, $live);   // never lose a lead because a lock was slow
            }
        } else {
            $lead = $this->store($source, $payload, $externalId, $live);
        }

        if ($lead->status === Lead::STATUS_ROUTED) {
            try {
                $this->qualifier->qualify($lead);
                if ($live) {
                    $this->sla->start($lead->refresh());
                }
                if ($live && $source->isWebhook()) {   // a person typed this lead in, so no automatic first message goes out
                    $this->conversations->autoReply($lead->refresh()->load('owner'));
                }
            } catch (\Throwable $e) {
                report($e);
                $lead->record('engage_failed', Say::t('Qualification, response clock or instant reply failed: :error.', ['error' => mb_substr($e->getMessage(), 0, 140)])->and(Say::t('The lead itself was kept and routed.')));
            }
        }

        return $lead->refresh();
    }

    private function store(LeadSource $source, array $payload, ?string $externalId, bool $live = true): Lead
    {
        return DB::transaction(function () use ($source, $payload, $externalId, $live) {
            $n = $this->normalizer->normalise($payload);
            $result = $this->scorer->score($n);

            $lead = Lead::create([
                'uuid' => (string) Str::uuid(),
                'lead_source_id' => $source->id,
                'external_id' => $externalId,
                'first_name' => $n['first_name'], 'last_name' => $n['last_name'],
                'email' => $n['email'], 'phone' => $n['phone'], 'company' => $n['company'],
                'job_title' => $n['job_title'], 'country' => $n['country'], 'message' => $n['message'],
                'consent' => $n['consent'],
                'raw_payload' => $payload,
                'attribution' => Attribution::from($payload),
                'email_normalized' => $n['email_normalized'], 'phone_e164' => $n['phone_e164'],
                'company_domain' => $n['company_domain'], 'is_free_email' => $n['is_free_email'],
                'score' => $result['score'], 'score_breakdown' => $result['breakdown'], 'tier' => $result['tier'],
                'status' => Lead::STATUS_RECEIVED,
                'received_at' => now(),
            ]);
            $lead->record('received', Say::t('Received from :source.', ['source' => $source->name]), ['source' => $source->slug]);

            if ($result['spam']) {
                $lead->update(['status' => Lead::STATUS_SPAM]);
                $lead->record('spam', Say::t('Marked as spam: :detail.', ['detail' => collect($result['breakdown'])->firstWhere('key', 'spam_signal')['detail']])->and(Say::t('Not sent to the CRM.')));

                return $lead;
            }

            if (\App\Models\ContactBlock::matches($n['email_normalized'], $n['phone_e164'])) {
                $lead->update(['status' => Lead::STATUS_HELD, 'consent' => false]);
                $lead->record('held', Say::t('This person is on your do-not-contact list, so the enquiry is stored but not routed, alerted or sent anywhere.'));

                return $lead;
            }

            if ($n['consent'] === false) {
                $lead->update(['status' => Lead::STATUS_HELD]);
                $lead->record('held', Say::t('The lead did not consent to be contacted, so it is stored but not routed or sent to the CRM.'));

                return $lead;
            }

            if ($original = $this->findDuplicate($lead)) {
                $lead->update(['status' => Lead::STATUS_DUPLICATE, 'duplicate_of_id' => $original->id]);
                $lead->record('duplicate', Say::t('Duplicate of lead #:id (:name). Not sent again.', ['id' => $original->id, 'name' => $original->fullName()]), ['original' => $original->uuid]);
                $original->record('duplicate_seen', Say::t('Another submission arrived from the same person (lead #:id).', ['id' => $lead->id]));
                if ($live && $original->owner?->email) {   // the person is writing again: the owner who is working this lead should know
                    \App\Models\OutboxMessage::create(['lead_id' => $original->id, 'channel' => 'email', 'recipient' => $original->owner->email, 'kind' => 'arrived',
                        'subject' => "{$original->fullName()} wrote again", 'body' => 'A new message came in from the same person: '.\Illuminate\Support\Str::limit((string) $lead->message, 200)]);
                }

                return $lead;
            }

            $lead->record('scored', Say::t('Scored :score (:tier).', ['score' => $lead->score, 'tier' => (string) $lead->tier], ['tier']), ['breakdown' => $result['breakdown']]);

            $choice = $this->router->choose($lead);
            $lead->update(['owner_id' => $choice['owner']?->id, 'status' => Lead::STATUS_ROUTED, 'routed_at' => now()]);
            $lead->record($choice['owner'] ? 'routed' : 'unassigned', $choice['reason']);

            if ($live) {
                $this->notify($lead->refresh());
            }

            return $lead;
        });
    }

    private function findDuplicate(Lead $lead): ?Lead
    {
        // Only a lead that is still open can be "the same enquiry". A person whose earlier lead was closed (became a customer, no reply, wrong number...)
        // who writes again is a NEW enquiry: it must be routed, timed and alerted, not hidden as a duplicate of a finished lead.
        return Lead::where('id', '!=', $lead->id)
            ->whereNull('closed_at')
            ->whereNotIn('status', [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD])
            ->where(function ($q) use ($lead) {
                $q->when($lead->email_normalized, fn ($w) => $w->orWhere('email_normalized', $lead->email_normalized))
                    ->when($lead->phone_e164, fn ($w) => $w->orWhere('phone_e164', $lead->phone_e164));
            })
            ->orderBy('id')->first();
    }

    /** Records the alerts the workspace chose for a new lead (see Alerts in settings). The delivery job turns them into real email and Slack posts. */
    private function notify(Lead $lead): void
    {
        app(\App\Services\Engage\AlertDispatcher::class)->arrived($lead);
    }
}
