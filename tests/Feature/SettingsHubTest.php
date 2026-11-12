<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Settings is the front door to every older screen; a role only sees what it may open. */
class SettingsHubTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private function member(Workspace $workspace, string $role): User
    {
        $user = User::factory()->create();
        $workspace->addMember($user, $role);
        $user->forceFill(['current_workspace_id' => $workspace->id])->save();

        return $user;
    }

    public function test_a_guest_is_sent_to_sign_in(): void
    {
        $this->get('/settings')->assertRedirect('/login');
    }

    public function test_an_admin_sees_every_group_and_the_tucked_away_tools(): void
    {
        $html = $this->actingAs($this->member($this->workspace, 'admin'))->get('/settings')->assertOk()->getContent();

        foreach (['Integrations', 'Lead sources', 'Response time', 'Scoring rules', 'Lead owners', 'Pipeline stages', 'People and roles', 'Teams', 'Plan and usage', 'Security', 'More tools', 'Audit log', 'Contacts', 'Automations'] as $text) {
            $this->assertStringContainsString($text, $html, $text);
        }
    }

    public function test_a_viewer_does_not_see_pages_they_cannot_open(): void
    {
        $this->actingAs($this->member($this->workspace, 'viewer'))->get('/settings')->assertOk()
            ->assertSee('Integrations')->assertSee('Security')
            ->assertDontSee('Plan and usage')->assertDontSee('People and roles')->assertDontSee('Audit log')->assertDontSee('Pipeline stages');
    }

    public function test_the_menu_points_settings_here(): void
    {
        $this->actingAs($this->member($this->workspace, 'admin'))->get('/today')->assertOk()->assertSee(route('settings.hub'), false);
    }
}
