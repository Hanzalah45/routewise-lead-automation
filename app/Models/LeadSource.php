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
        return ['active' => 'boolean', 'form_enabled' => 'boolean', 'last_used_at' => 'datetime', 'last_failed_at' => 'datetime'];
    }

    /** Website hosts the public form may be posted from (one per line in the settings), lower case, without "www.". Empty means any website. */
    public function allowedHosts(): array
    {
        return collect(preg_split('/[\r\n,]+/', (string) $this->allowed_origins) ?: [])
            ->map(fn ($line) => $this->hostOf(trim($line)))->filter()->unique()->values()->all();
    }

    /** True when the form may be posted from the page that sent this request. A request with no Origin and no Referer only passes when no list is set. */
    public function originAllowed(?string $origin, ?string $referer): bool
    {
        $allowed = $this->allowedHosts();
        if ($allowed === []) {
            return true;
        }
        $host = $this->hostOf((string) ($origin ?: $referer));

        return $host !== null && in_array($host, $allowed, true);
    }

    private function hostOf(string $url): ?string
    {
        if ($url === '') {
            return null;
        }
        $host = parse_url(str_contains($url, '://') ? $url : 'https://'.$url, PHP_URL_HOST);

        return $host ? preg_replace('/^www\./', '', mb_strtolower($host)) : null;
    }

    /** The key Google Ads sends with every lead so we know it is Google. Made from this source's secret, so rotating the secret changes it and the secret itself is never shared. */
    public function googleKey(): string
    {
        return substr(hash_hmac('sha256', 'google-ads|'.$this->slug, $this->secret()), 0, 40);
    }

    /** The address Google Ads sends leads to. */
    public function googleUrl(): string
    {
        return url('/api/v1/google-ads/'.$this->slug);
    }

    public function metaToken(): ?string
    {
        return $this->meta_token ? Crypt::decryptString($this->meta_token) : null;
    }

    public function setMetaToken(?string $plain): void
    {
        $this->meta_token = $plain ? Crypt::encryptString($plain) : null;
    }

    /** The public address a website form posts to. */
    public function formUrl(): string
    {
        return url('/api/v1/forms/'.$this->slug);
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

    /** This workspace's hidden source for people who picked a time on the public booking page. Same rules as the manual source. */
    public static function booking(): self
    {
        return static::hidden('booking', 'Booking page');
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
