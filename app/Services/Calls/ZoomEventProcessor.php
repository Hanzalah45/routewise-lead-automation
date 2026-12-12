<?php

namespace App\Services\Calls;

use App\Support\Say;
use App\Models\CallIntent;
use App\Models\CallRecord;
use App\Models\FollowUp;
use App\Models\Lead;
use App\Models\ProviderEvent;
use App\Support\CallSettings;
use App\Support\WorkspaceTime;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;

/**
 * Turns Zoom Phone events into call records, inside one workspace. Event names and fields follow Zoom's Phone event reference as fetched
 * on 2026-10-30; they have never been delivered by a live Zoom account to this app, only by the tests.
 *
 *  ringing / answered / connected   update the record, nothing is written to the lead
 *  missed / rejected / voicemail    the call ended without a conversation
 *  ended                            ends a call that was connected
 *  call element completed           the final facts: direction, times, talk time, result, recording id
 *  recording completed              marks that a recording exists in Zoom (it is not downloaded or played here)
 *
 * The same delivery twice changes nothing. A call is attached to a lead only when exactly one lead has the other party's number.
 * A connected call is never counted as first contact here; a person does that from the call.
 */
class ZoomEventProcessor
{
    public function __construct(private readonly CallMatcher $matcher, private readonly WorkspaceTime $time) {}

    /** @param  array<string,mixed>  $body  the decoded webhook body
     * @return string "processed", "duplicate" or "ignored" */
    public function handle(array $body): string
    {
        $event = (string) ($body['event'] ?? '');
        $object = (array) Arr::get($body, 'payload.object', []);
        $key = $this->eventKey($event, $object, $body['event_ts'] ?? null);
        if (! $this->claim($key)) {
            return 'duplicate';
        }

        $handled = match ($event) {
            'phone.caller_ringing', 'phone.callee_ringing' => $this->ringing($object),
            'phone.callee_answered', 'phone.caller_connected' => $this->answered($object),
            'phone.callee_missed' => $this->finish($object, 'missed', $object['handup_result'] ?? 'Missed'),
            'phone.callee_rejected' => $this->finish($object, 'rejected', 'Rejected'),
            'phone.caller_ended', 'phone.callee_ended' => $this->ended($object),
            'phone.voicemail_received' => $this->voicemail($object),
            'phone.caller_call_element_completed', 'phone.callee_call_element_completed' => $this->elements($object),
            'phone.recording_completed' => $this->recordings($object),
            default => false,
        };

        return $handled ? 'processed' : 'ignored';
    }

    /**
     * One row of Zoom's call history, applied the same way as a completed call element. Safe to run any number of times, and for calls the
     * webhook already delivered: it only fills what is known. Returns false for a row with no call id.
     */
    public function ingestHistoryRow(array $h): bool
    {
        $id = $h['call_id'] ?? $h['id'] ?? null;
        if (! $id) {
            return false;
        }
        $direction = strtolower((string) ($h['direction'] ?? ''));
        $result = (string) ($h['call_result'] ?? $h['result'] ?? '');
        $this->upsert(['call_id' => $id, 'caller_did_number' => $h['caller_number'] ?? null, 'callee_did_number' => $h['callee_number'] ?? null], function (CallRecord $c) use ($h, $direction, $result) {
            $c->direction = in_array($direction, ['inbound', 'outbound'], true) ? $direction : $c->direction;
            $c->started_at = $this->at($h['date_time'] ?? $h['start_time'] ?? null) ?? $c->started_at;
            $c->answered_at = $this->at($h['answer_start_time'] ?? null) ?? $c->answered_at;
            $c->ended_at = $this->at($h['end_time'] ?? null) ?? $c->ended_at;
            $answered = $c->answered_at !== null || str_contains(strtolower($result), 'connected');
            $c->talk_seconds = $answered && isset($h['duration']) ? (int) $h['duration'] : $c->talk_seconds;
            $c->result = $result !== '' ? $result : ($c->result ?? ($answered ? 'Call connected' : 'No Answer'));
            // Zoom's real history rows say "recorded" in recording_status and carry no recording id (seen live, 2 Nov 2026).
            if ((! empty($h['has_recording']) || ($h['recording_status'] ?? null) === 'recorded') && ! $c->has_recording) {
                $c->has_recording = true;
                $c->recording_ref = $h['recording_id'] ?? $c->recording_ref;
            }
            $c->status = $this->statusFromResult($c->result, $c);
        });

        return true;
    }

    private function ringing(array $o): bool
    {
        $this->upsert($o, fn (CallRecord $c) => $c->fill(['started_at' => $this->at($o['ringing_start_time'] ?? null) ?? $c->started_at, 'agent_extension' => $this->ext($o) ?? $c->agent_extension]));

        return true;
    }

    private function answered(array $o): bool
    {
        $this->upsert($o, function (CallRecord $c) use ($o) {
            if (! $c->isFinal()) {
                $c->status = 'connected';
            }
            $c->answered_at = $this->at($o['answer_start_time'] ?? $o['connected_start_time'] ?? null) ?? $c->answered_at ?? now();
            $c->started_at ??= $this->at($o['ringing_start_time'] ?? null);
        });

        return true;
    }

    private function finish(array $o, string $status, ?string $result): bool
    {
        $this->upsert($o, function (CallRecord $c) use ($o, $status, $result) {
            $c->status = $c->answered_at ? $c->status : $status;   // a call that was answered is not "missed" because a late event says so
            $c->result = $result ?? $c->result;
            $c->ended_at = $this->at($o['call_end_time'] ?? null) ?? $c->ended_at ?? now();
            $c->started_at ??= $this->at($o['ringing_start_time'] ?? null);
        });

        return true;
    }

    private function ended(array $o): bool
    {
        $this->upsert($o, function (CallRecord $c) use ($o) {
            $c->ended_at = $this->at($o['call_end_time'] ?? null) ?? $c->ended_at ?? now();
            if ($c->status === 'connected') {
                $c->status = 'ended';
            }
        });

        return true;
    }

    private function voicemail(array $o): bool
    {
        $this->upsert($o, function (CallRecord $c) use ($o) {
            $c->status = 'voicemail';
            $c->result = 'Voicemail';
            $c->started_at ??= $this->at($o['date_time'] ?? null);
            $c->from_number ??= $o['caller_number'] ?? null;
            $c->to_number ??= $o['callee_number'] ?? null;
        });

        return true;
    }

    /** The element events are the final account of a call: they carry the direction, the times, the talk time and the result. */
    private function elements(array $o): bool
    {
        foreach ((array) ($o['call_elements'] ?? []) as $el) {
            $this->upsert(['call_id' => $el['call_id'] ?? null, 'caller_did_number' => $el['caller_did_number'] ?? null, 'callee_did_number' => $el['callee_did_number'] ?? null], function (CallRecord $c) use ($el) {
                $c->direction = in_array($el['direction'] ?? null, ['inbound', 'outbound'], true) ? $el['direction'] : $c->direction;
                $c->started_at = $this->at($el['start_time'] ?? null) ?? $c->started_at;
                $c->answered_at = $this->at($el['answer_time'] ?? null) ?? $c->answered_at;
                $c->ended_at = $this->at($el['end_time'] ?? null) ?? $c->ended_at;
                $c->talk_seconds = isset($el['talk_time']) ? (int) $el['talk_time'] : $c->talk_seconds;
                $c->result = $el['result'] ?? $c->result;
                $c->from_number ??= $el['caller_did_number'] ?? null;
                $c->to_number ??= $el['callee_did_number'] ?? null;
                if (! empty($el['recording_id'])) {
                    $c->has_recording = true;
                    $c->recording_ref = $el['recording_id'];
                }
                $c->status = $this->statusFromResult((string) ($el['result'] ?? ''), $c);
            });
        }

        return true;
    }

    private function recordings(array $o): bool
    {
        foreach ((array) ($o['recordings'] ?? []) as $r) {
            // Zoom's real recording payload has not been seen yet (the stored id is rejected by its download endpoint), so its field names and
            // the shape of its download address are logged, never their values.
            \Illuminate\Support\Facades\Log::info('zoom recording payload shape', ['keys' => array_keys((array) $r), 'download_path' => preg_replace('/[0-9a-f]{16,}/i', '{id}', (string) parse_url((string) ($r['download_url'] ?? ''), PHP_URL_PATH))]);
            $this->upsert(['call_id' => $r['call_id'] ?? null, 'caller_did_number' => $r['caller_number'] ?? null, 'callee_did_number' => $r['callee_number'] ?? null], function (CallRecord $c) use ($r) {
                $c->has_recording = true;
                $c->recording_ref = $r['id'] ?? $c->recording_ref;
                $c->direction = in_array($r['direction'] ?? null, ['inbound', 'outbound'], true) ? $r['direction'] : $c->direction;
                $c->started_at ??= $this->at($r['date_time'] ?? null);
            });
        }

        return true;
    }

    private function statusFromResult(string $result, CallRecord $c): string
    {
        $r = strtolower($result);

        return match (true) {
            str_contains($r, 'connected') => 'ended',
            str_contains($r, 'voicemail') => 'voicemail',
            str_contains($r, 'reject') => 'rejected',
            str_contains($r, 'no answer'), str_contains($r, 'busy'), str_contains($r, 'cancel'), str_contains($r, 'miss') => 'missed',
            // A history row only exists for a call that is over; a new record has no status yet, and a result Zoom words differently stays "ended".
            default => $c->wasAnswered() ? 'ended' : ($c->status ?? 'ended'),
        };
    }

    /** Creates or updates the record for this call id, then tries to attach it to a lead and writes the timeline once the call is over. */
    private function upsert(array $o, callable $apply): ?CallRecord
    {
        $id = $o['call_id'] ?? null;
        if (! $id) {
            return null;
        }

        $call = CallRecord::firstOrNew(['provider' => 'zoom', 'provider_call_id' => (string) $id]);
        $call->from_number ??= Arr::get($o, 'caller.phone_number') ?? ($o['caller_did_number'] ?? null);
        $call->to_number ??= Arr::get($o, 'callee.phone_number') ?? ($o['callee_did_number'] ?? null);
        $apply($call);
        $call->save();

        if (! $call->lead_id && $call->match_state !== 'manual') {
            [$state, $lead] = $this->matcher->find($call);
            $call->forceFill(['match_state' => $state, 'lead_id' => $lead?->id])->save();
        }
        $this->creditPlacer($call);
        $this->writeTimeline($call);

        return $call;
    }

    /**
     * Credits a call to the person who pressed "Call here" on that lead in HizFlow a few minutes before it started. Only for calls that are not
     * known to be incoming, and only a hint: the call itself is what the phone system reported.
     */
    private function creditPlacer(CallRecord $call): void
    {
        if ($call->placed_by || ! $call->lead_id || $call->direction === 'inbound') {
            return;
        }
        $at = $call->started_at ?? now();
        $intent = CallIntent::where('lead_id', $call->lead_id)->whereBetween('created_at', [$at->copy()->subMinutes(5), $at->copy()->addMinute()])->latest('id')->first();
        if ($intent) {
            $call->forceFill(['placed_by' => $intent->user_id])->save();
        }
    }

    /** One timeline entry per call, written when the call is over and attached to a lead. Never marks first contact. */
    private function writeTimeline(CallRecord $call): void
    {
        if ($call->logged_at || ! $call->lead_id || ! $call->isFinal()) {
            return;
        }
        // An answered call is written once its element report arrives: only that carries the direction and the talk time.
        if ($call->status === 'ended' && $call->result === null) {
            return;
        }

        $lead = Lead::find($call->lead_id);
        if (! $lead) {
            return;
        }
        $when = $this->time->show($call->started_at ?? $call->created_at);
        $who = $call->direction === 'inbound' ? 'Incoming call' : ($call->direction === 'outbound' ? 'Outgoing call' : 'Call');
        $text = match ($call->status) {
            'missed' => $call->result
                ? Say::t(':who at :when was not answered (:result).', ['who' => $who, 'when' => $when, 'result' => (string) $call->result], words: ['who'])
                : Say::t(':who at :when was not answered.', ['who' => $who, 'when' => $when], words: ['who']),
            'rejected' => Say::t(':who at :when was rejected.', ['who' => $who, 'when' => $when], words: ['who']),
            'voicemail' => Say::t(':who at :when went to voicemail.', ['who' => $who, 'when' => $when], words: ['who']),
            default => ($call->talk_seconds
                ? Say::t(':who at :when was answered by the phone system and lasted :duration.', ['who' => $who, 'when' => $when, 'duration' => $this->duration($call->talk_seconds)], words: ['who'])
                : Say::t(':who at :when was answered by the phone system.', ['who' => $who, 'when' => $when], words: ['who']))
                ->and(Say::t('Whether it was a real conversation is for a person to record.')),
        };
        $lead->record('call_'.$call->status, $text, ['call' => $call->uuid, 'provider' => 'zoom']);
        $call->forceFill(['logged_at' => now()])->save();
        $this->scheduleCallback($call, $lead);
    }

    /**
     * When the workspace asks for it, a missed incoming call from a known lead becomes a "call back" follow-up for that lead's owner, once per call.
     * An open call follow-up that already exists is enough, so a lead who rings three times does not get three tasks.
     */
    private function scheduleCallback(CallRecord $call, Lead $lead): void
    {
        if ($call->callback_scheduled || $call->status !== 'missed' || ! $this->cameFromLead($call, $lead) || ! CallSettings::autoCallback()
            || in_array($lead->status, [Lead::STATUS_SPAM, Lead::STATUS_DUPLICATE, Lead::STATUS_HELD], true)) {
            return;
        }
        if (! FollowUp::where('lead_id', $lead->id)->where('status', 'open')->where('kind', 'call')->exists()) {
            $due = now()->addMinutes(CallSettings::callbackMinutes());
            $followUp = FollowUp::create(['lead_id' => $lead->id, 'owner_id' => $lead->owner_id, 'created_by' => null, 'kind' => 'call', 'due_at' => $due, 'note' => 'Call back: an incoming call was missed']);
            $lead->record('followup_scheduled', Say::t('HizFlow scheduled a call back for :when because an incoming call was missed.', ['when' => $this->time->show($due)]), ['follow_up' => $followUp->uuid, 'call' => $call->uuid]);
        }
        $call->forceFill(['callback_scheduled' => true])->save();
    }

    /**
     * Whether the lead was the one calling. The element report says so with a direction; a "missed" event arrives without one, and its name does not
     * say which side the Zoom user was on, so then the caller's number is compared with the lead's own number.
     */
    private function cameFromLead(CallRecord $call, Lead $lead): bool
    {
        if (in_array($call->direction, ['inbound', 'outbound'], true)) {
            return $call->direction === 'inbound';
        }
        $digits = fn (?string $n) => preg_replace('/\D/', '', (string) $n);
        $leadNumber = $digits($lead->phone_e164 ?: $lead->phone);

        return $leadNumber !== '' && $digits($call->from_number) === $leadNumber;
    }

    private function claim(string $key): bool
    {
        try {
            \Illuminate\Support\Facades\DB::transaction(fn () => ProviderEvent::create(['provider' => 'zoom', 'event_key' => $key]));   // a savepoint: PostgreSQL aborts the whole transaction on a duplicate key

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }

    private function eventKey(string $event, array $object, mixed $ts): string
    {
        $ids = [$object['call_id'] ?? null, collect((array) ($object['call_elements'] ?? []))->pluck('call_element_id')->implode(','), collect((array) ($object['recordings'] ?? []))->pluck('id')->implode(',')];

        return hash('sha256', $event.'|'.implode('|', array_map('strval', $ids)).'|'.$ts);
    }

    private function at(mixed $value): ?Carbon
    {
        try {
            return $value ? Carbon::parse($value)->utc() : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function ext(array $o): ?string
    {
        return Arr::get($o, 'caller.extension_number') ?? Arr::get($o, 'callee.extension_number');
    }

    private function duration(int $seconds): string
    {
        return $seconds >= 60 ? intdiv($seconds, 60).' min '.($seconds % 60).' s' : "{$seconds} s";
    }
}
