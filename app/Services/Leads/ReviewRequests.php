<?php

namespace App\Services\Leads;

use App\Models\Lead;
use App\Models\Setting;
use App\Models\User;
use App\Services\Engage\EngageSettings;

/** The workspace's review link and message, and the text of a review request for one customer. A person always reads and sends it themselves. */
class ReviewRequests
{
    public const FIELDS = ['first_name' => "The customer's first name (or \"there\")", 'my_name' => 'Your first name', 'business' => 'Your business name', 'link' => 'Your review link (required)'];
    public const DEFAULT_MESSAGE = "Hi {first_name}, thank you for choosing {business}. If you were happy with our work, would you leave us a short review? It takes a minute: {link}\n\nThank you, {my_name}";
    /** Do not ask the same customer again within this many days. */
    public const REPEAT_DAYS = 30;

    public static function link(): ?string
    {
        return filled($v = Setting::get('reviews.link')) ? $v : null;
    }

    public static function message(): string
    {
        return filled($v = Setting::get('reviews.message')) ? $v : self::DEFAULT_MESSAGE;
    }

    /** A link a customer can safely be sent: https, a real host, no spaces or control characters, not too long. */
    public static function validLink(string $url): bool
    {
        $url = trim($url);
        if ($url === '' || mb_strlen($url) > 300 || preg_match('/[\s\x00-\x1F<>"\']/u', $url)) {
            return false;
        }
        $p = parse_url($url);

        return ($p['scheme'] ?? '') === 'https' && filled($p['host'] ?? null) && str_contains((string) $p['host'], '.') && ! isset($p['user']) && ! isset($p['pass']);
    }

    /** Names in curly brackets that are not a known field. @return list<string> */
    public static function unknownFields(string $text): array
    {
        preg_match_all('/\{([^{}]*)\}/u', $text, $m);

        return array_values(array_unique(array_map(fn ($n) => '{'.$n.'}', array_filter($m[1], fn ($n) => ! array_key_exists($n, self::FIELDS)))));
    }

    /** @return array{subject:string, body:string} */
    public function draft(Lead $lead, User $sender): array
    {
        $first = trim((string) $lead->first_name) ?: 'there';
        $values = ['{first_name}' => $first, '{my_name}' => explode(' ', trim($sender->name))[0] ?: $sender->name, '{business}' => app(EngageSettings::class)->brand(), '{link}' => (string) self::link()];

        return ['subject' => strtr('How did we do, {first_name}?', $values), 'body' => strtr(self::message(), $values)];
    }

    /** Why this customer should not be asked now, or null when asking is fine. */
    public function blocker(Lead $lead): ?string
    {
        if (! self::link()) {
            return 'Add your review link first (Settings > Reviews).';
        }
        if ($lead->erased_at !== null) {
            return 'This person asked for their data to be erased.';
        }
        if ($lead->consent === false) {
            return 'This person did not agree to be contacted.';
        }
        if ($lead->review_requested_at && $lead->review_requested_at->gt(now()->subDays(self::REPEAT_DAYS))) {
            return 'They were asked '.$lead->review_requested_at->diffForHumans().'. Wait at least '.self::REPEAT_DAYS.' days before asking again.';
        }

        return null;
    }
}
