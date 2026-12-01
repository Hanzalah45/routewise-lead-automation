<?php

namespace Tests\Feature;

use App\Site\PageCatalog;
use App\Site\Seo;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Search-engine behaviour: what may be indexed, canonical URLs, structured data, sitemap and robots, and that private pages stay private. */
class SeoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://www.routewise.example', 'site.indexable' => true]);
    }

    /** @return list<string> */
    private function publicPaths(): array
    {
        return array_merge(['/'], array_map(fn ($slug) => "/{$slug}", array_keys(PageCatalog::all())), ['/contact', '/resources'], array_map(fn ($a) => "/resources/{$a['slug']}", config('site.resources')));
    }

    private function raw(string $uri): \Illuminate\Testing\TestResponse
    {
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);

        return \Illuminate\Testing\TestResponse::fromBaseResponse($kernel->handle(\Illuminate\Http\Request::create($uri, 'GET')));
    }

    private function meta(string $html, string $pattern): ?string
    {
        return preg_match($pattern, $html, $m) ? html_entity_decode($m[1]) : null;
    }

    // ------------------------------------------------------------------ what may be indexed

    public function test_public_pages_of_an_indexable_deployment_carry_no_noindex_signal(): void
    {
        foreach ($this->publicPaths() as $path) {
            $response = $this->get($path)->assertOk()->assertHeaderMissing('X-Robots-Tag');
            $this->assertStringNotContainsString('name="robots"', $response->getContent(), "{$path} must not carry a robots meta tag");
        }
    }

    public function test_a_deployment_that_is_not_production_is_never_indexable(): void
    {
        config(['site.indexable' => null]);   // the default: only APP_ENV=production may be indexed (tests run as "testing")

        foreach ($this->publicPaths() as $path) {
            $response = $this->get($path)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $this->assertStringContainsString('<meta name="robots" content="noindex, nofollow">', $response->getContent(), $path);
        }
        $this->get('/sitemap.xml')->assertNotFound();
        $this->assertSame("User-agent: *\nAllow: /\n", $this->get('/robots.txt')->getContent(), 'A noindex page must stay fetchable, so robots.txt blocks nothing');
    }

    public function test_production_is_indexable_by_default_and_can_be_switched_off(): void
    {
        config(['site.indexable' => null]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertTrue(Seo::indexable());

        config(['site.indexable' => false]);
        $this->assertFalse(Seo::indexable());
    }

    public function test_private_pages_error_pages_and_form_posts_are_never_indexed_even_when_the_site_is_indexable(): void
    {
        foreach (['/login', '/register', '/forgot-password', '/dashboard', '/leads', '/contacts', '/team', '/billing', '/invitations/some-token', '/verify-email', '/no-such-page', '/api/v1/whatsapp/webhook'] as $path) {
            $this->get($path)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        }
        $this->post('/contact', [])->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/sitemap.xml')->assertHeader('X-Robots-Tag', 'noindex, nofollow');   // the sitemap is a file for crawlers, not a result
    }

    public function test_private_pages_are_protected_by_authentication_not_by_robots_txt(): void
    {
        foreach (['/dashboard', '/leads', '/contacts', '/deals', '/team', '/billing', '/audit-log', '/automations'] as $path) {
            $this->get($path)->assertRedirect(route('login'));   // a crawler or a stranger gets the sign-in page, never the data
        }
        $this->assertStringNotContainsString('/dashboard', $this->get('/robots.txt')->getContent(), 'Private paths are not advertised in robots.txt');
    }

    public function test_every_authenticated_route_refuses_a_guest_whatever_robots_says(): void
    {
        $checked = 0;
        foreach (\Illuminate\Support\Facades\Route::getRoutes() as $route) {
            $middleware = $route->gatherMiddleware();
            if (! in_array('GET', $route->methods(), true) || ! in_array('auth', $middleware, true)) {
                continue;
            }
            $uri = '/'.preg_replace('/\{[^}]+\}/', 'x', $route->uri());
            $response = $this->get($uri);
            $this->assertNotEquals(200, $response->getStatusCode(), "{$uri} answered a guest with the page");
            $this->assertContains($response->getStatusCode(), [301, 302, 401, 403, 404], $uri);
            if ($response->isRedirection()) {
                $this->assertStringContainsString('login', (string) $response->headers->get('Location'), "{$uri} must send a guest to sign in");
            }
            $checked++;
        }
        $this->assertGreaterThan(15, $checked, 'the route walk found too few authenticated routes to mean anything');
    }

    public function test_robots_txt_blocks_nothing_so_noindex_can_be_read_and_the_sitemap_lists_only_public_pages(): void
    {
        $this->assertStringNotContainsString('Disallow', $this->get('/robots.txt')->getContent());
        $this->get('/api/v1/whatsapp/webhook')->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        $sitemap = $this->get('/sitemap.xml')->getContent();
        preg_match_all('#<loc>([^<]+)</loc>#', $sitemap, $m);
        $allowed = array_map(fn ($p) => Seo::baseUrl().$p, $this->publicPaths());
        $this->assertEqualsCanonicalizing($allowed, $m[1], 'the sitemap must list exactly the public pages');
        foreach (['/login', '/register', '/dashboard', '/api', '/billing', '/invitations', '/forgot-password'] as $private) {
            $this->assertStringNotContainsString($private, $sitemap);
        }
    }

    // ------------------------------------------------------------------ canonical URLs

    public function test_canonical_uses_the_configured_host_and_ignores_query_strings(): void
    {
        $this->assertSame('https://www.routewise.example/contact', $this->meta($this->get('/contact?interest=demo&utm_source=x')->getContent(), '#<link rel="canonical" href="([^"]+)"#'));
        $this->assertSame('https://www.routewise.example/pricing', $this->meta($this->get('/pricing?ref=abc')->getContent(), '#<link rel="canonical" href="([^"]+)"#'));
        $this->assertSame('https://www.routewise.example', $this->meta($this->get('/')->getContent(), '#<link rel="canonical" href="([^"]+)"#'));
    }

    public function test_a_trailing_slash_gets_one_permanent_redirect_with_no_chain(): void
    {
        // The test client trims slashes before sending, so these requests go straight to the kernel as a browser would send them.
        $this->raw('/pricing/')->assertStatus(301)->assertRedirect('/pricing');
        $this->raw('/resources/speed-to-lead/')->assertStatus(301)->assertRedirect('/resources/speed-to-lead');
        $this->raw('/contact/?interest=demo')->assertStatus(301)->assertRedirect('/contact?interest=demo');
        $this->get('/pricing')->assertOk();   // the target itself does not redirect again
        $this->get('/features')->assertStatus(301)->assertRedirect('/platform');
    }

    // ------------------------------------------------------------------ metadata

    public function test_titles_and_descriptions_have_sensible_lengths_and_are_unique(): void
    {
        $titles = [];
        $descriptions = [];
        foreach ($this->publicPaths() as $path) {
            $html = $this->get($path)->getContent();
            $title = $this->meta($html, '#<title>(.*?)</title>#');
            $description = $this->meta($html, '#<meta name="description" content="([^"]*)"#');

            $this->assertLessThanOrEqual(65, mb_strlen($title), "{$path} title too long: {$title}");
            $this->assertGreaterThanOrEqual(8, mb_strlen($title), "{$path} title too short");
            $this->assertGreaterThanOrEqual(70, mb_strlen($description), "{$path} description too short: {$description}");
            $this->assertLessThanOrEqual(175, mb_strlen($description), "{$path} description too long");
            $titles[] = $title;
            $descriptions[] = $description;
        }
        $this->assertCount(count($titles), array_unique($titles));
        $this->assertCount(count($descriptions), array_unique($descriptions));
    }

    public function test_every_page_has_complete_social_sharing_metadata(): void
    {
        foreach ($this->publicPaths() as $path) {
            $html = $this->get($path)->getContent();
            foreach (['og:title', 'og:description', 'og:url', 'og:image', 'og:image:width', 'og:image:height', 'og:image:alt', 'og:site_name', 'og:type'] as $property) {
                $this->assertNotNull($this->meta($html, '#<meta property="'.$property.'" content="([^"]+)"#'), "{$path} lacks {$property}");
            }
            foreach (['twitter:card', 'twitter:title', 'twitter:description', 'twitter:image'] as $name) {
                $this->assertNotNull($this->meta($html, '#<meta name="'.$name.'" content="([^"]+)"#'), "{$path} lacks {$name}");
            }
        }
        $this->assertSame('article', $this->meta($this->get('/resources/speed-to-lead')->getContent(), '#<meta property="og:type" content="([^"]+)"#'));
        $this->assertSame('website', $this->meta($this->get('/')->getContent(), '#<meta property="og:type" content="([^"]+)"#'));
        $this->assertFileExists(public_path('images/og-routewise.png'));
        $size = getimagesize(public_path('images/og-routewise.png'));
        $this->assertSame([1200, 630], [$size[0], $size[1]], 'The share image is the size the tags promise');
    }

    public function test_the_site_is_a_single_language_so_it_needs_no_hreflang(): void
    {
        $html = $this->get('/')->getContent();

        $this->assertStringContainsString('<html lang="en" dir="ltr">', $html);
        $this->assertStringNotContainsString('hreflang', $html);
    }

    // ------------------------------------------------------------------ structured data

    /** @return list<array<string,mixed>> */
    private function jsonLd(string $path): array
    {
        preg_match_all('#<script type="application/ld\+json">(.*?)</script>#s', $this->get($path)->getContent(), $m);

        return array_map(fn ($json) => json_decode($json, true, 512, JSON_THROW_ON_ERROR), $m[1]);
    }

    public function test_the_home_page_declares_the_software_the_organisation_and_the_website_without_claiming_ratings(): void
    {
        $blocks = $this->jsonLd('/');
        $types = collect($blocks)->flatMap(fn ($b) => isset($b['@graph']) ? array_column($b['@graph'], '@type') : [$b['@type']])->all();

        $this->assertEqualsCanonicalizing(['SoftwareApplication', 'Organization', 'WebSite'], $types);
        $this->assertStringNotContainsString('aggregateRating', json_encode($blocks));
        $this->assertStringNotContainsString('"offers"', json_encode($blocks), 'No price or offer is claimed');
        $this->assertStringNotContainsString('review', strtolower(json_encode($blocks)));
        $graph = collect($blocks)->firstWhere('@graph')['@graph'];
        $this->assertSame('https://www.routewise.example/', $graph[0]['url']);
        $this->assertSame('https://www.routewise.example/brand/routewise-logo.png', $graph[0]['logo']);
    }

    public function test_inner_pages_have_a_matching_visible_trail_and_breadcrumb_data(): void
    {
        $html = $this->get('/platform')->getContent();
        $crumbs = collect($this->jsonLd('/platform'))->firstWhere('@type', 'BreadcrumbList');

        $this->assertSame(['Home', 'Platform'], array_column($crumbs['itemListElement'], 'name'));
        $this->assertSame([1, 2], array_column($crumbs['itemListElement'], 'position'));
        $this->assertSame('https://www.routewise.example/platform', $crumbs['itemListElement'][1]['item']);
        $this->assertStringContainsString('aria-label="Breadcrumb"', $html);
        $this->assertStringContainsString('aria-current="page">Platform', $html);

        $article = collect($this->jsonLd('/resources/speed-to-lead'))->firstWhere('@type', 'BreadcrumbList');
        $this->assertSame(['Home', 'Resources', config('site.resources.0.title')], array_column($article['itemListElement'], 'name'));

        $this->assertNull(collect($this->jsonLd('/'))->firstWhere('@type', 'BreadcrumbList'), 'The home page has no trail');
        $this->assertStringNotContainsString('aria-label="Breadcrumb"', $this->get('/')->getContent());
    }

    public function test_articles_carry_real_dates_and_a_publisher(): void
    {
        foreach (config('site.resources') as $a) {
            $article = collect($this->jsonLd("/resources/{$a['slug']}"))->firstWhere('@type', 'Article');

            $this->assertSame($a['title'], $article['headline']);
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $article['datePublished']);
            $this->assertGreaterThanOrEqual($article['datePublished'], $article['dateModified']);
            $this->assertLessThanOrEqual(now()->toDateString(), $article['dateModified'], 'No date is in the future');
            $this->assertSame('https://www.routewise.example/resources/'.$a['slug'], $article['mainEntityOfPage']);
            $this->assertArrayHasKey('publisher', $article);
        }
    }

    // ------------------------------------------------------------------ sitemap and links

    public function test_the_sitemap_lists_each_canonical_page_once_and_every_url_answers_200_directly(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        preg_match_all('#<loc>([^<]+)</loc>#', $xml, $m);
        $urls = $m[1];

        $this->assertSame(count($urls), count(array_unique($urls)), 'No URL is listed twice');
        $this->assertCount(count($this->publicPaths()), $urls);
        foreach ($urls as $url) {
            $this->assertStringStartsWith('https://www.routewise.example', $url);
            $this->assertStringNotContainsString('?', $url);
            $this->assertStringNotContainsString('#', $url);
            $path = substr($url, strlen('https://www.routewise.example')) ?: '/';
            $this->get($path)->assertOk();   // 200 itself: no redirect, no error, no private page
        }
        foreach (['/dashboard', '/login', '/register', '/api', '/contact?'] as $private) {
            $this->assertStringNotContainsString($private, $xml);
        }
        preg_match_all('#<lastmod>([^<]+)</lastmod>#', $xml, $dates);
        $this->assertCount(count(config('site.resources')), $dates[1]);
        foreach ($dates[1] as $date) {
            $this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2}$/', $date);
        }
    }

    public function test_no_public_page_is_an_orphan_every_one_is_reachable_by_links_from_the_home_page(): void
    {
        $seen = ['/'];
        $queue = ['/'];
        while ($queue) {
            $path = array_shift($queue);
            preg_match_all('/<a [^>]*href="([^"#]+)/', $this->get($path)->getContent(), $links);
            foreach ($links[1] as $href) {
                $href = html_entity_decode($href);
                $target = parse_url($href, PHP_URL_PATH) ?: '/';
                if (str_starts_with($target, '/') && ! in_array($target, $seen, true) && in_array($target, $this->publicPaths(), true)) {
                    $seen[] = $target;
                    $queue[] = $target;
                }
            }
        }

        $this->assertEqualsCanonicalizing($this->publicPaths(), $seen, 'Unreachable public pages: '.implode(', ', array_diff($this->publicPaths(), $seen)));
    }

    public function test_every_article_links_to_a_product_page_and_the_site_never_uses_aggressive_exact_match_anchors(): void
    {
        foreach (config('site.resources') as $a) {
            $html = $this->get("/resources/{$a['slug']}")->getContent();
            $this->assertMatchesRegularExpression('#href="[^"]*/(platform|solutions|pricing)#', $html, "{$a['slug']} should lead on to a product page");
        }
        foreach ($this->publicPaths() as $path) {
            preg_match_all('#<a [^>]*>([^<]+)</a>#', $this->get($path)->getContent(), $m);
            foreach (array_count_values(array_map('trim', $m[1])) as $text => $count) {
                if (in_array(strtolower($text), ['lead routing software', 'crm software', 'best crm'], true)) {
                    $this->fail("{$path} repeats the keyword anchor \"{$text}\"");
                }
            }
        }
        $this->assertTrue(true);
    }

    public function test_page_content_is_in_the_html_without_javascript(): void
    {
        $html = $this->get('/platform')->getContent();

        $this->assertStringContainsString('One path for every enquiry', $html);
        $this->assertStringContainsString('<h1', $html);
        $this->assertMatchesRegularExpression('#<main id="main">.+</main>#s', $html);
    }
}
