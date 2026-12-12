<?php

namespace App\Site;

/**
 * The public pages: slug, view and search-engine text in one place, so navigation, sitemap and meta tags can never disagree.
 * Each entry: view, title (shown in the tab and results), description (about 150 characters), nav (header position or null).
 */
final class PageCatalog
{
    /** @return array<string,array{view:string,title:string,description:string,nav:?int,priority:string}> */
    public static function all(): array
    {
        return array_map(fn (array $p) => ['title' => __($p['title']), 'description' => __($p['description'])] + $p, self::raw());
    }

    /** @return array<string,array> the entries in English */
    public static function raw(): array
    {
        return [
            'platform' => ['view' => 'site.pages.platform', 'title' => 'Platform', 'description' => 'How HizFlow receives, scores, routes and times every enquiry, shown on the real product, with what exists today kept apart from what does not.', 'nav' => 1, 'priority' => '0.9'],
            'solutions' => ['view' => 'site.pages.solutions', 'title' => 'Solutions', 'description' => 'Who does what in HizFlow: the person who replies, the manager and the person setting it up, and when it is and is not a fit today.', 'nav' => 2, 'priority' => '0.7'],
            'integrations' => ['view' => 'site.pages.integrations', 'title' => 'Integrations', 'description' => 'Signed webhooks, n8n, the built-in HizFlow CRM and WhatsApp, each marked honestly as available, built or planned.', 'nav' => 3, 'priority' => '0.7'],
            'pricing' => ['view' => 'site.pages.pricing', 'title' => 'Pricing', 'description' => 'A free 14-day trial with no card. Paid plans are not open yet, and we say so instead of inventing prices.', 'nav' => 4, 'priority' => '0.8'],
            'security' => ['view' => 'site.pages.security', 'title' => 'Security', 'description' => 'How HizFlow separates customers, signs webhooks, stores secrets and records changes, and what is not done yet.', 'nav' => 5, 'priority' => '0.7'],
            'availability' => ['view' => 'site.pages.availability', 'title' => 'Product availability', 'description' => 'What HizFlow does today, what is built but not yet proven on a live account, and what is only planned. Each item is named, not summarised.', 'nav' => null, 'priority' => '0.6'],
            'about' => ['view' => 'site.pages.about', 'title' => 'About', 'description' => 'Why HizFlow exists, the principles it is built on, and what it deliberately does not claim.', 'nav' => null, 'priority' => '0.4'],
            'terms' => ['view' => 'site.pages.terms', 'title' => 'Terms of service (draft)', 'description' => 'Draft terms of service for '.config('app.name').': what it does and does not do, your data, payment and liability. Not yet reviewed by a lawyer.', 'nav' => null, 'priority' => '0.2'],
            'privacy' => ['view' => 'site.pages.privacy', 'title' => 'Privacy policy (draft)', 'description' => 'Draft privacy policy: what '.config('app.name').' collects, why, and how to ask for your data. Not yet reviewed by a lawyer.', 'nav' => null, 'priority' => '0.2'],
            'dpa' => ['view' => 'site.pages.dpa', 'title' => 'Data processing terms (draft)', 'description' => 'Draft data processing terms for '.config('app.name').': what the service does with the personal data of a business\'s own customers, and what it promises. Not yet reviewed by a lawyer.', 'nav' => null, 'priority' => '0.2'],
            'subprocessors' => ['view' => 'site.pages.subprocessors', 'title' => 'Sub-processors', 'description' => 'The companies '.config('app.name').' uses to run the service, what each does with customers\' data, and where. Changes are announced 30 days ahead.', 'nav' => null, 'priority' => '0.2'],
            'cookies' => ['view' => 'site.pages.cookies', 'title' => 'Cookies', 'description' => 'HizFlow sets only the cookies it needs to keep you signed in and safe. No advertising or tracking cookies.', 'nav' => null, 'priority' => '0.2'],
        ];
    }

    public static function find(string $slug): ?array
    {
        return self::all()[$slug] ?? null;
    }

    /** @return array<string,array> pages that appear in the header, in order */
    public static function nav(): array
    {
        $pages = array_filter(self::all(), fn ($p) => $p['nav'] !== null);
        uasort($pages, fn ($a, $b) => $a['nav'] <=> $b['nav']);

        return $pages;
    }
}
