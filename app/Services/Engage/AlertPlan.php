<?php

namespace App\Services\Engage;

use App\Models\Setting;

/**
 * Who is alerted, and where, at each of the three moments in a lead's first-response story:
 *   arrived        a new lead has just been assigned to an owner
 *   missed_first   the first deadline passed with no human contact (the lead is normally moved to the next owner)
 *   missed_second  the second deadline passed too
 * Each moment has a few switches: the assigned owner, the previous owner (first miss only), the manager address from the
 * Response time page, any named people, and Slack. Stored per workspace as one small JSON setting per moment. A workspace that never
 * saved anything gets the defaults, which are exactly what Routewise did before alerts could be edited.
 */
class AlertPlan
{
    public const EVENTS = ['arrived', 'missed_first', 'missed_second'];

    public const TITLES = [
        'arrived' => 'A new lead arrives',
        'missed_first' => 'The first deadline is missed',
        'missed_second' => 'Still no answer after the second deadline',
    ];

    /** @return array{assignee:bool,previous:bool,manager:bool,users:list<int>,owners:list<int>,slack:string,whatsapp:bool} */
    public static function defaults(string $event): array
    {
        return match ($event) {
            'arrived' => ['assignee' => true, 'previous' => false, 'manager' => false, 'users' => [], 'owners' => [], 'slack' => 'hot', 'whatsapp' => false],
            'missed_first' => ['assignee' => true, 'previous' => false, 'manager' => true, 'users' => [], 'owners' => [], 'slack' => 'all', 'whatsapp' => false],
            default => ['assignee' => false, 'previous' => false, 'manager' => true, 'users' => [], 'owners' => [], 'slack' => 'all', 'whatsapp' => false],
        };
    }

    /** What Slack may be set to at this moment. Only a new lead can be limited to hot ones. */
    public static function slackChoices(string $event): array
    {
        return $event === 'arrived' ? ['off', 'hot', 'all'] : ['off', 'all'];
    }

    /** @return array{assignee:bool,previous:bool,manager:bool,users:list<int>,slack:string} */
    public function get(string $event): array
    {
        $d = self::defaults($event);
        $raw = Setting::get("alerts.{$event}");
        $stored = filled($raw) ? json_decode($raw, true) : null;
        if (! is_array($stored)) {
            return $d;
        }

        return [
            'assignee' => (bool) ($stored['assignee'] ?? $d['assignee']),
            'previous' => $event === 'missed_first' && (bool) ($stored['previous'] ?? false),
            'manager' => (bool) ($stored['manager'] ?? $d['manager']),
            'users' => array_values(array_unique(array_filter(array_map('intval', (array) ($stored['users'] ?? [])), fn ($i) => $i > 0))),
            'owners' => array_values(array_unique(array_filter(array_map('intval', (array) ($stored['owners'] ?? [])), fn ($i) => $i > 0))),
            'slack' => in_array($stored['slack'] ?? null, self::slackChoices($event), true) ? $stored['slack'] : $d['slack'],
            'whatsapp' => (bool) ($stored['whatsapp'] ?? false),
        ];
    }

    /** @param array{assignee?:bool,previous?:bool,manager?:bool,users?:array,slack?:string} $plan */
    public function save(string $event, array $plan): void
    {
        Setting::put("alerts.{$event}", json_encode([
            'assignee' => (bool) ($plan['assignee'] ?? false),
            'previous' => $event === 'missed_first' && (bool) ($plan['previous'] ?? false),
            'manager' => (bool) ($plan['manager'] ?? false),
            'users' => array_values(array_unique(array_map('intval', (array) ($plan['users'] ?? [])))),
            'owners' => array_values(array_unique(array_map('intval', (array) ($plan['owners'] ?? [])))),
            'slack' => in_array($plan['slack'] ?? null, self::slackChoices($event), true) ? $plan['slack'] : 'off',
            'whatsapp' => (bool) ($plan['whatsapp'] ?? false),
        ]));
    }

    /** One plain sentence per moment, shown above the switches, so the owner reads what will happen instead of decoding checkboxes. */
    public function summary(string $event, array $plan, array $names, bool $reassign, array $ownerNames = []): string
    {
        $who = [];
        if ($plan['assignee']) {
            $who[] = $event === 'missed_first' && $reassign ? 'the new owner' : 'the assigned owner';
        }
        if ($plan['previous']) {
            $who[] = 'the previous owner';
        }
        if ($plan['manager']) {
            $who[] = 'the manager address';
        }
        foreach ($plan['users'] as $id) {
            if (isset($names[$id])) {
                $who[] = $names[$id];
            }
        }
        foreach ($plan['owners'] as $id) {
            if (isset($ownerNames[$id])) {
                $who[] = $ownerNames[$id];
            }
        }
        $parts = [];
        if ($who !== []) {
            $parts[] = 'An email goes to '.$this->join($who).'.';
        }
        if (! empty($plan['whatsapp'])) {
            $parts[] = 'Owners who allowed it also get it on WhatsApp.';
        }
        $also = $who === [] ? '' : 'also ';
        $parts[] = match ($plan['slack']) {
            'hot' => "Hot leads are {$also}posted to Slack.",
            'all' => ($event === 'arrived' ? 'Every new lead is ' : 'This is ').$also.'posted to Slack.',
            default => 'Slack is off.',
        };

        return $who === [] && $plan['slack'] === 'off' ? 'Nobody is alerted at this step.' : implode(' ', $parts);
    }

    private function join(array $items): string
    {
        return count($items) <= 1 ? (string) ($items[0] ?? '') : implode(', ', array_slice($items, 0, -1)).' and '.end($items);
    }
}
