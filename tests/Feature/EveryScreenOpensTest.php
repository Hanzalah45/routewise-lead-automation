<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** No screen may crash: every page without a record in its address opens for each role, in an empty workspace and in one with data. */
class EveryScreenOpensTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    /** @return list<string> */
    private function screens(): array
    {
        $paths = [];
        foreach (Route::getRoutes() as $route) {
            if (! in_array('GET', $route->methods(), true) || str_contains($route->uri(), '{')) {
                continue;
            }
            $uri = '/'.ltrim($route->uri(), '/');
            // Exports and file downloads, health probes and webhooks are not screens.
            if (preg_match('#^/(up|_|api|webhooks?|storage|build|logout|export|leads/export|contacts/export)#', $uri) || str_contains($uri, 'export') || str_contains($uri, 'download') || str_contains($uri, '/ics')) {
                continue;
            }
            $paths[] = $uri;
        }

        return array_values(array_unique($paths));
    }

    private function member(Workspace $workspace, string $role): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, $role);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    private function assertNoCrash(User $user, string $label): void
    {
        $this->actingAs($user);
        foreach ($this->screens() as $path) {
            $status = $this->get($path)->getStatusCode();
            $this->assertLessThan(500, $status, "{$label}: {$path} answered {$status}");
        }
    }

    public function test_every_screen_opens_in_an_empty_workspace_for_each_role(): void
    {
        foreach (['owner', 'admin', 'manager', 'member', 'viewer'] as $role) {
            $this->assertNoCrash($this->member($this->workspace, $role), "empty/{$role}");
        }
    }

    public function test_every_screen_opens_in_a_workspace_with_data(): void
    {
        $this->seedScoring();
        $this->owner('Maya Brooks');
        $this->webhook($this->source(), $this->goodLead(['name' => 'Elena Fischer', 'email' => 'elena@one.example', 'phone' => '+49 30 5550 1187', 'company' => 'Northbeam']))->assertCreated();
        $lead = Lead::firstOrFail();

        $this->assertNoCrash($this->member($this->workspace, 'admin'), 'data/admin');
        foreach (["/leads/{$lead->uuid}", "/leads/{$lead->uuid}/focus"] as $path) {
            $this->assertLessThan(500, $this->get($path)->getStatusCode(), $path);
        }
    }
}
