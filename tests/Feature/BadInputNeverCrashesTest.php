<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use ReflectionMethod;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/**
 * QA by brute force: every form of the signed-in app is sent empty, absurdly long, markup, and wrong-shaped values (a list where text is
 * expected), as an owner, a plain member and a viewer, against REAL records (a lead, its contact, company and deal, an owner, a source, a
 * team, a role, a follow-up) as well as ids that do not exist. Whatever the answer is (saved, refused, not found, forbidden), it must never
 * be a crash: a page that answers 500 to something a person can type is a bug.
 */
class BadInputNeverCrashesTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    /** Routes that would end the session or call the outside world on purpose; they have their own tests. */
    private const SKIP = ['logout', 'billing.checkout', 'billing.portal', 'workspace.sample.remove', 'members.leave', 'account.destroy', 'account.data', 'verification.send', 'password.', 'login', 'register'];

    private function payloads(): array
    {
        $long = str_repeat('x', 9000);

        return [
            'empty' => [],
            'long' => ['name' => $long, 'email' => $long.'@x.test', 'q' => $long, 'body' => $long, 'note' => $long, 'message' => $long, 'phone' => $long, 'title' => $long, 'reason' => $long, 'secret' => $long, 'webhook' => $long],
            'markup' => ['name' => '<script>alert(1)</script>', 'email' => '"><img src=x onerror=alert(1)>', 'q' => "' OR 1=1 --", 'body' => '{{ 7*7 }}', 'note' => '${jndi:ldap://x}', 'role' => '../../etc/passwd', 'stage_id' => '1; DROP TABLE leads'],
            'wrong shape' => ['name' => ['a', 'b'], 'email' => ['x' => 'y'], 'role' => [1], 'stage_id' => ['1'], 'owner_id' => ['x'], 'users' => 'not-a-list', 'owners' => 'nope', 'q' => ['z'], 'status' => ['open'], 'id' => [[]], 'to' => ['x'], 'kind' => ['call'], 'channel' => ['call'], 'lead' => [1], 'due_at' => ['x']],
        ];
    }

    /** The real value of each URL parameter of a route: the first record of the model the controller asks for, else an id that does not exist. */
    private function fill(RoutingRoute $route): string
    {
        $uri = $route->uri();
        $types = [];
        $action = $route->getActionName();
        if (str_contains($action, '@')) {
            [$class, $method] = explode('@', $action);
            if (class_exists($class) && method_exists($class, $method)) {
                foreach ((new ReflectionMethod($class, $method))->getParameters() as $p) {
                    $t = $p->getType();
                    $types[$p->getName()] = $t instanceof \ReflectionNamedType && ! $t->isBuiltin() ? $t->getName() : null;
                }
            }
        }

        return preg_replace_callback('/\{([a-zA-Z]+)(?::([a-z_]+))?\??\}/', function ($m) use ($types, $route) {
            $class = $types[$m[1]] ?? null;
            if ($class && is_subclass_of($class, Model::class)) {
                $record = $class::query()->first();
                if ($record) {
                    $field = $route->bindingFieldFor($m[1]) ?: $m[2] ?? null;

                    return (string) ($field ? $record->{$field} : $record->getRouteKey());
                }
            }

            return '999999';
        }, $uri);
    }

    public function test_no_form_of_the_app_answers_a_server_error_to_bad_input(): void
    {
        Http::fake();
        Mail::fake();
        $this->seedScoring();
        $this->owner('Ana Agent');
        $source = $this->source();
        $owner = User::factory()->owner()->create();
        // A real lead brings its contact, company and deal with it. Then a team, a role and a follow-up, so most handlers have something to act on.
        $this->webhook($source, $this->goodLead())->assertCreated();
        \App\Models\Team::create(['name' => 'North']);
        \App\Models\CustomRole::create(['name' => 'Front desk', 'base_role' => 'member', 'scope' => 'own']);
        $lead = \App\Models\Lead::firstOrFail();
        $this->actingAs($owner)->post("/leads/{$lead->uuid}/follow-ups", ['kind' => 'call', 'due_at' => now()->addDay()->format('Y-m-d\TH:i')]);

        $routes = [];
        foreach (Route::getRoutes() as $route) {
            $methods = array_values(array_diff($route->methods(), ['HEAD', 'GET', 'OPTIONS']));
            $name = (string) $route->getName();
            if ($methods === [] || str_starts_with($route->uri(), 'api/') || str_starts_with($route->uri(), '_') || ! in_array('auth', $route->gatherMiddleware(), true)) {
                continue;
            }
            foreach (self::SKIP as $skip) {
                if ($name !== '' && str_starts_with($name, $skip)) {
                    continue 2;
                }
            }
            $routes[] = [$methods[0], $route, $name];
        }
        // Deleting comes last, so the records the other requests need are still there when they run.
        usort($routes, fn ($a, $b) => ($a[0] === 'DELETE') <=> ($b[0] === 'DELETE'));

        $people = ['owner' => $owner, 'member' => User::factory()->agent()->create(), 'viewer' => User::factory()->viewer()->create()];
        $crashed = [];
        $tried = 0;
        foreach ($routes as [$method, $route, $name]) {
            foreach (['real' => $this->fill($route), 'missing' => preg_replace('/\{[^}]+\}/', '999999', $route->uri())] as $kind => $uri) {
                foreach ($people as $who => $user) {
                    foreach ($this->payloads() as $label => $payload) {
                        $response = $this->actingAs($user)->call($method, '/'.$uri, $payload);
                        $tried++;
                        if ($response->getStatusCode() >= 500) {
                            $crashed["{$method} /{$uri} ({$name}) as {$who}, {$kind} id, {$label}"] = $response->getStatusCode();
                        }
                    }
                }
            }
        }

        $this->assertGreaterThan(600, $tried, 'the sweep must actually cover the app');
        $this->assertSame([], $crashed, "These requests crashed the server:\n".collect($crashed)->map(fn ($c, $k) => "  {$c}  {$k}")->implode("\n"));
    }
}
