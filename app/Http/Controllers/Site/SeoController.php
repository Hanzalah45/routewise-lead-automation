<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\PageCatalog;
use Illuminate\Http\Response;

class SeoController extends Controller
{
    public function sitemap(): Response
    {
        $paths = collect([['/', '1.0']])
            ->merge(collect(PageCatalog::all())->map(fn ($p, $slug) => ["/{$slug}", $p['priority']])->values())
            ->merge([['/contact', '0.6'], ['/resources', '0.6']])
            ->merge(collect(config('site.resources'))->map(fn ($a) => ["/resources/{$a['slug']}", '0.5']));

        return response()->view('site.sitemap', ['paths' => $paths])->header('Content-Type', 'application/xml');
    }

    /** The public site is indexable; the signed-in app and the API are not. */
    public function robots(): Response
    {
        $lines = ['User-agent: *'];
        foreach (['/dashboard', '/leads', '/owners', '/scoring', '/sources', '/team', '/workspace', '/audit-log', '/api/', '/login', '/register', '/onboarding'] as $path) {
            $lines[] = "Disallow: {$path}";
        }
        $lines[] = 'Sitemap: '.url('/sitemap.xml');

        return response(implode("\n", $lines)."\n", 200, ['Content-Type' => 'text/plain']);
    }
}
