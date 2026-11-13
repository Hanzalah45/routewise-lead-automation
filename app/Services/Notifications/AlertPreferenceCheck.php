<?php

namespace App\Services\Notifications;

use App\Models\AlertPreference;
use App\Models\OutboxMessage;
use App\Models\User;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceTime;

/**
 * Applies a person's own alert settings to one queued email, at the moment it would be sent.
 *
 * Only courtesy kinds are ever affected: a new lead assigned to you ("arrived"), a teammate telling you about a lead ("mention") and the daily no-next-step
 * reminder ("nudge"). A row with no kind is urgent: a missed deadline, a safety-net alert, a report, a test. Those are never held back or switched off,
 * because they are what stops a lead from being missed.
 */
class AlertPreferenceCheck
{
    public const SEND = 'send';
    public const MUTE = 'mute';
    public const WAIT = 'wait';

    /** @return array{0:string,1:?string}  [action, reason] */
    public function decide(OutboxMessage $row): array
    {
        $setting = AlertPreference::KINDS[(string) $row->kind] ?? null;
        if ($setting === null || $row->channel !== 'email') {
            return [self::SEND, null];
        }
        $person = $this->person((string) $row->recipient);
        if (! $person) {
            return [self::SEND, null];   // an owner without a login has no settings page
        }
        $prefs = AlertPreference::where('user_id', $person->id)->first();
        if (! $prefs) {
            return [self::SEND, null];
        }
        if (! $prefs->{$setting}) {
            return [self::MUTE, "{$person->name} switched this kind of email off in their alert settings."];
        }
        if ($prefs->isQuietAt($this->nowLocal())) {
            return [self::WAIT, null];   // stays queued; it goes out when the quiet hours end
        }

        return [self::SEND, null];
    }

    /** The workspace's current time of day, "H:i". */
    public function nowLocal(): string
    {
        return now()->setTimezone(app(WorkspaceTime::class)->zone())->format('H:i');
    }

    private function person(string $email): ?User
    {
        $workspace = app(CurrentWorkspace::class)->get();

        return $workspace && $email !== '' ? $workspace->users()->whereRaw('lower(users.email) = ?', [mb_strtolower($email)])->first() : null;
    }
}
