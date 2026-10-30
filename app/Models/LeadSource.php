<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

class LeadSource extends Model
{
    use \App\Models\Concerns\BelongsToWorkspace;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'last_used_at' => 'datetime'];
    }

    /** This workspace's hidden source for leads a person types in. It has no webhook (it is inactive), so nobody can post to it. */
    public static function manual(): self
    {
        $source = static::where('kind', 'manual')->first();
        if ($source) {
            return $source;
        }

        $source = new static(['name' => 'Manual', 'slug' => 'manual-'.Str::lower(Str::random(10)), 'kind' => 'manual', 'active' => false]);
        $source->setSecret(static::generateSecret());
        $source->save();

        return $source;
    }

    public function isManual(): bool
    {
        return $this->kind === 'manual';
    }

    public function leads()
    {
        return $this->hasMany(Lead::class);
    }

    /** The signing secret (decrypted). Never show it in full outside the one-time reveal. */
    public function secret(): string
    {
        return Crypt::decryptString($this->secret);
    }

    public function setSecret(string $plain): void
    {
        $this->secret = Crypt::encryptString($plain);
    }

    public static function generateSecret(): string
    {
        return 'whsec_'.Str::random(40);
    }

    public function maskedSecret(): string
    {
        return 'whsec_••••••••'.substr($this->secret(), -4);
    }
}
