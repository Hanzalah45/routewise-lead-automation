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
        return static::hidden('manual', 'Manual');
    }

    /** This workspace's hidden source for leads that came from an uploaded file. Same rules as the manual source. */
    public static function import(): self
    {
        return static::hidden('import', 'Import');
    }

    private static function hidden(string $kind, string $name): self
    {
        $source = static::where('kind', $kind)->first();
        if ($source) {
            return $source;
        }

        $source = new static(['name' => $name, 'slug' => $kind.'-'.Str::lower(Str::random(10)), 'kind' => $kind, 'active' => false]);
        $source->setSecret(static::generateSecret());
        $source->save();

        return $source;
    }

    public function isManual(): bool
    {
        return $this->kind === 'manual';
    }

    /** A real endpoint that outside tools post to, as opposed to the hidden Manual and Import sources. */
    public function isWebhook(): bool
    {
        return ($this->kind ?? 'webhook') === 'webhook';   // a source built in memory has no kind loaded yet; the column's default is webhook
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
