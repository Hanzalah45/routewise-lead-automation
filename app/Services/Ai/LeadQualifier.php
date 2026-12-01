<?php

namespace App\Services\Ai;

use App\Support\Say;
use App\Models\Lead;

/**
 * Qualifies a lead's message and stores the answer next to (never instead of) the rule score.
 * A provider failure is recorded on the lead and the rule-based reader answers instead, so a lead is never blocked or lost.
 */
class LeadQualifier
{
    public const INTENTS = ['buying', 'researching', 'support', 'partnership', 'job_seeker', 'spam', 'unclear'];
    public const INTENT_LABELS = ['buying' => 'Buying', 'researching' => 'Researching', 'support' => 'Existing customer', 'partnership' => 'Partnership', 'job_seeker' => 'Job seeker', 'spam' => 'Spam', 'unclear' => 'Unclear'];

    public function __construct(private readonly ?QualificationProvider $provider = null) {}

    public function provider(): QualificationProvider
    {
        if ($this->provider) {
            return $this->provider;
        }
        $cfg = config('routewise.ai');
        $driver = config('routewise.public_demo') ? 'demo' : $cfg['driver'];

        return match (true) {
            $driver === 'openai' && filled($cfg['openai']['key']) => new OpenAiQualification($cfg['openai']['key'], $cfg['openai']['model'], $cfg['openai']['url']),
            $driver === 'anthropic' && filled($cfg['anthropic']['key']) => new AnthropicQualification($cfg['anthropic']['key'], $cfg['anthropic']['model'], $cfg['anthropic']['url']),
            default => new RuleQualification(),
        };
    }

    /**
     * @param  list<string>  $replies  messages the lead has sent back, so a reply can sharpen the picture
     * @return array<string,mixed> the stored result
     */
    public function qualify(Lead $lead, array $replies = []): array
    {
        $input = [
            'name' => $lead->fullName(), 'company' => $lead->company, 'job_title' => $lead->job_title, 'country' => $lead->country,
            'message' => $lead->message, 'tier' => $lead->tier, 'score' => (int) $lead->score, 'replies' => $replies,
        ];

        $provider = $this->provider();
        $fallback = false;
        try {
            $result = $this->normalise($provider->qualify($input));
        } catch (\Throwable $e) {
            report($e);
            $lead->record('ai_failed', Say::t('The AI provider could not be used (:error). The rule-based reader answered instead.', ['error' => mb_substr($e->getMessage(), 0, 120)]));
            $provider = new RuleQualification();
            $result = $this->normalise($provider->qualify($input));
            $fallback = true;
        }

        $result['is_ai'] = $provider->isAi();
        $result['fallback'] = $fallback;

        $lead->update([
            'ai' => $result, 'ai_provider' => $provider->label(), 'qualified_at' => now(),
            'fast_track' => $this->isFastTrack($result, $lead),
        ]);
        $lead->record('qualified', Say::t(':provider: :intent, urgency :urgency. :summary', ['provider' => (string) $provider->label(), 'intent' => self::INTENT_LABELS[$result['intent']], 'urgency' => (string) $result['urgency'], 'summary' => (string) $result['summary']], words: ['intent', 'urgency']), ['ai' => $result]);

        return $result;
    }

    /** Buying intent with high urgency gets the shortest response deadline, whatever the rule score says. */
    public function isFastTrack(array $result, Lead $lead): bool
    {
        return $result['intent'] === 'buying' && $result['urgency'] === 'high' && $lead->tier !== 'spam';
    }

    /** Clamps whatever a provider returned to the allowed values, so the UI and SLA never see surprises. */
    public function normalise(array $raw): array
    {
        $pick = fn ($v, array $allowed, string $default) => is_string($v) && in_array(strtolower($v), $allowed, true) ? strtolower($v) : $default;
        $text = fn ($v, int $n) => is_string($v) ? mb_substr(trim(strip_tags($v)), 0, $n) : '';
        $size = $raw['team_size'] ?? null;
        $confidence = $raw['confidence'] ?? 0;

        return [
            'intent' => $pick($raw['intent'] ?? null, self::INTENTS, 'unclear'),
            'urgency' => $pick($raw['urgency'] ?? null, ['high', 'medium', 'low'], 'low'),
            'budget_signal' => $pick($raw['budget_signal'] ?? null, ['explicit', 'implied', 'none'], 'none'),
            'timeline' => ($t = $text($raw['timeline'] ?? null, 60)) !== '' ? $t : null,
            'team_size' => is_numeric($size) && $size > 0 && $size < 100000 ? (int) $size : null,
            'summary' => $text($raw['summary'] ?? null, 240) ?: 'No summary was returned.',
            'next_step' => $text($raw['next_step'] ?? null, 200) ?: 'Review the message and decide.',
            'confidence' => is_numeric($confidence) ? round(max(0, min(1, (float) $confidence)), 2) : 0.0,
        ];
    }
}
