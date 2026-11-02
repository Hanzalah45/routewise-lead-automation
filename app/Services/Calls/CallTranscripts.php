<?php

namespace App\Services\Calls;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\CallRecord;
use App\Models\User;

/**
 * Fetches the transcript Zoom made of a call's recording and keeps it on the call, with the plain text flags. Zoom only has a transcript when
 * the account's Zoom Phone plan and settings produce one, so "Zoom has none" is a normal answer, not an error. Transcripts are personal data:
 * only people who may review calls can fetch or read them, and every fetch is audited.
 */
class CallTranscripts
{
    public function __construct(private readonly ZoomApi $api) {}

    public function fetch(CallRecord $call, User $actor): void
    {
        if (! $call->has_recording || blank($call->recording_ref)) {
            throw RuleViolation::because('This call has no recording, so there is nothing to transcribe.');
        }
        if (! $this->api->configured()) {
            throw RuleViolation::because('Connect the Zoom call history credentials first (Integrations).');
        }

        try {
            $raw = $this->api->transcript($call->recording_ref);
        } catch (\RuntimeException $e) {
            $call->forceFill(['transcript_state' => 'failed'])->save();
            throw RuleViolation::because($e->getMessage());
        }

        $text = $raw === null ? '' : TranscriptParser::plain($raw);
        if ($text === '') {
            $call->forceFill(['transcript_state' => 'unavailable', 'transcript' => null, 'flags' => null])->save();
            AuditLog::record('call.transcript_unavailable', $actor, $call);

            throw RuleViolation::because('Zoom has no transcript for this recording. Zoom makes one only when the account\'s plan and settings produce it (for example, an admin has to enable transcription in Zoom Phone).');
        }

        $call->forceFill(['transcript' => $text, 'transcript_state' => 'fetched', 'transcript_at' => now(), 'flags' => TranscriptFlags::detect($text), 'summary' => null, 'summary_label' => null, 'summary_at' => null])->save();
        AuditLog::record('call.transcript_fetched', $actor, $call);
    }
}
