<?php

namespace App\Models;

use App\Models\Concerns\BelongsToWorkspace;
use App\Models\Concerns\HasPublicUuid;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

/** A tool outside Routewise (HubSpot, Pipedrive, a web address) that receives a copy of every lead once it is saved. Credentials are encrypted and never shown again. */
class Connector extends Model
{
    use BelongsToWorkspace, HasPublicUuid;

    public const KINDS = ['hubspot' => 'HubSpot', 'pipedrive' => 'Pipedrive', 'webhook' => 'Web address (Zapier, Make, Google Sheet)'];
    public const MAX_PER_WORKSPACE = 5;

    protected $guarded = ['id', 'uuid', 'workspace_id'];

    protected $hidden = ['credentials'];

    protected function casts(): array
    {
        return ['active' => 'boolean', 'last_ok_at' => 'datetime', 'last_error_at' => 'datetime'];
    }

    public function deliveries(): HasMany
    {
        return $this->hasMany(ConnectorDelivery::class);
    }

    /** @return array<string,string> */
    public function secrets(): array
    {
        try {
            return (array) json_decode(Crypt::decryptString((string) $this->credentials), true);
        } catch (DecryptException) {
            return [];
        }
    }

    /** @param array<string,string> $secrets */
    public function setSecrets(array $secrets): void
    {
        $this->credentials = Crypt::encryptString(json_encode($secrets));
    }

    public function label(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}
