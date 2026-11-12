<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Owner extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'away_until' => 'datetime', 'whatsapp_consent_at' => 'datetime', 'whatsapp_opted_out_at' => 'datetime'];
    }

    /** Has a number, was allowed to be messaged, and has not written STOP. Without all three, no WhatsApp alert is ever sent. */
    public function canGetWhatsAppAlerts(): bool
    {
        return filled($this->whatsapp_e164) && $this->whatsapp_consent_at !== null && $this->whatsapp_opted_out_at === null;
    }

    /** On leave right now: gets no new leads until the moment passes. A paused person (active = false) is a different, permanent switch. */
    public function isAway(?\Illuminate\Support\Carbon $at = null): bool
    {
        return $this->away_until !== null && $this->away_until->greaterThan($at ?? now());
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    public function team()
    {
        return $this->belongsTo(Team::class);
    }

    /** @return list<string> */
    public function regionList(): array
    {
        return $this->listOf($this->regions, true);
    }

    /** @return list<string> */
    public function segmentList(): array
    {
        return $this->listOf($this->segments, false);
    }

    private function listOf(?string $value, bool $upper): array
    {
        $items = array_filter(array_map('trim', explode(',', (string) $value)));

        return array_values(array_map(fn ($i) => $upper ? strtoupper($i) : strtolower($i), $items));
    }

    public function initials(): string
    {
        return collect(preg_split('/\s+/', trim($this->name)))->take(2)->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)))->implode('');
    }
}
