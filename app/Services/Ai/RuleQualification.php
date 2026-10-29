<?php

namespace App\Services\Ai;

/**
 * The default reader: plain keyword and pattern rules, no model and no network. It is deliberately simple and is labelled
 * "Rule-based (not AI)" everywhere it appears. Its confidence is a heuristic (how many signals it found), not a model score.
 */
class RuleQualification implements QualificationProvider
{
    public function qualify(array $input): array
    {
        $text = mb_strtolower(trim(($input['message'] ?? '').' '.implode(' ', $input['replies'] ?? [])));
        $intent = $this->intent($text, $input);
        $urgency = $this->urgency($text);
        $budget = $this->budget($text);
        $timeline = $this->timeline($text);
        $team = $this->teamSize($text);

        $signals = (int) ($budget !== 'none') + (int) ($timeline !== null) + (int) ($team !== null);
        $confidence = $intent === 'unclear' ? 0.3 : min(0.9, 0.5 + ($signals * 0.1) + (mb_strlen($text) > 60 ? 0.15 : 0));

        return [
            'intent' => $intent, 'urgency' => $urgency, 'budget_signal' => $budget, 'timeline' => $timeline, 'team_size' => $team,
            'summary' => $this->summary($intent, $input, $timeline, $team),
            'next_step' => $this->nextStep($intent, $urgency),
            'confidence' => round($confidence, 2),
        ];
    }

    public function label(): string
    {
        return 'Rule-based (not AI)';
    }

    public function isAi(): bool
    {
        return false;
    }

    private function intent(string $t, array $input): string
    {
        $spam = ($input['tier'] ?? '') === 'spam' || collect(config('routewise.spam_keywords'))->contains(fn ($k) => $t !== '' && str_contains($t, $k));

        return match (true) {
            $spam => 'spam',
            (bool) preg_match('/\b(jobs?|hiring|vacanc(y|ies)|resume|cv|internship|careers?)\b/', $t) => 'job_seeker',
            (bool) preg_match("/(not working|doesn'?t work|refund|cancell?ation|invoice problem|can'?t log ?in|broken|complain)/", $t) => 'support',
            (bool) preg_match('/(partner|reseller|white.?label|collaborat|affiliate)/', $t) => 'partnership',
            (bool) preg_match('/\b(pricing|price|quote|demo|trial|buy|purchase|proposal|contract|budget|how much|cost|seats|per user)\b/', $t) => 'buying',
            (bool) preg_match('/(how does|how do|what is|information|details|learn|interested|tell me more|evaluat|compar|small)/', $t) => 'researching',
            default => 'unclear',
        };
    }

    private function urgency(string $t): string
    {
        return match (true) {
            (bool) preg_match('/\b(urgent(ly)?|asap|immediately|today|tonight|right away|this week|deadline|within (minutes|the hour|an hour|24 hours))\b|by the \d{1,2}(st|nd|rd|th)|before .{0,30}(starts?|launch)/', $t) => 'high',
            (bool) preg_match('/\b(next week|this month|next month|soon|q[1-4]|quarter|campaign|choosing a tool|decision)\b/', $t) => 'medium',
            default => 'low',
        };
    }

    private function budget(string $t): string
    {
        return match (true) {
            (bool) preg_match('/(budget (is )?(approved|allocated|of)|approved budget|[\$£€]\s?\d)/', $t) => 'explicit',
            (bool) preg_match('/\b(budget|pricing|quote|price|cost|how much|proposal)\b/', $t) => 'implied',
            default => 'none',
        };
    }

    private function timeline(string $t): ?string
    {
        foreach (['/\b(this week|next week|this month|next month|today|tomorrow|within minutes|right away)\b/', '/\bq[1-4]\b/', '/by the \d{1,2}(st|nd|rd|th)/', '/\bnext (quarter|year)\b/'] as $pattern) {
            if (preg_match($pattern, $t, $m)) {
                return preg_match('/^q[1-4]$/', $m[0]) ? strtoupper($m[0]) : $m[0];
            }
        }

        return null;
    }

    private function teamSize(string $t): ?int
    {
        foreach (['/\b(\d{1,5})\s*(seats|users|people|reps|agents|employees|staff|members)\b/', '/\bteam of (\d{1,5})\b/', '/\b(\d{1,5})[- ]person\b/'] as $pattern) {
            if (preg_match($pattern, $t, $m)) {
                return (int) $m[1];
            }
        }

        return null;
    }

    private function summary(string $intent, array $input, ?string $timeline, ?int $team): string
    {
        $who = $input['name'].(! empty($input['company']) ? " ({$input['company']})" : '');
        $extras = array_filter([$team ? "about {$team} users" : null, $timeline ? "timeline: {$timeline}" : null]);
        $tail = $extras ? '; '.implode('; ', $extras) : '';

        return match ($intent) {
            'buying' => "{$who} shows buying interest{$tail}.",
            'researching' => "{$who} is researching options{$tail}.",
            'support' => "{$who} is asking for help with something they already use.",
            'partnership' => "{$who} is proposing a partnership.",
            'job_seeker' => "{$who} looks like a job enquiry, not a sales lead.",
            'spam' => "{$who} looks like spam.",
            default => "{$who} sent too little to tell what they need.",
        };
    }

    private function nextStep(string $intent, string $urgency): string
    {
        return match (true) {
            $intent === 'buying' && $urgency === 'high' => 'Call now and offer a demo slot: they asked for speed.',
            $intent === 'buying' => 'Reply with a pricing overview and propose a demo.',
            $intent === 'researching' => 'Send an overview and ask what they are trying to solve.',
            $intent === 'support' => 'Pass to support instead of sales.',
            $intent === 'partnership' => 'Forward to the partnerships contact.',
            $intent === 'job_seeker' => 'Send to HR or careers; do not route to sales.',
            $intent === 'spam' => 'Ignore.',
            default => 'Ask one clarifying question before spending time.',
        };
    }
}
