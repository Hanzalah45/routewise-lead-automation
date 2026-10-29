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
     * One policy for every deployment: nothing is blocked here. Pages that must stay out of search results (private pages, errors,
     * the API, and any non-production copy) say so themselves with a noindex header, and a crawler can only read that header if
     * robots.txt lets it fetch the page. Blocking and noindex together would hide the instruction. Access to private data is a
     * separate matter, enforced by authentication on the routes (see SeoTest), never by robots.txt. Only production announces a sitemap.
     */
    public function robots(): Response
    {
        $lines = ['User-agent: *', 'Allow: /'];
        if (Seo::indexable()) {
            $lines[] = 'Sitemap: '.Seo::baseUrl().'/sitemap.xml';
        }

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain']);
    }
}
