<?php

namespace Tests\Feature;

use App\Models\Connector;
use App\Models\Lead;
use App\Models\Meeting;
use App\Models\SavedReply;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Tests\Support\SetsUpHizFlow;
use Tests\TestCase;

/**
 * A safety net over the whole portal: open every page (every GET route) as a guest and as each role, and fail on any server error or on any private page
 * that a signed-out visitor can read. It cannot judge looks or wording; it makes sure nothing crashes and nothing private is open.
 */
class RouteSweepTest extends TestCase
{
    use RefreshDatabase, SetsUpHizFlow;

    /** Pages that are meant to be open to anyone. */
    private const PUBLIC_PREFIXES = ['/', '/platform', '/solutions', '/integrations', '/pricing', '/security', '/availability', '/about', '/terms', '/privacy', '/dpa', '/subprocessors', '/cookies', '/contact', '/resources',
        '/sitemap.xml', '/robots.txt', '/features', '/login', '/register', '/forgot-password', '/reset-password', '/book/', '/f/', '/calendar/', '/invitations/', '/verify-email', '/up', '/api/v1/health', '/api/docs', '/api/openapi.json', '/docs','/storage', '/two-factor-challenge'];

    private array $fixtures = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        $owner = $this->owner('Sam Turner');
        $source = $this->source();
        $lead = Lead::create(['uuid' => (string) Str::uuid(), 'lead_source_id' => $source->id, 'first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => 'p@x.example', 'email_normalized' => 'p@x.example',
            'phone' => '+14155550123', 'phone_e164' => '+14155550123', 'consent' => true, 'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'owner_id' => $owner->id, 'received_at' => now(), 'sla_status' => 'pending']);
        $meeting = Meeting::create(['lead_id' => $lead->id, 'owner_id' => $owner->id, 'title' => 'Visit', 'starts_at' => now()->addDay(), 'ends_at' => now()->addDay()->addHour()]);
        $reply = SavedReply::create(['title' => 'Hi', 'channel' => 'any', 'body' => 'Hello {first_name}']);
        $connector = new Connector(['kind' => 'webhook', 'name' => 'Hook', 'active' => true]);
        $connector->setSecrets(['url' => 'https://hooks.example.com/x', 'secret' => 's']);
        $connector->save();
        $this->fixtures = ['lead' => $lead->uuid, 'meeting' => $meeting->uuid, 'source' => $source->id, 'owner' => $owner->id, 'savedReply' => $reply->id, 'connector' => $connector->uuid, 'slug' => $this->workspace->slug];
        foreach (['contact' => \App\Models\Contact::class, 'company' => \App\Models\Company::class, 'deal' => \App\Models\Deal::class, 'automation' => \App\Models\Automation::class, 'role' => \App\Models\CustomRole::class] as $k => $class) {
            $m = $class::query()->first();
            if ($m) {
                $this->fixtures[$k] = $m->getRouteKey();
            }
        }
        Setting::put('booking.enabled', 1);
    }

    /** @return list<array{0:string,1:string}> method-less list of [uri, url] for every GET page we can build a real address for */
    private function pages(): array
    {
        $out = [];
        foreach (Route::getRoutes() as $route) {
            /** @var LaravelRoute $route */
            if (! in_array('GET', $route->methods(), true) || str_starts_with($route->uri(), '_') || str_starts_with($route->uri(), 'api/mock-crm') || $route->uri() === 'storage/{path}') {
                continue;
            }
            $uri = '/'.ltrim($route->uri(), '/');
            $skip = false;
            $url = preg_replace_callback('/\{(\w+)(?::\w+)?\??\}/', function ($m) use (&$skip) {
                $key = $m[1];
                if (isset($this->fixtures[$key])) {
                    return (string) $this->fixtures[$key];
                }
                $skip = true;

                return '';
            }, $uri);
            if (! $skip) {
                $out[] = [$uri, $url];
            }
        }

        return $out;
    }

    private function isPublic(string $uri): bool
    {
        foreach (self::PUBLIC_PREFIXES as $p) {
            if ($uri === $p || ($p !== '/' && str_starts_with($uri, $p))) {
                return true;
            }
        }

        return false;
    }

    public function test_there_are_enough_pages_to_make_the_sweep_meaningful(): void
    {
        $this->assertGreaterThan(100, count($this->pages()), 'the sweep must reach most of the portal');
    }

    public function test_no_page_crashes_for_any_role(): void
    {
        $roles = ['owner' => User::factory()->owner()->create(), 'admin' => User::factory()->admin()->create(), 'manager' => User::factory()->manager()->create(),
            'agent' => User::factory()->agent()->create(), 'viewer' => User::factory()->viewer()->create()];
        $bad = [];
        $seen = 0;
        foreach ($roles as $role => $user) {
            foreach ($this->pages() as [$uri, $url]) {
                $seen++;
                $status = $this->actingAs($user)->get($url)->getStatusCode();
                if ($status >= 500 || $status === 419) {
                    $bad[] = "{$role} GET {$url} -> {$status}";
                }
            }
        }
        auth()->logout();
        $this->assertGreaterThan(400, $seen);
        $this->assertSame([], $bad, "Server errors:\n".implode("\n", $bad));
    }

    public function test_a_signed_out_visitor_can_read_nothing_private(): void
    {
        auth()->logout();
        $leaks = [];
        foreach ($this->pages() as [$uri, $url]) {
            if ($this->isPublic($uri)) {
                continue;
            }
            $status = $this->get($url)->getStatusCode();
            if ($status === 200) {
                $leaks[] = "GET {$url} -> 200 for a guest";
            }
            if ($status >= 500) {
                $leaks[] = "GET {$url} -> {$status}";
            }
        }
        $this->assertSame([], $leaks, "Open private pages or errors:\n".implode("\n", $leaks));
    }

    public function test_public_pages_open_without_errors_for_a_guest(): void
    {
        auth()->logout();
        $bad = [];
        foreach ($this->pages() as [$uri, $url]) {
            if (! $this->isPublic($uri) || str_contains($uri, 'calendar') || str_contains($uri, 'book/manage') || str_contains($uri, 'verify-email') || str_contains($uri, 'invitations') || str_contains($uri, 'reset-password')) {
                continue;
            }
            $status = $this->get($url)->getStatusCode();
            if ($status >= 500) {
                $bad[] = "GET {$url} -> {$status}";
            }
        }
        $this->assertSame([], $bad, implode("\n", $bad));
    }

    public function test_other_workspaces_cannot_open_this_workspaces_records(): void
    {
        $other = $this->makeWorkspace('Other Co');
        $outsider = $this->inWorkspace($other, fn () => User::factory()->admin()->create());
        $leaks = [];
        foreach (['/leads/'.$this->fixtures['lead'], '/leads/'.$this->fixtures['lead'].'/focus', '/meetings/'.$this->fixtures['meeting'].'/ics', '/settings/connectors/'.$this->fixtures['connector'],
            '/settings/connectors/'.$this->fixtures['connector'].'/deliveries', '/settings/saved-replies/'.$this->fixtures['savedReply'].'/edit', '/owners/'.$this->fixtures['owner'].'/edit', '/sources/'.$this->fixtures['source'].'/connect'] as $path) {
            $status = $this->actingAs($outsider)->get($path)->getStatusCode();
            if ($status === 200) {
                $leaks[] = "{$path} -> 200 for another workspace";
            }
        }
        $this->assertSame([], $leaks, implode("\n", $leaks));
    }
}
