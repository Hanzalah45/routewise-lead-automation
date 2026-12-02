<?php

namespace App\Http\Controllers;

use App\Docs\Guides;
use App\Docs\Reference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/** The public API documentation: written guides and a reference page per group. It holds no data and no secret. */
class DocsController extends Controller
{
    public function page(Request $request, string $page = 'introduction'): View
    {
        abort_unless(Guides::exists($page), 404);
        $markdown = Guides::markdown($page, $this->site($request));
        [$previous, $next] = Guides::neighbours($page);

        return view('docs.guide', Guides::meta($page) + Guides::render($markdown) + [
            'slug' => $page, 'markdown' => $markdown, 'previous' => $previous, 'next' => $next, 'tab' => 'docs',
        ]);
    }

    public function reference(Request $request): View
    {
        $groups = $this->builder($request)->groups();

        return view('docs.reference', ['groups' => $groups, 'refGroups' => $groups, 'tab' => 'api', 'slug' => '', 'base' => $this->site($request).'/api/v1']);
    }

    public function group(Request $request, string $group): View
    {
        $reference = $this->builder($request);
        $data = $reference->group($group);
        abort_unless($data !== null, 404);

        return view('docs.group', [
            'group' => $data, 'refGroups' => $reference->groups(), 'tab' => 'api', 'slug' => $group,
            'markdown' => $reference->markdown($data), 'base' => $this->site($request).'/api/v1',
        ]);
    }

    /** What the search box looks through: every guide with its headings, and every endpoint. */
    public function search(Request $request): JsonResponse
    {
        $items = [];
        $site = $this->site($request);
        foreach (Guides::slugs() as $slug) {
            $meta = Guides::meta($slug);
            $url = route('docs.page', $slug);
            $items[] = ['title' => $meta['title'], 'where' => $meta['group'], 'text' => $meta['summary'], 'url' => $url];
            foreach (Guides::render(Guides::markdown($slug, $site))['toc'] as $heading) {
                $items[] = ['title' => $heading['text'], 'where' => $meta['title'], 'text' => '', 'url' => $url.'#'.$heading['id']];
            }
        }
        foreach ($this->builder($request)->groups() as $group) {
            foreach ($group['operations'] as $o) {
                $items[] = ['title' => $o['summary'], 'where' => $group['name'], 'text' => $o['method'].' '.$o['path'], 'url' => route('docs.group', $group['slug']).'#'.$o['id']];
            }
        }

        return response()->json($items, 200, ['Cache-Control' => 'private, no-store'], JSON_UNESCAPED_SLASHES);
    }

    /** One page as plain Markdown, for people who hand it to a tool or an assistant. */
    public function markdown(Request $request, string $page): Response
    {
        abort_unless(Guides::exists($page), 404);

        return response(Guides::markdown($page, $this->site($request)), 200, ['Content-Type' => 'text/markdown; charset=UTF-8']);
    }

    private function builder(Request $request): Reference
    {
        return new Reference($this->site($request), (bool) $request->user()?->is_platform_admin);
    }

    private function site(Request $request): string
    {
        return rtrim($request->getSchemeAndHttpHost().$request->getBaseUrl(), '/');
    }
}
