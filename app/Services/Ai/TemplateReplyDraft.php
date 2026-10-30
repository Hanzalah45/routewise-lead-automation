<?php

namespace App\Services\Ai;

/** The default drafter: fixed wording filled from the lead's own fields. It is not AI and says so. It never states a price, date or promise. */
class TemplateReplyDraft implements ReplyDraftProvider
{
    public function draft(array $input): array
    {
        $first = trim((string) explode(' ', trim((string) ($input['name'] ?? '')))[0]) ?: 'there';
        $brand = (string) ($input['brand'] ?? 'our team');
        $sender = (string) ($input['sender'] ?? $brand);
        $company = filled($input['company'] ?? null) ? ' at '.$input['company'] : '';
        $question = match ($input['intent'] ?? 'unclear') {
            'buying' => 'Roughly how many people would use it, and when would you like to start?',
            'researching' => 'What are you hoping to solve?',
            'support' => 'Could you share the email on your account so we can look into it?',
            'partnership' => 'Could you tell us a little about what you have in mind?',
            default => 'Could you tell us a little more about what you need?',
        };

        if (($input['channel'] ?? 'email') === 'whatsapp') {
            return ['subject' => null, 'body' => "Hi {$first}, thanks for getting in touch with {$brand}. {$question} - {$sender}"];
        }

        return ['subject' => "Thanks for contacting {$brand}", 'body' => "Hi {$first},\n\nThanks for getting in touch{$company}. So we can help you properly: {$question}\n\nBest,\n{$sender}"];
    }

    public function label(): string
    {
        return 'Template (not AI)';
    }

    public function isAi(): bool
    {
        return false;
    }
}
