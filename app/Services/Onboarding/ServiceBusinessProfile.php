<?php

namespace App\Services\Onboarding;

use App\Models\ScoringRule;
use App\Models\Setting;

/**
 * Defaults for businesses whose customers are ordinary people (clinics, salons, home services, property): a patient or a homeowner writes from a personal
 * email address, has no job title and no company, and every one of them deserves a quick reply. The standard rules were written for sales to companies
 * and would rank such an enquiry low and give it hours to be answered, so for these businesses the company-sales rules start switched off and every
 * enquiry gets a short deadline. Everything stays visible and changeable under Scoring rules and Response time.
 */
class ServiceBusinessProfile
{
    public const TYPES = ['home_services', 'beauty', 'healthcare', 'real_estate', 'services'];

    /** Rules about companies, job titles and markets that mean nothing for a private customer. */
    private const SWITCH_OFF = ['corporate_email', 'senior_title', 'company_provided', 'priority_country', 'free_email'];

    /** Minutes to a first reply, by tier. Nobody who writes to a clinic or a plumber should wait hours. */
    private const MINUTES = ['hot' => 5, 'warm' => 15, 'cold' => 30];

    public static function appliesTo(?string $businessType): bool
    {
        return in_array((string) $businessType, self::TYPES, true);
    }

    /** Run inside the new workspace, after its standard scoring rules exist. */
    public function apply(): void
    {
        ScoringRule::whereIn('key', self::SWITCH_OFF)->update(['active' => false]);
        foreach (self::MINUTES as $tier => $minutes) {
            Setting::put("sla.minutes.{$tier}", (string) $minutes);
        }
    }
}
