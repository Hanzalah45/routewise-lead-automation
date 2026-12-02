<?php

namespace Tests\Feature;

use App\Docs\Guides;
use App\Docs\Reference;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The written API documentation: every page opens, its links lead somewhere, and it never promises an endpoint that is not there. */
class DocsTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_guide_opens_with_its_markdown_and_its_internal_links_work(): void
    {
        $this->get('/docs')->assertOk()->assertSee('Introduction');
        foreach (Guides::slugs() as $slug) {
            $this->assertFileExists(resource_path("docs/{$slug}.md"));
            $page = $this->get("/docs/{$slug}")->assertOk()->getContent();
            $this->assertStringNotContainsString('{{base}}', $page);
            $this->assertStringNotContainsString('{{site}}', $page);
            $this->get("/docs/{$slug}.md")->assertOk()->assertHeader('Content-Type', 'text/markdown; charset=UTF-8');

            preg_match_all('~\]\(\{\{site\}\}(/[a-z0-9/\-]+)\)~', file_get_contents(resource_path("docs/{$slug}.md")), $links);
            foreach ($links[1] as $path) {
                $this->get($path)->assertOk();
            }
        }
        $this->get('/docs/nothing-here')->assertNotFound();
        $this->get('/docs/reference/nothing-here')->assertNotFound();
    }

    public function test_every_endpoint_a_guide_names_exists(): void
    {
        $known = [];
        foreach (Route::getRoutes() as $route) {
            if (str_starts_with($route->uri(), 'api/v1/')) {
                $path = preg_replace('/\{[^}]+\}/', '{}', substr($route->uri(), strlen('api/v1')));
                foreach ($route->methods() as $method) {
                    $known[$method.' '.$path] = true;
                }
            }
        }
        $checked = 0;
        foreach (Guides::slugs() as $slug) {
            $text = file_get_contents(resource_path("docs/{$slug}.md"));
            preg_match_all('~\b(GET|POST|PUT|PATCH|DELETE) (/[a-zA-Z0-9_{}/\-]+)~', $text, $named, PREG_SET_ORDER);
            foreach ($named as [, $method, $path]) {
                $path = preg_replace(['/\{[^}]+\}/', '/[A-Z]+_ID/'], '{}', rtrim($path, '/'));
                $this->assertArrayHasKey($method.' '.$path, $known, "{$slug}.md names {$method} {$path}");
                $checked++;
            }
        }
        $this->assertGreaterThan(15, $checked);
    }

    public function test_the_reference_lists_every_public_endpoint_with_its_real_rules(): void
    {
        $reference = new Reference('http://localhost', false);
        $count = 0;
        foreach (array_keys($reference->groups()) as $slug) {
            $group = $reference->group($slug);
            $count += count($group['operations']);
            $this->get("/docs/reference/{$slug}")->assertOk()->assertSee($group['operations'][0]['summary']);
        }
        $public = count(array_filter(iterator_to_array(Route::getRoutes()), fn ($r) => str_starts_with((string) $r->getName(), 'api.') && ! str_starts_with((string) $r->getName(), 'api.admin.')));
        $this->assertSame($public, $count);

        $email = collect($reference->group('leads')['operations'])->firstWhere('path', '/leads/{lead}/email');
        $this->assertSame(20, $email['limit']);
        $this->assertSame('Read and change token', $email['token']);
        $this->assertStringContainsString('/leads/LEAD_ID/email', $email['examples']['cURL']);
    }

    public function test_the_operators_endpoints_are_shown_only_to_a_super_admin(): void
    {
        $this->get('/docs/reference')->assertOk()->assertDontSee('Super admin');
        $this->get('/docs/reference/super-admin')->assertNotFound();
        $this->assertStringNotContainsString('/admin/', $this->get('/docs/search.json')->assertOk()->getContent());

        $boss = User::factory()->create();
        $boss->forceFill(['is_platform_admin' => true])->save();
        $this->actingAs($boss)->get('/docs/reference/super-admin')->assertOk()->assertSee('/admin/overview');
    }
}
