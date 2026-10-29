<?php

namespace App\Actions\Sources;

use App\Models\AuditLog;
use App\Models\LeadSource;
use App\Models\User;
use App\Services\Billing\Entitlements;
use Illuminate\Support\Str;

class CreateSource
{
    public function __construct(private readonly Entitlements $entitlements) {}

    /** @return array{0:LeadSource,1:string} the source and its signing secret, which is shown once */
    public function handle(string $name, User $actor): array
    {
        $this->entitlements->ensureCanAdd('sources');

        // The slug is the public address of the endpoint, so it is unique across all workspaces.
        $slug = Str::slug($name) ?: 'source';
        if (LeadSource::withoutGlobalScope('workspace')->where('slug', $slug)->exists()) {
            $slug .= '-'.Str::lower(Str::random(4));
        }

        $secret = LeadSource::generateSecret();
        $source = new LeadSource(['name' => $name, 'slug' => $slug, 'active' => true]);
        $source->setSecret($secret);
        $source->save();
        AuditLog::record('source.created', $actor, $source, ['slug' => $slug]);

        return [$source, $secret];
    }
}
