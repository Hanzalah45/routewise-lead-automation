<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\PageCatalog;
use App\Site\LegalFacts;
use Illuminate\Http\Response;
use Illuminate\Support\Str;
use Illuminate\View\View;

class PageController extends Controller
{
    public function show(string $page): View
    {
        $meta = PageCatalog::find($page);
        abort_unless($meta, 404);

        return view($meta['view'], ['meta' => $meta, 'slug' => $page]);
    }

    /** The data processing terms as a standalone HTML file (print it to PDF, or attach it to a contract). Same text as the /dpa page. */
    public function downloadDpa(): Response
    {
        $meta = PageCatalog::find('dpa');
        $html = view($meta['view'], ['meta' => $meta, 'slug' => 'dpa'])->render();
        $start = strpos($html, 'class="wrap prose"');
        abort_if($start === false, 500);
        $start = (int) strpos($html, '>', $start) + 1;
        $body = substr($html, $start, (int) strpos($html, '</section>', $start) - $start);
        $body = preg_replace('#</div>\s*$#', '', trim($body));
        $draft = LegalFacts::final() ? '' : '<p><strong>Draft.</strong> '.e(__('Not yet reviewed by a lawyer.')).'</p>';
        $name = e(config('app.name'));
        $file = '<!doctype html><html lang="'.e(app()->getLocale()).'"><head><meta charset="utf-8"><title>'.$name.' - '.e(__('Data processing terms')).'</title>'
            .'<style>body{font:15px/1.55 system-ui,sans-serif;max-width:46rem;margin:2rem auto;padding:0 1rem;color:#111}h1{font-size:1.6rem}h2{font-size:1.1rem;margin-top:1.6rem}mark{background:#fff3b0}</style></head><body>'
            .$draft.$body.'<p><small>'.e(__('Version of')).' '.e(config('site.legal_updated')).'</small></p></body></html>';

        return response($file, 200, ['Content-Type' => 'text/html; charset=UTF-8', 'Content-Disposition' => 'attachment; filename="'.Str::slug(config('app.name')).'-data-processing-terms.html"', 'X-Robots-Tag' => 'noindex']);
    }

    public function resources(): View
    {
        return view('site.pages.resources', ['articles' => config('site.resources')]);
    }

    public function article(string $slug): View
    {
        $article = collect(config('site.resources'))->firstWhere('slug', $slug);
        abort_unless($article, 404);

        return view("site.resources.{$slug}", ['article' => $article]);
    }
}
