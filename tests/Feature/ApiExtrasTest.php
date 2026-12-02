<?php

namespace Tests\Feature;

use App\Models\ApiToken;
use App\Models\AutomationRun;
use App\Models\CallRecord;
use App\Models\CustomRole;
use App\Models\Lead;
use App\Models\LeadAttachment;
use App\Models\Mention;
use App\Models\Message;
use App\Models\Pipeline;
use App\Models\Setting;
use App\Models\Tag;
use App\Models\Team;
use App\Models\User;
use App\Support\Access;
use App\Support\RecordVisibility;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Support\SetsUpRoutewise;
use Tests\TestCase;

/** Automations, tags, own fields, teams, pipelines, calls, inbox, search, mentions, roles, review settings and file names through the API. */
class ApiExtrasTest extends TestCase
{
    use RefreshDatabase, SetsUpRoutewise;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['name' => 'Ada Admin']);
    }

    private function token(User $user, bool $write = true): string
    {
        return ApiToken::issue($user, $this->workspace, 'test', $write)[1];
    }

    private function api(string $method, string $path, array $body = [], ?string $token = null)
    {
        app('auth')->forgetGuards();
        app(RecordVisibility::class)->flush();
        Access::flush();

        return $this->json($method, '/api/v1/'.$path, $body, ['Authorization' => 'Bearer '.($token ?? $this->token($this->admin))]);
    }

    private function lead(array $over = []): Lead
    {
        $over['lead_source_id'] ??= $this->source()->id;

        return Lead::create($over + ['uuid' => (string) Str::uuid(), 'first_name' => 'Emma', 'last_name' => 'Anderson', 'email' => 'emma@acme.example',
            'score' => 50, 'tier' => 'warm', 'status' => 'synced', 'received_at' => now()]);
    }

    private function callRow(?Lead $lead): CallRecord
    {
        return CallRecord::create(['lead_id' => $lead?->id, 'provider_call_id' => 'c'.Str::random(8), 'direction' => 'inbound', 'status' => 'ended',
            'from_number' => '+442071234567', 'match_state' => $lead ? 'matched' : 'none', 'recording_ref' => 'rec-private-ref', 'started_at' => now()->subHour()]);
    }

    public function test_automations_are_made_changed_switched_and_deleted(): void
    {
        $id = $this->api('POST', 'automations', ['name' => 'Call hot', 'trigger' => 'lead.synced', 'actions' => [['type' => 'create_task', 'body' => 'Call them']]])
            ->assertCreated()->assertJsonPath('data.enabled', true)->json('data.id');
        $this->api('PUT', "automations/{$id}", ['name' => 'Call hot leads'])->assertOk()->assertJsonPath('data.name', 'Call hot leads')->assertJsonPath('data.actions.0.body', 'Call them')->assertJsonPath('data.enabled', true);
        $this->api('POST', "automations/{$id}/off")->assertOk()->assertJsonPath('data.enabled', false);
        $this->api('POST', "automations/{$id}/off")->assertOk()->assertJsonPath('data.enabled', false);
        $this->api('PUT', "automations/{$id}", ['name' => 'Still off'])->assertOk()->assertJsonPath('data.enabled', false);
        $this->api('POST', "automations/{$id}/on")->assertOk()->assertJsonPath('data.enabled', true);
        AutomationRun::create(['automation_id' => $id, 'event_key' => 'k1', 'subject' => 'Lead 1', 'status' => 'ok']);
        $this->api('GET', "automations/{$id}/runs")->assertOk()->assertJsonPath('meta.total', 1);
        $this->api('GET', 'automation-runs')->assertOk()->assertJsonPath('data.0.automation', 'Still off');
        $this->api('GET', 'automations')->assertOk()->assertJsonPath('meta.total', 1);

        $this->api('POST', 'automations', ['name' => 'Bad', 'trigger' => 'lead.synced'])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['actions']]]);
        $foreign = $this->inWorkspace($this->makeWorkspace(), fn () => $this->owner('Far Away'));
        $this->api('POST', 'automations', ['name' => 'Steal', 'trigger' => 'lead.synced', 'actions' => [['type' => 'assign_owner', 'owner_id' => $foreign->id]]])->assertStatus(422);

        $viewer = $this->token(User::factory()->viewer()->create());
        $this->api('GET', "automations/{$id}", token: $viewer)->assertOk();
        $this->api('POST', "automations/{$id}/off", token: $viewer)->assertForbidden();
        $this->api('DELETE', "automations/{$id}", token: $this->token(User::factory()->agent()->create()))->assertForbidden();
        $this->api('DELETE', "automations/{$id}", token: $this->token($this->admin, false))->assertForbidden()->assertJsonPath('error.code', 'token_read_only');
        $this->api('DELETE', "automations/{$id}")->assertOk();
        $this->api('GET', "automations/{$id}")->assertNotFound();
    }

    public function test_tags_go_on_leads_and_are_renamed_and_deleted(): void
    {
        $lead = $this->lead();
        $this->api('POST', "leads/{$lead->uuid}/tags", ['name' => '<b>'])->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $this->api('POST', "leads/{$lead->uuid}/tags", ['name' => 'VIP'])->assertOk()->assertJsonPath('data.tags.0', 'VIP');
        $tag = Tag::firstOrFail();
        $this->api('GET', 'tags')->assertOk()->assertJsonPath('data.0.leads', 1);
        $this->api('PUT', "tags/{$tag->id}", ['name' => 'Key account'])->assertOk()->assertJsonPath('data.name', 'Key account');
        $this->api('DELETE', "leads/{$lead->uuid}/tags/{$tag->id}", token: $this->token($this->admin, false))->assertForbidden();
        $this->api('DELETE', "leads/{$lead->uuid}/tags/{$tag->id}")->assertOk()->assertJsonCount(0, 'data.tags');
        $this->api('GET', 'tags', token: $this->token(User::factory()->viewer()->create()))->assertForbidden();
        $this->api('DELETE', "tags/{$tag->id}")->assertOk();
        $this->assertSame(0, Tag::count());

        $foreign = $this->inWorkspace($this->makeWorkspace(), fn () => Tag::create(['name' => 'Theirs', 'slug' => 'theirs']));
        $this->api('PUT', "tags/{$foreign->id}", ['name' => 'Mine'])->assertNotFound();
    }

    public function test_own_fields_are_defined_by_admins(): void
    {
        $id = $this->api('POST', 'custom-fields', ['name' => 'Segment', 'kind' => 'choice', 'options' => ['SMB', 'Enterprise']])->assertCreated()->assertJsonPath('data.options.1', 'Enterprise')->json('data.id');
        $this->api('PUT', "custom-fields/{$id}", ['name' => 'Market'])->assertOk()->assertJsonPath('data.name', 'Market')->assertJsonPath('data.options.0', 'SMB');
        $this->api('POST', 'custom-fields', ['name' => 'market', 'kind' => 'text'])->assertStatus(422);
        $this->api('POST', 'custom-fields', ['name' => 'Short list', 'kind' => 'choice', 'options' => ['One']])->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['options']]]);
        $this->api('GET', 'custom-fields')->assertOk()->assertJsonCount(1, 'data');
        $this->api('GET', 'custom-fields', token: $this->token(User::factory()->manager()->create()))->assertForbidden();
        $this->api('DELETE', "custom-fields/{$id}")->assertOk();
        $this->api('GET', 'custom-fields')->assertJsonCount(0, 'data');
    }

    public function test_teams_are_managed_and_owners_assigned(): void
    {
        $owner = $this->owner('Sam Turner');
        $team = $this->api('POST', 'teams', ['name' => 'North'])->assertCreated()->json('data.id');
        $this->api('POST', 'teams', ['name' => 'North'])->assertStatus(422);
        $this->api('PUT', "owners/{$owner->id}/team", ['team' => $team])->assertOk();
        $this->api('GET', 'teams')->assertOk()->assertJsonPath('data.0.owners.0.id', $owner->id);
        $this->api('PUT', "teams/{$team}", ['name' => 'South'])->assertOk()->assertJsonPath('data.name', 'South');

        $foreign = $this->inWorkspace($this->makeWorkspace(), fn () => Team::create(['name' => 'Theirs']));
        $this->api('PUT', "teams/{$foreign->uuid}", ['name' => 'Mine'])->assertNotFound();
        $this->api('PUT', "owners/{$owner->id}/team", ['team' => $foreign->uuid])->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $this->api('POST', 'teams', ['name' => 'East'], $this->token(User::factory()->agent()->create()))->assertForbidden();

        $this->api('PUT', "owners/{$owner->id}/team", ['team' => null])->assertOk();
        $this->assertNull($owner->refresh()->team_id);
        $this->api('DELETE', "teams/{$team}")->assertOk();
    }

    public function test_pipelines_and_stages_are_shaped(): void
    {
        $made = $this->api('POST', 'pipelines', ['name' => 'Renewals'])->assertCreated()->assertJsonCount(6, 'data.stages')->json('data');
        $this->assertSame(2, Pipeline::count());
        $id = $made['id'];
        $this->api('POST', 'pipelines', ['name' => 'renewals'])->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $this->api('PUT', "pipelines/{$id}", ['name' => 'Upsell'])->assertOk()->assertJsonPath('data.name', 'Upsell');

        $stage = $this->api('POST', "pipelines/{$id}/stages", ['name' => 'Legal', 'probability' => 80])->assertCreated()->assertJsonPath('data.kind', 'open')->json('data.id');
        $this->api('POST', "pipelines/{$id}/stages", ['name' => 'legal', 'probability' => 80])->assertStatus(422);
        $this->api('PUT', "pipelines/{$id}/stages/{$stage}", ['probability' => 60])->assertOk()->assertJsonPath('data.name', 'Legal')->assertJsonPath('data.probability', 60);
        $this->api('PUT', "pipelines/{$id}/stages/{$stage}", ['name' => 'Won'])->assertStatus(422);
        $this->api('POST', "pipelines/{$id}/stages/{$stage}/move", ['direction' => 'up'])->assertOk()->assertJsonPath('data.stages.3.name', 'Legal');
        $default = Pipeline::where('is_default', true)->firstOrFail();
        $this->api('DELETE', "pipelines/{$default->id}/stages/{$stage}")->assertNotFound();
        $this->api('DELETE', "pipelines/{$id}/stages/{$made['stages'][4]['id']}")->assertStatus(422);
        $this->api('DELETE', "pipelines/{$id}/stages/{$stage}")->assertOk();
        $this->api('DELETE', "pipelines/{$default->id}")->assertStatus(422);

        $foreign = $this->inWorkspace($this->makeWorkspace(), fn () => Pipeline::create(['name' => 'Theirs', 'is_default' => false]));
        $this->api('PUT', "pipelines/{$foreign->id}", ['name' => 'Mine'])->assertNotFound();
        $this->api('DELETE', "pipelines/{$id}", token: $this->token(User::factory()->agent()->create()))->assertForbidden();
        $this->api('DELETE', "pipelines/{$id}")->assertOk();
    }

    public function test_calls_are_read_given_an_outcome_and_attached(): void
    {
        $lead = $this->lead();
        $call = $this->callRow($lead);
        $loose = $this->callRow(null);

        $list = $this->api('GET', 'calls')->assertOk()->assertJsonPath('meta.total', 2);
        $this->assertStringNotContainsString('rec-private-ref', $list->getContent());
        $this->api('GET', "calls?lead={$lead->uuid}")->assertJsonPath('meta.total', 1);
        $this->api('GET', 'calls?tab=unmatched')->assertJsonPath('data.0.id', $loose->uuid);

        $member = $this->token(User::factory()->agent()->create());
        Setting::put(RecordVisibility::SCOPE_KEY, 'own');
        $this->api('GET', "calls/{$call->uuid}", token: $member)->assertNotFound();
        Setting::put(RecordVisibility::SCOPE_KEY, 'all');
        $this->api('GET', "calls/{$loose->uuid}", token: $member)->assertNotFound();
        $this->api('GET', 'calls?tab=unmatched', token: $member)->assertForbidden();
        $this->api('POST', "calls/{$call->uuid}/attach", ['lead_id' => $lead->uuid], $member)->assertForbidden();
        $this->api('POST', "calls/{$call->uuid}/outcome", ['outcome' => 'spoke'], $this->token($this->admin, false))->assertForbidden();

        $this->api('POST', "calls/{$call->uuid}/outcome", ['outcome' => 'callback'], $member)->assertStatus(422)->assertJsonStructure(['error' => ['fields' => ['callback_at']]]);
        $this->api('POST', "calls/{$call->uuid}/outcome", ['outcome' => 'callback', 'callback_at' => now()->addDay()->format('Y-m-d\TH:i')], $member)->assertOk()->assertJsonPath('data.outcome', 'callback');
        $this->api('POST', "calls/{$loose->uuid}/attach", ['lead_id' => (string) Str::uuid()])->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $this->api('POST', "calls/{$loose->uuid}/attach", ['lead_id' => $lead->uuid])->assertOk()->assertJsonPath('data.lead_id', $lead->uuid);

        $foreign = $this->inWorkspace($this->makeWorkspace(), fn () => $this->callRow(null));
        $this->api('GET', "calls/{$foreign->uuid}")->assertNotFound();
    }

    public function test_inbox_search_and_mentions(): void
    {
        $waiting = $this->lead();
        $answered = $this->lead(['first_name' => 'Jack', 'email' => 'jack@acme.example']);
        Message::create(['lead_id' => $waiting->id, 'kind' => 'manual', 'channel' => 'email', 'direction' => 'in', 'status' => 'received', 'body' => 'Any news?']);
        Message::create(['lead_id' => $answered->id, 'kind' => 'manual', 'channel' => 'email', 'direction' => 'in', 'status' => 'received', 'body' => 'Hello']);
        Message::create(['lead_id' => $answered->id, 'kind' => 'manual', 'channel' => 'email', 'direction' => 'out', 'status' => 'sent', 'body' => 'Hi']);

        $this->api('GET', 'inbox/conversations')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.lead_id', $waiting->uuid)->assertJsonPath('data.0.last_message.body', 'Any news?');
        $this->api('GET', 'inbox/conversations?tab=all')->assertJsonPath('meta.total', 2);
        $this->api('GET', 'inbox/conversations?page=9')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('meta.page', 9)->assertJsonCount(0, 'data');

        $this->api('GET', 'search?q=emma')->assertOk()->assertJsonPath('data.totals.leads', 1)->assertJsonPath('data.leads.0.id', $waiting->uuid)->assertJsonPath('data.totals.contacts', 0);
        $this->api('GET', 'search?q=p')->assertStatus(422);
        $this->inWorkspace($this->makeWorkspace(), fn () => $this->lead(['lead_source_id' => $this->source('theirs')->id, 'first_name' => 'Zelda']));
        $this->api('GET', 'search?q=zelda')->assertJsonPath('data.totals.leads', 0);

        Mention::create(['user_id' => $this->admin->id, 'lead_id' => $waiting->id, 'by_name' => 'Sam', 'excerpt' => 'Please look']);
        Mention::create(['user_id' => User::factory()->agent()->create()->id, 'lead_id' => $waiting->id, 'by_name' => 'Sam', 'excerpt' => 'Not yours']);
        $this->api('GET', 'mentions')->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.read_at', null);
        $this->api('POST', 'mentions/read-all', token: $this->token($this->admin, false))->assertForbidden();
        $this->api('POST', 'mentions/read-all')->assertOk();
        $this->assertSame(1, Mention::whereNull('read_at')->count());
    }

    public function test_roles_review_settings_and_file_names(): void
    {
        $this->workspace->forceFill(['plan' => 'internal'])->save();
        $role = $this->api('POST', 'roles', ['name' => 'Closer', 'base_role' => 'member', 'scope' => 'own', 'can_export' => true])->assertCreated()->assertJsonPath('data.can_export', true)->json('data.id');
        $this->api('PUT', "roles/{$role}", ['scope' => 'team'])->assertOk()->assertJsonPath('data.scope', 'team')->assertJsonPath('data.name', 'Closer')->assertJsonPath('data.can_export', true);
        $this->api('POST', 'roles', ['name' => 'Admin', 'base_role' => 'member', 'scope' => 'own'])->assertStatus(422);
        $this->api('POST', 'roles', ['name' => 'Boss', 'base_role' => 'admin', 'scope' => 'all'])->assertStatus(422);
        $this->api('GET', 'roles')->assertOk()->assertJsonPath('data.0.people', 0);
        $manager = $this->token(User::factory()->manager()->create());
        $this->api('GET', 'roles', token: $manager)->assertForbidden();
        $this->api('GET', 'settings/reviews', token: $manager)->assertForbidden();
        $this->api('GET', 'settings/reviews')->assertOk()->assertJsonPath('data.is_default_message', true);

        $foreign = $this->inWorkspace($this->makeWorkspace(), fn () => CustomRole::create(['name' => 'Theirs', 'base_role' => 'member', 'scope' => 'own']));
        $this->api('DELETE', "roles/{$foreign->id}")->assertNotFound();
        $this->workspace->forceFill(['plan' => 'starter'])->save();
        $this->api('POST', 'roles', ['name' => 'Another', 'base_role' => 'member', 'scope' => 'own'])->assertStatus(422)->assertJsonPath('error.code', 'refused');
        $this->api('DELETE', "roles/{$role}")->assertOk();

        $lead = $this->lead();
        LeadAttachment::create(['lead_id' => $lead->id, 'uuid' => (string) Str::uuid(), 'name' => 'quote.pdf', 'path' => 'attachments/secret-path.pdf', 'mime' => 'application/pdf', 'size' => 10, 'uploaded_by' => 'Ada']);
        $files = $this->api('GET', "leads/{$lead->uuid}/files")->assertOk()->assertJsonPath('data.0.name', 'quote.pdf');
        $this->assertStringNotContainsString('secret-path', $files->getContent());
    }
}
