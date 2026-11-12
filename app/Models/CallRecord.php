<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A call reported by the phone provider. "connected" means the provider says the call was answered: it is NOT proof of a meaningful
 * conversation, so a connected call never counts as first contact by itself; a person decides that.
 */
class CallRecord extends Model
{
    use BelongsToWorkspace, HasPublicUuid;

    public const STATUSES = ['ringing' => 'Ringing', 'connected' => 'Connected', 'ended' => 'Ended', 'missed' => 'Missed', 'rejected' => 'Rejected', 'voicemail' => 'Voicemail'];

    /** What a person says happened on the call. Independent of whether the call counts as first contact. */
    public const OUTCOMES = ['spoke' => 'Spoke with them', 'no_answer' => 'No answer', 'voicemail_left' => 'Left a voicemail', 'wrong_number' => 'Wrong number', 'callback' => 'Asked for a callback', 'not_interested' => 'Not interested', 'meeting_booked' => 'Meeting agreed'];

    protected $guarded = ['id', 'uuid', 'workspace_id'];

    protected function casts(): array
    {
        return ['started_at' => 'datetime', 'answered_at' => 'datetime', 'ended_at' => 'datetime', 'logged_at' => 'datetime', 'reviewed_at' => 'datetime', 'has_recording' => 'boolean',
            'outcome_at' => 'datetime', 'transcript_at' => 'datetime', 'summary_at' => 'datetime', 'flags' => 'array', 'callback_scheduled' => 'boolean'];
    }

    public function scores(): HasMany
    {
        return $this->hasMany(CallScore::class);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** The person who pressed "Call here" in Routewise just before this call (a hint from Routewise, not from the phone system). */
    public function placedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'placed_by');
    }

    public function isFinal(): bool
    {
        return in_array($this->status, ['ended', 'missed', 'rejected', 'voicemail'], true);
    }

    /** Whether a person spoke to the lead: the provider says it was answered and there was talk time. Still only a hint, never proof. */
    public function wasAnswered(): bool
    {
        return $this->answered_at !== null || ($this->talk_seconds ?? 0) > 0;
    }

    /** The other party's number: the caller on a call that came in, the callee on a call that went out. */
    public function counterpartNumbers(): array
    {
        return match ($this->direction) {
            'inbound' => array_filter([$this->from_number]),
            'outbound' => array_filter([$this->to_number]),
            default => array_filter([$this->from_number, $this->to_number]),
        };
    }

    /** Calls of leads the signed-in person may read; unmatched calls only for managers, admins and owners. */
    public function scopeVisible($query)
    {
        $user = auth()->user();
        // Managers see every call, unless their role limits which leads they may read: then they see the calls of those leads only.
        if ($user && $user->rank() >= Workspace::ROLE_RANK['manager'] && ! app(\App\Support\RecordVisibility::class)->restricted($user)) {
            return $query;
        }

        return $query->whereNotNull('lead_id')->whereHas('lead', fn ($lead) => $lead->visible());
    }

    public function resolveRouteBinding($value, $field = null)
    {
        return $this->newQuery()->visible()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }
}
