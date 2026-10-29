<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\PageCatalog;
use App\Site\Seo;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $paths = collect([['/', '1.0']])
            ->merge(collect(PageCatalog::all())->map(fn ($p, $slug) => ["/{$slug}", $p['priority']])->values())
            ->merge([['/contact', '0.6'], ['/resources', '0.6']])
            ->merge(collect(config('site.resources'))->map(fn ($a) => ["/resources/{$a['slug']}", '0.5']));

        abort_unless(Seo::indexable(), 404);   // a staging copy publishes no sitemap

        return response()->view('site.sitemap', ['paths' => $paths, 'base' => Seo::baseUrl(), 'modified' => collect(config('site.resources'))->pluck('modified', 'slug')])->header('Content-Type', 'application/xml');
    }

    /**
     * Production: everything may be crawled except the API. Private pages are not listed here on purpose: they answer with a noindex
     * header, and a crawler can only obey that if it is allowed to fetch the page. Elsewhere (staging, local): nothing is allowed.
     */
    public function robots(): Response
    {
        $lines = ['User-agent: *'];
        if (Seo::indexable()) {
            $lines[] = 'Disallow: /api/';
            $lines[] = 'Sitemap: '.Seo::baseUrl().'/sitemap.xml';
        } else {
            $lines[] = 'Disallow: /';
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain']);
    }
}
