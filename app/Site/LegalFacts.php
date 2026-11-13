<?php

namespace App\Site;

use Illuminate\Support\HtmlString;

/**
 * The facts only the owner can supply (legal entity, address, hosting country, law). The legal pages show each one where it belongs; a fact that is
 * not set yet is shown highlighted as "to be confirmed", so nobody can mistake a draft for a finished text, and the banner lists what is still missing.
 */
class LegalFacts
{
    /** key => what the owner must provide */
    public const FIELDS = [
        'entity' => 'the legal name of the company that runs the service',
        'address' => 'its registered address',
        'email' => 'the email address for legal and privacy requests',
        'hosting' => 'the hosting company',
        'hosting_country' => 'the country where the data is stored',
        'mail_provider' => 'the company that sends the emails',
        'law' => 'the governing law and courts',
        'price' => 'the pilot price and billing terms',
        'refund' => 'the refund rule',
    ];

    public static function get(string $key): ?string
    {
        $v = config('site.legal.'.$key);

        return filled($v) ? trim((string) $v) : null;
    }

    /** The value (escaped), or a highlighted placeholder. */
    public static function html(string $key): HtmlString
    {
        $v = self::get($key);

        return new HtmlString($v !== null ? e($v) : '<mark class="legal-todo">[to be confirmed: '.e(self::FIELDS[$key] ?? $key).']</mark>');
    }

    /** @return list<string> what is still missing */
    public static function missing(): array
    {
        return array_values(array_map(fn ($k) => self::FIELDS[$k], array_filter(array_keys(self::FIELDS), fn ($k) => self::get($k) === null)));
    }

    /** True only when the owner has marked the texts final AND every fact is filled in. */
    public static function final(): bool
    {
        return (bool) config('site.legal.final') && self::missing() === [];
    }
}
