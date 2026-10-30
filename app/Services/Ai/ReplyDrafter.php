<?php

namespace App\Services\Ai;

use App\Models\Lead;
use App\Models\User;
use App\Services\Engage\EngageSettings;

/**
 * Suggests a reply to a lead. The result is text for a person to read, change and send through the normal email or WhatsApp form:
 * nothing is sent, nothing counts as contact, and nothing is stored as a message. An AI draft that mentions money, a promise, legal terms
 * or a link is thrown away and the plain template is used instead. A provider failure also falls back to the template.
 */
class ReplyDrafter
{
    public const CHANNELS = ['email', 'whatsapp'];

    public function __construct(private readonly ?ReplyDraftProvider $provider = null, private readonly ?EngageSettings $settings = null) {}

    public function provider(): ReplyDraftProvider
    {
        if ($this->provider) {
            return $this->provider;
        }
        $cfg = config('routewise.ai');
        $driver = config('routewise.public_demo') ? 'demo' : $cfg['driver'];

        return match (true) {
            in_array($driver, ['openai', 'anthropic'], true) && filled($cfg[$driver]['key']) => new LlmReplyDraft($driver, $cfg[$driver]['key'], $cfg[$driver]['model'], $cfg[$driver]['url']),
            default => new TemplateReplyDraft(),
        };
    }

    /** @return array{subject:?string, body:string, label:string, is_ai:bool, note:?string} */
    public function draft(Lead $lead, string $channel, User $sender): array
    {
        $input = [
            'name' => $lead->fullName(), 'company' => $lead->company, 'job_title' => $lead->job_title, 'country' => $lead->country, 'message' => $lead->message,
            'replies' => $lead->messages()->where('direction', 'in')->pluck('body')->all(), 'channel' => $channel, 'sender' => explode(' ', trim($sender->name))[0],
            'brand' => ($this->settings ?? app(EngageSettings::class))->brand(), 'intent' => $lead->ai['intent'] ?? 'unclear',
        ];

        $provider = $this->provider();
        $note = null;
        try {
            $draft = $this->clean($provider->draft($input), $channel);
            if ($provider->isAi() && ($reason = $this->unsafe($draft))) {
                $note = "The AI draft was discarded because it {$reason}. A plain template is shown instead.";
                $provider = new TemplateReplyDraft();
                $draft = $this->clean($provider->draft($input), $channel);
            }
        } catch (\Throwable $e) {
            report($e);
            $note = 'The AI provider could not be used ('.mb_substr($e->getMessage(), 0, 100).'). A plain template is shown instead.';
            $provider = new TemplateReplyDraft();
            $draft = $this->clean($provider->draft($input), $channel);
        }

        return $draft + ['label' => $provider->label(), 'is_ai' => $provider->isAi(), 'note' => $note];
    }

    /** Plain text only, bounded, and a subject only for email. */
    private function clean(array $draft, string $channel): array
    {
        $body = trim(strip_tags((string) ($draft['body'] ?? '')));
        $body = mb_substr($body, 0, $channel === 'whatsapp' ? 600 : 1500);
        $subject = $channel === 'email' ? mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) ($draft['subject'] ?? '')))), 0, 150) : null;

        if ($body === '') {
            throw new \RuntimeException('The draft was empty.');
        }

        return ['subject' => $channel === 'email' ? ($subject ?: 'Thanks for getting in touch') : null, 'body' => $body];
    }

    /** What a draft must never contain, because a person will skim it and a promise or a price in it is the company's word. */
    private function unsafe(array $draft): ?string
    {
        $text = ($draft['subject'] ?? '').' '.$draft['body'];

        return match (true) {
            (bool) preg_match('/[$€£₹]\s?\d|\d\s?(usd|eur|gbp|pkr|inr|%|percent)\b/i', $text) => 'mentioned a price or percentage',
            (bool) preg_match('/\b(guarantee|guaranteed|free of charge|discount|refund|contract|legal|lawsuit|warranty)\b/i', $text) => 'made a promise or used legal or money terms',
            (bool) preg_match('~https?://|www\.|\b\d{3}[\s-]?\d{3}[\s-]?\d{4}\b~i', $text) => 'contained a link or phone number',
            default => null,
        };
    }
}
