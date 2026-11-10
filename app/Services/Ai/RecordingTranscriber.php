<?php

namespace App\Services\Ai;

use App\Services\Calls\ZoomApi;
use Illuminate\Support\Facades\Http;

/**
 * A machine transcript of a call recording, for calls where Zoom has no transcript of its own (seen live: "Admin has disabled this
 * transcription"). It sends the recording's audio to OpenAI's speech-to-text, so it runs only when the operator has chosen the openai driver and
 * set a key: Anthropic has no speech-to-text, and the public demo never sends anything. The result is labelled with the provider and model and
 * is a draft for a person to check against the recording. Written from OpenAI's documentation; tested only with faked responses.
 */
class RecordingTranscriber
{
    public function __construct(private readonly ZoomApi $zoom) {}

    public function available(): bool
    {
        return $this->settings() !== null;
    }

    /** "OpenAI gpt-4o-mini-transcribe", or null when this installation has no speech-to-text set up. */
    public function label(): ?string
    {
        $s = $this->settings();

        return $s ? mb_substr('OpenAI '.$s[1], 0, 60) : null;
    }

    /** The plain text of the recording, or null when there is nothing to transcribe. Throws \RuntimeException with a message safe to show. */
    public function transcribe(string $audioUrl): ?string
    {
        $s = $this->settings();
        if ($s === null) {
            return null;
        }
        [$key, $model, $url, $timeout] = $s;

        // A paid service: each workspace may have a limited number of recordings read per day, so one workspace cannot run up the operator's bill.
        $budget = 'ai-transcribe:'.(app(\App\Support\CurrentWorkspace::class)->id() ?? 0);
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($budget, 40)) {
            throw new \RuntimeException('This workspace reached today\'s limit of 40 recordings read by the speech service. Try again tomorrow.');
        }
        \Illuminate\Support\Facades\RateLimiter::hit($budget, 86400);

        $stream = $this->zoom->download($audioUrl);
        $audio = '';
        while (! $stream->eof() && strlen($audio) < 25_000_000) {   // OpenAI accepts at most 25 MB
            $audio .= $stream->read(8192);
        }
        if ($audio === '') {
            return null;
        }

        $r = Http::withToken($key)->timeout($timeout)->attach('file', $audio, 'call.mp3')
            ->post(rtrim($url, '/').'/audio/transcriptions', ['model' => $model, 'response_format' => 'text', 'temperature' => 0]);
        if (! $r->successful()) {
            throw new \RuntimeException("OpenAI answered {$r->status()} to the transcription request.");   // the key is never put in a message
        }
        $text = trim(strip_tags($r->body()));

        return $text === '' ? null : mb_substr($text, 0, 500000);
    }

    /** @return array{0:string,1:string,2:string,3:int}|null */
    private function settings(): ?array
    {
        $cfg = config('routewise.ai');
        if (config('routewise.public_demo') || ($cfg['driver'] ?? null) !== 'openai' || blank($cfg['openai']['key'] ?? null)) {
            return null;
        }

        return [$cfg['openai']['key'], $cfg['openai']['transcribe_model'], $cfg['openai']['url'], (int) ($cfg['openai']['transcribe_timeout_seconds'] ?? 90)];
    }
}
