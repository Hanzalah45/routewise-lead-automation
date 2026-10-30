<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Deal extends Model
{
    use BelongsToWorkspace, HasPublicUuid, \App\Models\Concerns\VisibleByOwner;

    public const CURRENCIES = ['USD', 'EUR', 'GBP', 'AED', 'PKR', 'INR', 'CAD', 'AUD'];

    protected $guarded = ['id', 'uuid', 'workspace_id'];

    protected function casts(): array
    {
        return ['expected_close_on' => 'date', 'closed_at' => 'datetime', 'amount_cents' => 'integer', 'amount_set_at' => 'datetime'];
    }

    public function pipeline(): BelongsTo
    {
        return $this->belongsTo(Pipeline::class);
    }

    public function stage(): BelongsTo
    {
        return $this->belongsTo(PipelineStage::class, 'stage_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Owner::class);
    }

    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class)->latest('id');
    }

    public function amountChanges(): HasMany
    {
        return $this->hasMany(DealAmountChange::class)->latest('id');
    }

    /** "Not set", "Estimated" or "Confirmed". An amount with no recorded status counts as estimated, never as confirmed. */
    public function amountLabel(): string
    {
        return $this->amount_cents === null ? 'Not set' : ($this->amount_status === 'confirmed' ? 'Confirmed' : 'Estimated');
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }
}
