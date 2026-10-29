<?php

namespace App\Services\Crm\Native;

use App\Models\Company;

/** Finds the company a name or web domain refers to inside this workspace, or creates it, so one firm never appears twice. */
class ResolveCompany
{
    public function handle(?string $name, ?string $domain = null, ?int $ownerId = null): ?Company
    {
        $name = trim((string) $name);
        $domain = $domain ? strtolower(trim($domain)) : null;
        if ($name === '') {
            return null;
        }

        $company = ($domain ? Company::where('domain', $domain)->first() : null)
            ?? Company::whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        return $company ?? Company::create(['name' => $name, 'domain' => $domain, 'owner_id' => $ownerId]);
    }
}
