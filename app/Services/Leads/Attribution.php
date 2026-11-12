<?php

namespace App\Services\Leads;

/** Where a lead came from beyond "which source": the ad, the campaign, the click and the page. Picks only known keys and keeps them short. */
class Attribution
{
    /** key => label shown on the lead page */
    public const FIELDS = [
        'utm_source' => 'Ad or site',
        'utm_medium' => 'Kind of traffic',
        'utm_campaign' => 'Campaign',
        'utm_term' => 'Search words',
        'utm_content' => 'Ad version',
        'gclid' => 'Google click id',
        'fbclid' => 'Facebook click id',
        'campaign_id' => 'Campaign id',
        'ad_id' => 'Ad id',
        'form_id' => 'Form id',
        'page_url' => 'Page the form was on',
        'referrer' => 'Came from',
    ];

    /**
     * @param  array<string,mixed>  $payload  a form post, a webhook body or an ad platform's data
     * @return array<string,string>|null
     */
    public static function from(array $payload): ?array
    {
        $found = [];
        $nested = is_array($payload['attribution'] ?? null) ? $payload['attribution'] : [];
        foreach (self::FIELDS as $key => $_) {
            $value = $nested[$key] ?? $payload[$key] ?? null;
            if (! is_scalar($value)) {
                continue;
            }
            $value = trim(preg_replace('/[\x00-\x1F\x7F\s]+/u', ' ', (string) $value));
            if ($value !== '') {
                $found[$key] = mb_substr($value, 0, 300);
            }
        }

        return $found === [] ? null : $found;
    }
}
