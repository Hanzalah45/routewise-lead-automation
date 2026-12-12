<?php

namespace App\Services\Privacy;

use App\Models\ConsentLog;
use App\Models\Lead;

/**
 * Keeps the proof of consent: every time a lead arrives with a yes or a no, and every time someone is put on the do-not-contact list.
 * Only a fingerprint of the email address or phone number is stored (the same one the privacy-request audit entry uses), so the log
 * can outlive an erasure without keeping anything that identifies the person.
 */
class ConsentLedger
{
    /** The same fingerprint PersonData::fingerprint gives for "email:x" and "phone:digits". */
    public static function fingerprint(string $key): string
    {
        return substr(hash_hmac('sha256', $key, (string) config('app.key')), 0, 12);
    }

    public static function keyFor(?string $email, ?string $phone): ?string
    {
        if (filled($email)) {
            return 'email:'.mb_strtolower(trim($email));
        }
        $digits = preg_replace('/\D+/', '', (string) $phone);

        return $digits !== '' ? 'phone:'.$digits : null;
    }

    public function record(string $key, string $action, string $source, ?int $leadId = null): ConsentLog
    {
        return ConsentLog::create(['subject' => self::fingerprint($key), 'purpose' => 'contact', 'action' => $action, 'source' => mb_substr($source, 0, 40), 'lead_id' => $leadId, 'created_at' => now()]);
    }

    /** Called when a lead is saved: a yes or a no on the form is logged; "not asked" (null) is not consent and is not logged. */
    public function fromLead(Lead $lead, string $source = 'form'): void
    {
        if ($lead->consent === null) {
            return;
        }
        $key = self::keyFor($lead->email_normalized ?? $lead->email, $lead->phone_e164 ?? $lead->phone);
        if ($key === null) {
            return;
        }
        $this->record($key, $lead->consent ? ConsentLog::GRANTED : ConsentLog::WITHDRAWN, $source, $lead->id);
    }

    /** @return list<array{action:string,source:string,at:string}> the history for one person, oldest first */
    public function historyFor(string $key): array
    {
        return ConsentLog::query()->where('subject', self::fingerprint($key))->orderBy('id')->get()
            ->map(fn (ConsentLog $c) => ['action' => $c->action, 'source' => $c->source, 'at' => $c->created_at->toIso8601String()])->all();
    }
}
