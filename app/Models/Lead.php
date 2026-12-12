<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    protected $guarded = [];

    public const TEMPERATURES = ['hot', 'warm', 'cold'];

    /** Why a lead is closed, in the words a person picks. A closed lead stops its reply clock, its reminders and the "no next step" lists. */
    public const CLOSE_REASONS = [
        'customer' => 'Became a customer',
        'not_interested' => 'Not interested',
        'no_reply' => 'Tried several times, no reply',
        'bought_elsewhere' => 'Went to someone else',
        'wrong_contact' => 'Wrong number or not a real enquiry',
        'other' => 'Another reason',
    ];

    /** Set by a privacy request, never picked by a person: the lead is closed because the person asked for their data to be erased. */
    public const ERASED_REASON = 'erased';

    public static function closeLabel(?string $reason): string
    {
        return $reason === self::ERASED_REASON ? 'Personal data erased on request' : (self::CLOSE_REASONS[$reason] ?? 'closed');
    }

    public function isClosed(): bool
    {
        return $this->closed_at !== null;
    }

    /** What people should see as the lead's temperature: the person's choice if there is one, otherwise the calculated tier. */
    /** Only the leads the signed-in person may read (everything for owners, admins, managers and viewers). See RecordVisibility. */
    public function scopeVisible(\Illuminate\Database\Eloquent\Builder $query): \Illuminate\Database\Eloquent\Builder
    {
        return app(\App\Support\RecordVisibility::class)->apply($query);
    }

    /** A lead that a person may not read answers 404, exactly like a lead that does not exist. */
    public function resolveRouteBinding($value, $field = null)
    {
        return $this->newQuery()->visible()->where($field ?? $this->getRouteKeyName(), $value)->first();
    }
    public function followUps(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(FollowUp::class);
    }

    public function temperatureForDisplay(): string
    {
        return $this->temperature ?? $this->tier;
    }

    public const STATUS_RECEIVED = 'received';
    public const STATUS_HELD = 'held';             // no consent: stored, never sent anywhere
    public const STATUS_DUPLICATE = 'duplicate';
    public const STATUS_SPAM = 'spam';
    public const STATUS_ROUTED = 'routed';         // owner chosen, CRM sync pending
    public const STATUS_SYNCED = 'synced';
    public const STATUS_RETRYING = 'retrying';     // a sync failed, next attempt scheduled
    public const STATUS_DEAD = 'dead';             // retries exhausted or permanent CRM error: needs a person

    public const STATUSES = [
        self::STATUS_RECEIVED, self::STATUS_HELD, self::STATUS_DUPLICATE, self::STATUS_SPAM,
        self::STATUS_ROUTED, self::STATUS_SYNCED, self::STATUS_RETRYING, self::STATUS_DEAD,
    ];

    protected static function booted(): void
    {
        // Proof of consent: a lead that arrives with a yes or no, or whose answer changes, is written to the consent log.
        static::created(fn (self $lead) => app(\App\Services\Privacy\ConsentLedger::class)->fromLead($lead));
        static::updated(function (self $lead) {
            if ($lead->wasChanged('consent')) {
                app(\App\Services\Privacy\ConsentLedger::class)->fromLead($lead, 'edited');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'raw_payload' => 'array',
            'attribution' => 'array',
            'custom' => 'array',
            'closed_at' => 'datetime',
            'erased_at' => 'datetime',
            'review_requested_at' => 'datetime',
            'score_breakdown' => 'array',
            'consent' => 'boolean',
            'is_free_email' => 'boolean',
            'next_retry_at' => 'datetime',
            'routed_at' => 'datetime',
            'temperature_set_at' => 'datetime',
            'synced_at' => 'datetime',
            'received_at' => 'datetime',
            'ai' => 'array',
            'fast_track' => 'boolean',
            'qualified_at' => 'datetime',
            'handover_at' => 'datetime',
            'first_response_due_at' => 'datetime',
            'first_response_at' => 'datetime',
            'escalated_at' => 'datetime',
        ];
    }

    public function source()
    {
        return $this->belongsTo(LeadSource::class, 'lead_source_id');
    }

    public function owner()
    {
        return $this->belongsTo(Owner::class);
    }

    public function duplicateOf()
    {
        return $this->belongsTo(self::class, 'duplicate_of_id');
    }

    public function events()
    {
        return $this->hasMany(LeadEvent::class)->orderBy('id');
    }

    public function tags(): \Illuminate\Database\Eloquent\Relations\BelongsToMany
    {
        return $this->belongsToMany(Tag::class, 'lead_tag')->orderBy('tags.name');
    }

    public function attempts()
    {
        return $this->hasMany(CrmSyncAttempt::class)->orderBy('id');
    }

    public function messages()
    {
        return $this->hasMany(Message::class)->orderBy('id');
    }

    public function fullName(): string
    {
        $name = trim(($this->first_name ?? '').' '.($this->last_name ?? ''));

        return $name !== '' ? $name : ($this->email ?? 'Unknown lead');
    }

    /** $message is plain English text, or a Say that is stored as English and shown in each reader's language (see LeadEvent::text()). */
    public function record(string $type, string|\App\Support\Say $message, array $meta = []): LeadEvent
    {
        if ($message instanceof \App\Support\Say) {
            $meta['say'] = $message->toArray();
        }

        return $this->events()->create(['type' => $type, 'message' => (string) $message, 'meta' => $meta ?: null]);
    }

    /** True while the first-response clock is running and nobody has answered yet. */
    public function awaitingFirstResponse(): bool
    {
        // A closed lead is finished (or erased): nobody is waiting to reply to it.
        return $this->closed_at === null && $this->first_response_at === null && in_array($this->sla_status, ['pending', 'breached'], true);
    }

    /** Leads whose CRM sync can be retried by a person. */
    public function canRetry(): bool
    {
        return in_array($this->status, [self::STATUS_RETRYING, self::STATUS_DEAD, self::STATUS_ROUTED], true);
    }
}
