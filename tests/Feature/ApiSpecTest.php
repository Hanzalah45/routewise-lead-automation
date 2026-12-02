<?php

namespace Tests\Feature;

use App\Http\Api\OpenApi\Spec;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/** The OpenAPI description and the routes must say the same thing, and the reference page must be served. */
class ApiSpecTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_api_route_is_described_and_nothing_else_is(): void
    {
        $routes = [];
        foreach (Route::getRoutes() as $route) {
            if (! str_starts_with((string) $route->getName(), 'api.')) {
                continue;
            }
            $path = preg_replace('/\{(\w+):\w+\}/', '{$1}', '/'.substr($route->uri(), strlen('api/v1/')));
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $routes[] = $method.' '.$path;
            }
        }
        $described = [];
        foreach (Spec::build('http://localhost')['paths'] as $path => $methods) {
            foreach (array_keys($methods) as $method) {
                $described[] = strtoupper($method).' '.$path;
            }
        }
        sort($routes);
        sort($described);

        $this->assertNotEmpty($routes);
        $this->assertSame([], array_values(array_diff($routes, $described)), 'Routes missing from app/Http/Api/OpenApi/parts');
        $this->assertSame([], array_values(array_diff($described, $routes)), 'Described but there is no such route');
    }

    public function test_every_schema_that_is_referred_to_exists_and_no_two_parts_share_a_name(): void
    {
        $spec = Spec::build('http://localhost');
        $json = json_encode($spec, JSON_UNESCAPED_SLASHES);
        preg_match_all('~#/components/schemas/(\w+)~', $json, $m);
        foreach (array_unique($m[1]) as $name) {
            $this->assertArrayHasKey($name, $spec['components']['schemas'], "Schema {$name} is referred to but not defined");
        }

        $seen = [];
        foreach (glob(app_path('Http/Api/OpenApi/parts/*.php')) as $file) {
            foreach (array_keys((require $file)['schemas'] ?? []) as $name) {
                $this->assertArrayNotHasKey($name, $seen, "Schema {$name} is defined twice");
                $seen[$name] = $file;
            }
        }
    }

    public function test_the_reference_is_public_and_holds_no_secret(): void
    {
        $this->get('/api/docs')->assertOk()->assertSee('id="swagger"', false);
        $spec = $this->getJson('/api/openapi.json')->assertOk()->assertJsonPath('openapi', '3.0.3')->assertJsonPath('components.securitySchemes.bearerAuth.scheme', 'bearer');
        $this->assertStringEndsWith('/api/v1', $spec->json('servers.0.url'));
        $this->assertStringNotContainsString((string) config('app.key'), $spec->getContent());
        $this->assertStringNotContainsString('/admin/', $spec->getContent(), 'the operator\'s endpoints are not listed for everyone');

        $boss = \App\Models\User::factory()->create();
        $boss->forceFill(['is_platform_admin' => true])->save();
        $this->assertStringContainsString('/admin/overview', $this->actingAs($boss)->getJson('/api/openapi.json')->getContent());
    }
}
