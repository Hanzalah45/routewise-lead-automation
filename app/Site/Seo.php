<?php

namespace App\Site;

use Illuminate\Http\Request;

/**
 * Search-engine facts in one place: the canonical host, whether this deployment may be indexed at all, and which URLs are public.
 * Only the marketing site is public. Everything else (the signed-in app, account pages, invitation links, the API) is private and is
 * served with a noindex header, whatever robots.txt says, because robots.txt only asks crawlers not to look: it is not protection.
 */
final class Seo
{
    /** The site's own address, so a duplicate host (a platform's default domain next to the real one) never becomes the canonical. */
    public static function baseUrl(): string
    {
        return rtrim((string) config('app.url'), '/');
    }

    /** The canonical URL of the current page: the configured host, the path, no query string and no trailing slash. */
    public static function canonical(Request $request): string
    {
        $path = trim($request->path(), '/');

        return self::baseUrl().($path === '' || $path === '/' ? '' : '/'.$path);
    }

    /** Production may be indexed; staging, local and test deployments never are. SITE_INDEXABLE can force either way. */
    public static function indexable(): bool
    {
        $setting = config('site.indexable');

        return $setting === null ? app()->isProduction() : (bool) $setting;
    }

    /** True for the marketing pages, the sitemap and robots.txt: the only responses that may be indexed. */
    public static function isPublicRoute(Request $request): bool
    {
        $name = (string) $request->route()?->getName();

        return str_starts_with($name, 'site.') && ! in_array($name, ['site.contact.send', 'site.sitemap', 'site.robots'], true);
    }

    /** @return list<array{name:string,url:string}> the trail from Home to the current page; empty on Home */
    public static function breadcrumbs(Request $request): array
    {
        $name = (string) $request->route()?->getName();
        $home = ['name' => 'Home', 'url' => self::baseUrl().'/'];
        $trail = fn (string $label, string $routeName, array $params = []) => ['name' => $label, 'url' => self::baseUrl().route($routeName, $params, false)];

        return match (true) {
            $name === 'site.home' || $name === '' => [],
            $name === 'site.article' => [$home, $trail('Resources', 'site.resources'), ['name' => (string) (collect(config('site.resources'))->firstWhere('slug', $request->route('slug'))['title'] ?? 'Guide'), 'url' => self::canonical($request)]],
            $name === 'site.resources' => [$home, ['name' => 'Resources', 'url' => self::canonical($request)]],
            $name === 'site.contact' => [$home, ['name' => 'Contact', 'url' => self::canonical($request)]],
            str_starts_with($name, 'site.') && ($page = PageCatalog::find(substr($name, 5))) => [$home, ['name' => $page['title'], 'url' => self::canonical($request)]],
            default => [],
        };
    }
}
