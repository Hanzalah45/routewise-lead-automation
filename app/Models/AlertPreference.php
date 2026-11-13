<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One person's own settings for the courtesy emails in one workspace. Missing row = everything on, no quiet hours. */
class AlertPreference extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    /** Notification kinds a person may switch off or have held back at night, and the setting that controls each. Anything else is urgent. */
    public const KINDS = ['arrived' => 'email_arrived', 'mention' => 'email_mentions', 'nudge' => 'email_nudges'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['email_arrived' => 'boolean', 'email_mentions' => 'boolean', 'email_nudges' => 'boolean'];
    }

    public static function forUser(User $user): self
    {
        return static::where('user_id', $user->id)->first() ?? new static(['user_id' => $user->id, 'email_arrived' => true, 'email_mentions' => true, 'email_nudges' => true]);
    }

    public function hasQuietHours(): bool
    {
        return filled($this->quiet_from) && filled($this->quiet_to) && $this->quiet_from !== $this->quiet_to;
    }

    /** Whether the given local time ("H:i") falls inside the quiet window, which may run past midnight. */
    public function isQuietAt(string $hhmm): bool
    {
        if (! $this->hasQuietHours()) {
            return false;
        }
        [$from, $to] = [$this->quiet_from, $this->quiet_to];

        return $from < $to ? ($hhmm >= $from && $hhmm < $to) : ($hhmm >= $from || $hhmm < $to);
    }
}
