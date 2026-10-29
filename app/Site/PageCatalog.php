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
        return [
            'features' => ['view' => 'site.pages.features', 'title' => 'Features', 'description' => 'Scoring, routing, a first-response clock, CRM sync and an audit trail, with every decision explained. See what Routewise does and what it does not.', 'nav' => 1, 'priority' => '0.8'],
            'solutions' => ['view' => 'site.pages.solutions', 'title' => 'Solutions', 'description' => 'How agencies, real-estate teams, software sales teams and service businesses use Routewise to answer new leads faster.', 'nav' => 2, 'priority' => '0.7'],
            'integrations' => ['view' => 'site.pages.integrations', 'title' => 'Integrations', 'description' => 'Signed webhooks, n8n, HubSpot, Pipedrive, Zoho and WhatsApp, each marked honestly as available, built or planned.', 'nav' => 3, 'priority' => '0.7'],
            'pricing' => ['view' => 'site.pages.pricing', 'title' => 'Pricing', 'description' => 'A free 14-day trial with no card. Paid plans are not open yet, and we say so instead of inventing prices.', 'nav' => 4, 'priority' => '0.8'],
            'security' => ['view' => 'site.pages.security', 'title' => 'Security', 'description' => 'How Routewise separates customers, signs webhooks, stores secrets and records changes, and what is not done yet.', 'nav' => 5, 'priority' => '0.7'],
            'about' => ['view' => 'site.pages.about', 'title' => 'About', 'description' => 'Why Routewise exists, the principles it is built on, and what it deliberately does not claim.', 'nav' => null, 'priority' => '0.4'],
            'terms' => ['view' => 'site.pages.terms', 'title' => 'Terms of service (draft)', 'description' => 'Draft terms of service for the Routewise trial. Not yet reviewed by a lawyer.', 'nav' => null, 'priority' => '0.2'],
            'privacy' => ['view' => 'site.pages.privacy', 'title' => 'Privacy policy (draft)', 'description' => 'Draft privacy policy: what Routewise collects, why, and how to ask for your data. Not yet reviewed by a lawyer.', 'nav' => null, 'priority' => '0.2'],
            'cookies' => ['view' => 'site.pages.cookies', 'title' => 'Cookies', 'description' => 'Routewise sets only the cookies it needs to keep you signed in and safe. No advertising or tracking cookies.', 'nav' => null, 'priority' => '0.2'],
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
