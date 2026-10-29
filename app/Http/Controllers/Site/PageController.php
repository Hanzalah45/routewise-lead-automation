<?php

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Site\PageCatalog;
use Illuminate\View\View;

class PageController extends Controller
{
    public function show(string $page): View
    {
        $meta = PageCatalog::find($page);
        abort_unless($meta, 404);

        return view($meta['view'], ['meta' => $meta, 'slug' => $page]);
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
