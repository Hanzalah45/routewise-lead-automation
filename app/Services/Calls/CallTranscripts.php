<?php

namespace App\Services\Calls;

use App\Exceptions\RuleViolation;
use App\Models\AuditLog;
use App\Models\CallRecord;
use App\Models\User;
use App\Services\Ai\RecordingTranscriber;

/**
 * Fetches the transcript Zoom made of a call's recording and keeps it on the call, with the plain text flags. Zoom only has a transcript when
 * the account's Zoom Phone plan and settings produce one, so "Zoom has none" is a normal answer, not an error. Transcripts are personal data:
 * only people who may review calls can fetch or read them, and every fetch is audited.
 */
class CallTranscripts
{
    public function __construct(private readonly ZoomApi $api, private readonly RecordingTranscriber $speech) {}

    public function fetch(CallRecord $call, User $actor): void
    {
        if (! $call->has_recording) {
            throw RuleViolation::because(__('This call has no recording, so there is nothing to transcribe.'));
        }
        if (! $this->api->configured()) {
            throw RuleViolation::because(__('Connect the Zoom call history credentials first (Integrations).'));
        }

        // A transcript made by a paid speech service is not made again on every click: the audio would be sent and billed each time.
        if ($call->transcript_state === 'fetched' && filled($call->transcript_source) && filled($call->transcript)) {
            throw RuleViolation::because(__('This call already has a transcript.'));
        }

        $source = null;
        try {
            $raw = filled($call->recording_ref) ? $this->api->transcript($call->recording_ref) : null;
            $text = $raw === null ? '' : TranscriptParser::plain($raw);
            if ($text === '' && $this->speech->available()) {
                // Zoom has none: the operator chose a speech-to-text provider, so the recording's audio is sent there.
                $meta = $this->api->recording((string) $call->recording_ref, $call->started_at, $call->provider_call_id);
                $made = $meta && filled($meta['url']) ? $this->speech->transcribe($meta['url']) : null;
                if ($made !== null) {
                    $text = TranscriptParser::plain($made);
                    $source = $this->speech->label();
                }
            }
        } catch (\RuntimeException $e) {
            $call->forceFill(['transcript_state' => 'failed'])->save();
            throw RuleViolation::because($e->getMessage());
        }

        if ($text === '') {
            $call->forceFill(['transcript_state' => 'unavailable', 'transcript' => null, 'flags' => null])->save();
            AuditLog::record('call.transcript_unavailable', $actor, $call);

            throw RuleViolation::because(__('Zoom has no transcript for this recording. Zoom makes one only when the account\'s plan and settings produce it (for example, an admin has to enable transcription in Zoom Phone).'));
        }

        $call->forceFill(['transcript' => $text, 'transcript_state' => 'fetched', 'transcript_source' => $source, 'transcript_at' => now(), 'flags' => TranscriptFlags::detect($text), 'summary' => null, 'summary_label' => null, 'summary_at' => null])->save();
        AuditLog::record($source ? 'call.transcript_machine_made' : 'call.transcript_fetched', $actor, $call);
    }
}
