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
        if (mb_strlen($name) < 2) {   // a company needs a real name (the Company form asks for at least 2 characters too)
            return null;
        }

        $company = ($domain ? Company::where('domain', $domain)->first() : null)
            ?? Company::visible()->whereRaw('lower(name) = ?', [mb_strtolower($name)])->first();

        return $company ?? Company::create(['name' => $name, 'domain' => $domain, 'owner_id' => $ownerId]);
    }
}
