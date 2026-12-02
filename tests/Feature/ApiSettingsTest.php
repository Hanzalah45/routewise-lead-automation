<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AuditLog;
use App\Models\ContactBlock;
use App\Models\Invitation;
use App\Models\LeadSource;
use App\Models\Owner;
use App\Models\SavedReply;
use App\Models\ScoringRule;
use App\Models\User;
use App\Support\CurrentWorkspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Settings, team and reports through the API: the same rules and guards as the screens, and no stored secret in any answer. */
class ApiSettingsTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedScoring();
        Notification::fake();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
    }

    private function api(string $method, string $path, array $body = [], ?User $as = null, bool $write = true)
    {
        app('auth')->forgetGuards();
        $token = ApiToken::issue($as ?? $this->admin, $this->workspace, 'test', $write)[1];

        return $this->json($method, '/api/v1/'.$path, $body, ['Authorization' => 'Bearer '.$token]);
    }

    public function test_owners_are_listed_added_and_changed_with_the_web_rules(): void
    {
        $id = $this->api('POST', 'owners', ['name' => 'Jack Reed', 'email' => 'jack@reed.example', 'regions' => 'us, ca', 'capacity_per_day' => 5, 'whatsapp_number' => '+14155550188', 'whatsapp_allowed' => true])
            ->assertCreated()->assertJsonPath('data.regions', ['US', 'CA'])->assertJsonPath('data.whatsapp_allowed', true)->json('data.id');

        // only what is sent changes
        $this->api('PUT', "owners/{$id}", ['capacity_per_day' => 9])->assertOk()->assertJsonPath('data.capacity_per_day', 9)
            ->assertJsonPath('data.regions', ['US', 'CA'])->assertJsonPath('data.whatsapp_number', '+14155550188')->assertJsonPath('data.whatsapp_allowed', true)->assertJsonPath('data.active', true);
        $this->api('PUT', "owners/{$id}", ['active' => false, 'regions' => null])->assertOk()->assertJsonPath('data.active', false)->assertJsonPath('data.regions', []);
        $this->api('PUT', "owners/{$id}", ['regions' => 'ZZ'])->assertStatus(422)->assertJsonPath('error.code', 'validation_failed');
        $this->api('POST', 'owners', ['name' => 'Twin', 'email' => 'jack@reed.example', 'capacity_per_day' => 5])->assertStatus(422);
        $this->api('GET', 'owners')->assertOk()->assertJsonPath('meta.total', 1);

        $viewer = User::factory()->viewer()->create();
        $this->api('GET', "owners/{$id}", as: $viewer)->assertOk()->assertJsonMissingPath('data.whatsapp_number');
    }

    public function test_a_source_secret_is_shown_only_when_it_is_made(): void
    {
        $made = $this->api('POST', 'sources', ['name' => 'Partner site'])->assertCreated();
        [$id, $secret] = [$made->json('data.id'), $made->json('data.secret')];
        $this->assertSame($secret, LeadSource::findOrFail($id)->secret());

        $this->assertStringNotContainsString('whsec_', $this->api('GET', 'sources')->assertOk()->getContent());
        $this->assertStringNotContainsString('whsec_', $this->api('POST', "sources/{$id}/pause")->assertOk()->assertJsonPath('data.active', false)->getContent());
        $this->api('POST', "sources/{$id}/resume")->assertOk()->assertJsonPath('data.active', true);

        $new = $this->api('POST', "sources/{$id}/rotate")->assertOk()->json('data.secret');
        $this->assertNotSame($secret, $new);
        $this->assertSame($new, LeadSource::findOrFail($id)->secret());
        $this->api('POST', 'sources', ['name' => 'Partner site'])->assertStatus(422);
        $this->api('POST', 'sources/'.LeadSource::manual()->id.'/rotate')->assertNotFound();
    }

    public function test_scoring_rules_are_read_changed_and_tried(): void
    {
        $rule = ScoringRule::where('key', 'company_provided')->firstOrFail();
        $this->api('GET', 'scoring/rules')->assertOk()->assertJsonCount(ScoringRule::count(), 'data');
        $this->api('PUT', 'scoring/rules', ['rules' => [['id' => $rule->id, 'points' => 33]]])->assertOk();
        $this->assertSame([33, true], [$rule->fresh()->points, $rule->fresh()->active]);
        $this->api('PUT', 'scoring/rules', ['rules' => [['id' => $rule->id, 'points' => 101]]])->assertStatus(422);

        $this->api('POST', 'scoring/simulate', ['company' => 'Northbeam', 'email' => 'e@northbeam.example', 'name' => 'Ellen'])->assertOk()
            ->assertJsonStructure(['data' => ['score', 'tier', 'breakdown', 'segment', 'route_reason']]);
        $this->assertDatabaseCount('leads', 0);
    }

    public function test_response_times_change_one_field_at_a_time_and_keep_the_web_rules(): void
    {
        $hot = $this->api('GET', 'settings/response-time')->assertOk()->json('data.minutes_hot');
        $this->api('PUT', 'settings/response-time', ['brand' => 'Bright Dental', 'closed_dates' => '2026-12-25'])->assertOk()
            ->assertJsonPath('data.brand', 'Bright Dental')->assertJsonPath('data.closed_dates', '2026-12-25')->assertJsonPath('data.minutes_hot', $hot);
        $this->api('PUT', 'settings/response-time', ['closed_dates' => '2026-02-30'])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['closed_dates']]]);
        $this->api('PUT', 'settings/response-time', ['hours_enabled' => true, 'hours_days' => []])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['hours_days']]]);
        $this->api('PUT', 'settings/response-time', ['minutes_warm' => 1, 'minutes_hot' => 10])->assertStatus(422);
        $this->api('PUT', 'settings/response-time', ['brand' => 'Bright'])->assertOk()->assertJsonPath('data.closed_dates', '2026-12-25');
    }

    public function test_saved_replies_and_the_do_not_contact_list(): void
    {
        $id = $this->api('POST', 'saved-replies', ['title' => 'Quote', 'channel' => 'any', 'body' => 'Hi {first_name}.'])->assertCreated()->assertJsonPath('data.created_by', 'Ada Admin')->json('data.id');
        $this->api('PUT', "saved-replies/{$id}", ['title' => 'Quote chase'])->assertOk()->assertJsonPath('data.title', 'Quote chase')->assertJsonPath('data.body', 'Hi {first_name}.');
        $this->api('POST', 'saved-replies', ['title' => 'quote CHASE', 'channel' => 'any', 'body' => 'Hi.'])->assertStatus(422);
        $this->api('POST', 'saved-replies', ['title' => 'Other', 'channel' => 'any', 'body' => 'Hi {nonsense}.'])->assertStatus(422);
        $this->api('GET', 'saved-replies')->assertOk()->assertJsonPath('meta.total', 1);
        $this->api('DELETE', "saved-replies/{$id}")->assertOk();
        $this->assertSame(0, SavedReply::count());

        $block = $this->api('POST', 'do-not-contact', ['value' => 'Stop@Example.com', 'reason' => 'asked'])->assertCreated()->assertJsonPath('data.value', 'stop@example.com')->json('data.id');
        $this->api('POST', 'do-not-contact', ['value' => 'stop@example.com'])->assertOk()->assertJsonPath('data.id', $block);
        $this->api('POST', 'do-not-contact', ['value' => 'nonsense'])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['value']]]);
        $this->api('GET', 'do-not-contact')->assertOk()->assertJsonPath('meta.total', 1);
        $this->api('DELETE', "do-not-contact/{$block}")->assertOk();
        $this->assertSame(0, ContactBlock::count());
    }

    public function test_team_invitations_and_roles_follow_the_web_rules(): void
    {
        $owner = User::factory()->owner()->create();
        $agent = User::factory()->agent()->create();
        $ids = collect($this->api('GET', 'team/members')->assertOk()->json('data'))->pluck('id', 'email');

        $this->api('PUT', "team/members/{$ids[$agent->email]}", ['role' => 'manager'])->assertOk()->assertJsonPath('data.role', 'manager');
        $this->api('PUT', "team/members/{$ids[$agent->email]}", ['role' => 'owner'])->assertStatus(422);   // above the admin's own role
        $this->api('PUT', "team/members/{$ids[$owner->email]}", ['role' => 'member'])->assertForbidden();
        $this->api('DELETE', "team/members/{$ids[$this->admin->email]}")->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $this->api('DELETE', "team/members/{$ids[$agent->email]}")->assertOk();

        $sent = $this->api('POST', 'team/invitations', ['email' => 'New@Person.example', 'role' => 'member'])->assertCreated()->assertJsonPath('data.status', 'pending');
        $this->assertStringNotContainsString('/invitations/', $sent->getContent());
        $row = Invitation::firstOrFail();
        $this->assertStringNotContainsString($row->token_hash, $this->api('GET', 'team/invitations')->assertOk()->getContent());
        $this->api('DELETE', "team/invitations/{$row->id}")->assertOk();
        $this->assertNotNull($row->fresh()->revoked_at);
    }

    public function test_audit_log_plan_booking_and_reports_answer(): void
    {
        AuditLog::record('source.created', $this->admin, null, ['slug' => 'x']);
        $this->api('GET', 'audit-log?area=source')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.who', 'Ada Admin');
        $this->api('GET', 'audit-log?page=50')->assertStatus(422);
        $this->api('GET', 'plan')->assertOk()->assertJsonPath('data.key', 'internal')->assertJsonStructure(['data' => ['usage' => [['key', 'usage', 'limit']]]]);
        $this->api('GET', 'settings/booking')->assertOk()->assertJsonPath('data.enabled', false);

        $this->source();
        $this->api('GET', 'reports/dashboard')->assertOk()->assertJsonPath('data.kpis.received', 0)->assertJsonCount(14, 'data.per_day');
        $this->api('GET', 'reports/sources?days=30')->assertOk()->assertJsonPath('data.days', 30)->assertJsonPath('data.rows.0.name', 'Website');
        $this->api('GET', 'reports/pipeline')->assertOk()->assertJsonPath('data.days', 90)->assertJsonPath('data.open.count', 0);
        $this->api('GET', 'reports/calls')->assertOk()->assertJsonPath('data.totals.calls', 0);
        $this->api('GET', 'reports/calls?days=8')->assertStatus(422);
    }

    public function test_another_workspaces_records_answer_404_and_are_never_listed(): void
    {
        $theirs = $this->inWorkspace($this->makeWorkspace(), function () {
            $workspace = app(CurrentWorkspace::class)->get();
            $stranger = User::factory()->agent()->create();

            return [
                'owner' => $this->owner('Theirs Person'),
                'source' => $this->source('theirs-site'),
                'reply' => SavedReply::create(['title' => 'Theirs', 'channel' => 'any', 'body' => 'x']),
                'block' => ContactBlock::create(['kind' => 'email', 'value' => 'theirs@example.com']),
                'member' => $workspace->membershipOf($stranger),
                'invitation' => Invitation::issue($workspace, 'theirs@example.com', 'member', $stranger)[0],
                'rule' => ScoringRule::create(['key' => 'theirs', 'label' => 'Theirs', 'description' => 'Theirs', 'points' => 1, 'active' => true]),
            ];
        });

        $this->api('GET', "owners/{$theirs['owner']->id}")->assertNotFound();
        $this->api('PUT', "owners/{$theirs['owner']->id}", ['name' => 'Mine now'])->assertNotFound();
        $this->api('POST', "sources/{$theirs['source']->id}/rotate")->assertNotFound();
        $this->api('POST', "sources/{$theirs['source']->id}/pause")->assertNotFound();
        $this->api('PUT', "saved-replies/{$theirs['reply']->id}", ['title' => 'Mine now'])->assertNotFound();
        $this->api('DELETE', "do-not-contact/{$theirs['block']->id}")->assertNotFound();
        $this->api('PUT', "team/members/{$theirs['member']->id}", ['role' => 'viewer'])->assertNotFound();
        $this->api('DELETE', "team/members/{$theirs['member']->id}")->assertNotFound();
        $this->api('DELETE', "team/invitations/{$theirs['invitation']->id}")->assertNotFound();
        $this->api('PUT', 'scoring/rules', ['rules' => [['id' => $theirs['rule']->id, 'points' => 2]]])->assertStatus(422);
        foreach (['owners', 'sources', 'scoring/rules', 'saved-replies', 'do-not-contact', 'team/members', 'team/invitations', 'audit-log', 'reports/sources', 'reports/dashboard'] as $path) {
            $this->assertStringNotContainsStringIgnoringCase('theirs', $this->api('GET', $path)->assertOk()->getContent(), $path);
        }
    }

    public function test_read_tokens_and_lower_roles_are_refused(): void
    {
        $this->api('POST', 'sources', ['name' => 'Nope'], write: false)->assertForbidden()->assertJsonPath('error.code', 'token_read_only');
        $this->api('PUT', 'settings/response-time', ['brand' => 'Nope'], write: false)->assertForbidden();

        $manager = User::factory()->manager()->create();
        $this->api('POST', 'owners', [], $manager)->assertForbidden();
        $this->api('POST', 'sources', ['name' => 'Nope'], $manager)->assertForbidden();
        $this->api('PUT', 'scoring/rules', [], $manager)->assertForbidden();
        $this->api('PUT', 'settings/response-time', [], $manager)->assertForbidden();
        $this->api('POST', 'team/invitations', ['email' => 'a@b.example', 'role' => 'member'], $manager)->assertForbidden();
        foreach (['team/members', 'team/invitations', 'audit-log', 'plan', 'settings/booking'] as $path) {
            $this->api('GET', $path, as: $manager)->assertForbidden();
        }

        $viewer = User::factory()->viewer()->create();
        $this->api('GET', 'saved-replies', as: $viewer)->assertForbidden();
        $this->api('GET', 'do-not-contact', as: $viewer)->assertForbidden();
        $this->api('GET', 'reports/calls', as: $viewer)->assertForbidden();
        $this->api('POST', 'saved-replies', [], $viewer)->assertForbidden();
        $this->assertSame(0, LeadSource::where('name', 'Nope')->count() + Owner::count());
    }
}
